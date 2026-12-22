<?php
/**
 * FreshSupply, PDF invoice for an order.
 *
 *   fs_invoice_data($orderRow)  every printable piece of the invoice (numbers, rows, seller, customer)
 *   fs_invoice_pdf($data)       the finished PDF as a string
 *
 * Who may download which order is decided by invoice.php, not here. Prices are never recalculated: the
 * invoice prints what the order holds (items, subtotal, delivery, total), so it always agrees with the order.
 * The PDF library is bundled in vendor/tecnickcom/tcpdf (LGPL, see the README next to it).
 */
require_once __DIR__ . '/order_events.php';
require_once __DIR__ . '/delivery.php';
require_once __DIR__ . '/areas.php';
require_once BASEPATH . '/vendor/tecnickcom/tcpdf/tcpdf.php';

/** Colours of the site, as RGB for the PDF. */
const FS_INV_FOREST = [31, 58, 42];
const FS_INV_MOSS   = [62, 107, 75];
const FS_INV_BEIGE  = [244, 239, 230];
const FS_INV_LINE   = [227, 219, 201];
const FS_INV_INK    = [28, 27, 24];
const FS_INV_INK2   = [74, 71, 64];
const FS_INV_INK3   = [107, 103, 93];

/** The invoice is made once the order is delivered (that is when how it was paid is known). */
function fs_invoice_allowed(array $order): bool {
    return (string)($order['status'] ?? '') === 'delivered';
}

/** "₹1,234.50": always two decimals on an invoice. */
function fs_invoice_money($n): string {
    return "\u{20B9}" . number_format((float)$n, 2, '.', ',');
}

/** 250g -> "250 g", 2 -> "2 kg", 3 piece -> "3 pc". */
function fs_invoice_qty($qty, string $unit): string {
    $q = (float)$qty;
    if (strcasecmp($unit, 'Kg') === 0) {
        return $q < 1 ? (int)round($q * 1000) . ' g' : rtrim(rtrim(number_format($q, 2, '.', ''), '0'), '.') . ' kg';
    }
    return rtrim(rtrim(number_format($q, 2, '.', ''), '0'), '.') . ' ' . fs_invoice_unit($unit);
}
function fs_invoice_unit(string $unit): string {
    $u = strtolower(trim($unit));
    return $u === 'piece' || $u === 'pieces' ? 'pc' : ($u === '' ? 'unit' : $u);
}

/** Whole numbers in words, Indian style (thousand, lakh, crore): 159 -> "One Hundred Fifty-Nine". */
function fs_invoice_words_int(int $n): string {
    static $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
                    'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    static $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    if ($n <= 0) return 'Zero';
    $parts = [];
    foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand']] as [$div, $name]) {
        if ($n >= $div) { $parts[] = fs_invoice_words_int(intdiv($n, $div)) . ' ' . $name; $n %= $div; }
    }
    if ($n >= 100) { $parts[] = $ones[intdiv($n, 100)] . ' Hundred'; $n %= 100; }
    if ($n > 0) $parts[] = $n < 20 ? $ones[$n] : $tens[intdiv($n, 10)] . ($n % 10 ? '-' . $ones[$n % 10] : '');
    return implode(' ', $parts);
}
/** 159.5 -> "Rupees One Hundred Fifty-Nine and Fifty Paise Only". */
function fs_invoice_words(float $amount): string {
    $rupees = (int)floor($amount + 0.00001);
    $paise  = (int)round(($amount - $rupees) * 100);
    if ($paise >= 100) { $rupees++; $paise = 0; }
    $s = 'Rupees ' . fs_invoice_words_int($rupees);
    if ($paise > 0) $s .= ' and ' . fs_invoice_words_int($paise) . ' Paise';
    return $s . ' Only';
}

/** The invoice number follows the order id: ORD-6D2AFECC -> INV-6D2AFECC. */
function fs_invoice_number(string $orderId): string {
    return preg_match('/^ORD-/i', $orderId) ? 'INV-' . substr($orderId, 4) : 'INV-' . $orderId;
}

/** The file name offered to the browser; only safe characters. */
function fs_invoice_filename(string $orderId): string {
    return 'FreshSupply-' . preg_replace('/[^A-Za-z0-9\-]/', '', fs_invoice_number($orderId)) . '.pdf';
}

/** Everything that is printed, taken from one order row. */
function fs_invoice_data(array $o): array {
    $rows = [];
    foreach ((json_decode((string)($o['items'] ?? '[]'), true) ?: []) as $it) {
        if (!is_array($it)) continue;
        $qty   = (float)($it['qty'] ?? 0);
        $price = (float)($it['price'] ?? 0);
        $unit  = (string)($it['unit'] ?? 'Kg');
        $rows[] = [
            'name'   => (string)($it['name'] ?? 'Item'),
            'qty'    => fs_invoice_qty($qty, $unit),
            'rate'   => fs_invoice_money($price) . ' / ' . (strcasecmp($unit, 'Kg') === 0 ? 'kg' : fs_invoice_unit($unit)),
            'amount' => round($price * $qty, 2),
        ];
    }

    $pay = fs_order_paid($o);   // cash | upi | razorpay (earlier orders) | '' (delivered before payments were recorded)
    $paidAt = $pay['paid_at'] ? date('d M Y, h:i A', strtotime(fs_local_time((string)$pay['paid_at']))) : '';
    $placed   = fs_local_time((string)($o['created_at'] ?? ''));
    $delivery = !empty($o['delivery_date']) ? date('d M Y', strtotime((string)$o['delivery_date'])) : '';
    $slot = str_replace('–', '-', fs_slot_label($o['delivery_slot'] ?? ''));   // the PDF font has no long dash
    if ($delivery !== '' && $slot !== '') $delivery .= ', ' . $slot;
    $statusMap = ['pending' => 'Received', 'confirmed' => 'Confirmed', 'processing' => 'Confirmed',
                  'out_for_delivery' => 'Out for delivery', 'delivered' => 'Delivered'];

    $address = trim((string)getStoreSetting('invoice_business_address', ''));
    $site = (string)parse_url((string)(defined('APP_URL') ? APP_URL : ''), PHP_URL_HOST);
    if ($site === '' || stripos($site, 'localhost') !== false || stripos($site, 'example') !== false) $site = '';

    return [
        'order_id'   => (string)$o['order_id'],
        'invoice_no' => fs_invoice_number((string)$o['order_id']),
        'order_date' => $placed !== '' ? date('d M Y, h:i A', strtotime($placed)) : '',
        'delivery'   => $delivery,
        'status'     => $statusMap[(string)($o['status'] ?? '')] ?? ucfirst(str_replace('_', ' ', (string)($o['status'] ?? ''))),
        'method'     => $pay['mode'],
        'pay_ref'    => $pay['ref'],
        'paid_at'    => $paidAt,
        'customer'   => ['name' => trim((string)($o['hotel_name'] ?? '')), 'phone' => trim((string)($o['contact'] ?? '')),
                         'address' => trim((string)($o['delivery_address'] ?? ''))],
        'note'       => fs_order_note((string)($o['instructions'] ?? '')),
        'rows'       => $rows,
        'subtotal'   => (float)$o['subtotal'],
        'transport'  => (float)$o['transport'],
        'total'      => (float)$o['total'],
        'seller'     => [
            'name'    => trim((string)getStoreSetting('invoice_business_name', '')) ?: (defined('APP_NAME') ? APP_NAME : 'FreshSupply'),
            'address' => $address === '' ? [] : array_values(array_filter(array_map('trim', preg_split('/\R/', $address)))),
            'phone'   => defined('SUPPLIER_PHONE') ? (string)SUPPLIER_PHONE : '',
            'email'   => trim((string)getStoreSetting('invoice_email', '')),
            'website' => $site,
            'gstin'   => trim((string)getStoreSetting('invoice_gstin', '')),
            'fssai'   => trim((string)getStoreSetting('invoice_fssai', '')),
            'note'    => trim((string)getStoreSetting('invoice_note', '')),
        ],
    ];
}

/** The page frame: a slim green band on top, a quiet footer with the page count. */
class FS_InvoicePDF extends TCPDF {
    public function Header() {
        $this->SetFillColor(...FS_INV_FOREST);
        $this->Rect(0, 0, 210, 5, 'F');
    }
    public function Footer() {
        $y = 297 - 17;
        $this->SetDrawColor(...FS_INV_LINE);
        $this->SetLineWidth(0.25);
        $this->Line(16, $y, 194, $y);
        $this->SetFont('dejavusans', '', 7);
        $this->SetTextColor(...FS_INV_INK3);
        $this->setCellPaddings(0, 0, 0, 0);
        $this->SetXY(16, $y + 2.5);
        $this->Cell(130, 4, 'Thank you for ordering with FreshSupply. Skip the market rush.', 0, 0, 'L');
        $this->SetXY(146, $y + 2.5);
        $this->Cell(48, 4, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(), 0, 0, 'R');
        $this->SetXY(16, $y + 6.5);
        $this->Cell(178, 4, 'This is a computer-generated invoice and does not need a signature.', 0, 0, 'L');
    }
    /** Text the font can draw: anything it has no glyph for (other scripts, emoji) is left out instead of printed as boxes. */
    public function clean(string $s, string $style = ''): string {
        $out = '';
        foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
            if ($ch === "\n" || $ch === "\t" || $this->isCharDefined(mb_ord($ch, 'UTF-8'), 'dejavusans', $style)) $out .= $ch;
        }
        return trim((string)preg_replace('/[ \t]{2,}/', ' ', $out));
    }
}

/** The invoice as PDF bytes. */
function fs_invoice_pdf(array $d): string {
    $pdf = new FS_InvoicePDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $s = $d['seller'];
    $pdf->setCreator($s['name']);
    $pdf->setAuthor($s['name']);
    $pdf->setTitle('Invoice ' . $d['invoice_no']);
    $pdf->setSubject('Invoice for order ' . $d['order_id']);
    $pdf->setMargins(16, 14, 16);
    $pdf->setHeaderMargin(0);
    $pdf->setFooterMargin(0);
    $pdf->setAutoPageBreak(true, 24);
    $pdf->setFontSubsetting(true);
    $pdf->setPrintHeader(true);
    $pdf->setPrintFooter(true);
    $pdf->AddPage();
    $pdf->setCellPaddings(0, 0, 0, 0);
    $pdf->setCellHeightRatio(1.25);

    $font = function (string $style = '', float $size = 9, array $color = FS_INV_INK) use ($pdf) {
        $pdf->SetFont('dejavusans', $style, $size);
        $pdf->SetTextColor(...$color);
    };
    $label = function (string $text, float $x, float $y, float $w, string $align = 'L') use ($pdf, $font) {
        $font('B', 6.8, FS_INV_MOSS);
        $pdf->setFontSpacing(0.35);
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 3.5, strtoupper($text), 0, 0, $align);
        $pdf->setFontSpacing(0);
    };

    /* ── Title: logo on the left, INVOICE and its number on the right ── */
    $pdf->Image(BASEPATH . '/assets/images/brand/invoice-logo.jpg', 16, 14, 54, 0, 'JPG', '', '', false, 300);
    $font('B', 23, FS_INV_FOREST);
    $pdf->SetXY(100, 13);
    $pdf->Cell(94, 10, 'INVOICE', 0, 0, 'R');
    $font('', 8.5, FS_INV_INK3);
    $pdf->SetXY(100, 24);
    $pdf->Cell(94, 5, 'No. ' . $d['invoice_no'], 0, 0, 'R');

    // payment badge
    $paid = in_array($d['method'], ['cash', 'upi', 'razorpay'], true);
    $badge = ['cash' => 'PAID IN CASH', 'upi' => 'PAID BY UPI', 'razorpay' => 'PAID ONLINE'][$d['method']] ?? 'DELIVERED';
    $font('B', 7, $paid ? [255, 255, 255] : FS_INV_INK);
    $pdf->setFontSpacing(0.3);
    $bw = $pdf->GetStringWidth($badge) + 9;
    $pdf->SetFillColor(...($paid ? FS_INV_MOSS : FS_INV_BEIGE));
    $pdf->RoundedRect(194 - $bw, 31, $bw, 6.2, 3.1, '1111', 'F');
    $pdf->SetXY(194 - $bw, 31);
    $pdf->Cell($bw, 6.2, $badge, 0, 0, 'C');
    $pdf->setFontSpacing(0);

    $pdf->SetDrawColor(...FS_INV_LINE);
    $pdf->SetLineWidth(0.3);
    $pdf->Line(16, 41, 194, 41);

    /* ── Three columns: seller, customer, invoice details ── */
    $top = 46;
    $colX = [16, 77, 138];
    $colW = 56;

    // from
    $label('From', $colX[0], $top, $colW);
    $y = $top + 5.5;
    $font('B', 9.5);
    $pdf->SetXY($colX[0], $y);
    $pdf->MultiCell($colW, 4.6, $pdf->clean($s['name'], 'B') ?: 'FreshSupply', 0, 'L', false, 1, $colX[0], $y);
    $font('', 8, FS_INV_INK2);
    $lines = [];
    foreach ($s['address'] as $ln) $lines[] = $pdf->clean($ln);
    if ($s['phone'] !== '')   $lines[] = 'Phone: ' . $s['phone'];
    if ($s['email'] !== '')   $lines[] = $s['email'];
    if ($s['website'] !== '') $lines[] = $s['website'];
    if ($s['gstin'] !== '')   $lines[] = 'GSTIN: ' . $s['gstin'];
    if ($s['fssai'] !== '')   $lines[] = 'FSSAI Lic. No.: ' . $s['fssai'];
    $pdf->MultiCell($colW, 4.1, implode("\n", array_filter($lines)), 0, 'L', false, 1, $colX[0], $pdf->GetY() + 0.8);
    $endFrom = $pdf->GetY();

    // billed to
    $label('Billed to', $colX[1], $top, $colW);
    $c = $d['customer'];
    $font('B', 9.5);
    $pdf->MultiCell($colW, 4.6, $pdf->clean($c['name'], 'B') ?: 'Customer', 0, 'L', false, 1, $colX[1], $top + 5.5);
    $font('', 8, FS_INV_INK2);
    $cl = [];
    if ($c['phone'] !== '') $cl[] = 'Phone: ' . $c['phone'];
    if ($c['address'] !== '') $cl[] = $pdf->clean($c['address']);
    $pdf->MultiCell($colW, 4.1, implode("\n", array_filter($cl)), 0, 'L', false, 1, $colX[1], $pdf->GetY() + 0.8);
    $endTo = $pdf->GetY();

    // details
    $label('Invoice details', $colX[2], $top, $colW);
    $pairs = [['Order ID', $d['order_id']], ['Order date', $d['order_date']], ['Delivery date', $d['delivery']],
              $d['paid_at'] !== '' ? ['Paid on', $d['paid_at']] : ['Status', $d['status']],
              ['Payment', ['cash' => 'Cash', 'upi' => 'UPI', 'razorpay' => 'Paid online'][$d['method']] ?? 'On delivery']];
    $py = $top + 5.5;
    foreach ($pairs as [$k, $v]) {
        if ($v === '') continue;
        $font('', 7.6, FS_INV_INK3);
        $pdf->SetXY($colX[2], $py);
        $pdf->Cell(21, 4.4, $k, 0, 0, 'L');
        $font('B', 7.6, FS_INV_INK);
        $pdf->MultiCell($colW - 21, 4.4, $v, 0, 'L', false, 1, $colX[2] + 21, $py);
        $py = max($py + 4.9, $pdf->GetY() + 0.5);
    }
    $y = max($endFrom, $endTo, $py) + 9;

    /* ── Items table ── */
    $cols = [['#', 11, 'C'], ['Item', 69, 'L'], ['Quantity', 28, 'R'], ['Rate', 36, 'R'], ['Amount', 34, 'R']];
    $limit = 297 - 24;
    $tableHead = function (float $yy) use ($pdf, $cols, $font) {
        $pdf->SetFillColor(...FS_INV_BEIGE);
        $pdf->Rect(16, $yy, 178, 8, 'F');
        $font('B', 7, FS_INV_INK2);
        $pdf->setFontSpacing(0.3);
        $x = 16;
        foreach ($cols as [$t, $w, $al]) {
            $pdf->setCellPaddings(2.5, 0, 2.5, 0);
            $pdf->SetXY($x, $yy);
            $pdf->Cell($w, 8, strtoupper($t), 0, 0, $al, false, '', 0, false, 'T', 'M');
            $x += $w;
        }
        $pdf->setFontSpacing(0);
        $pdf->setCellPaddings(0, 0, 0, 0);
        return $yy + 8;
    };
    $y = $tableHead($y);
    foreach ($d['rows'] as $i => $r) {
        $name = $pdf->clean($r['name']) ?: 'Item';
        $font('', 8.8);
        $pdf->setCellPaddings(2.5, 0, 2.5, 0);
        $lines = max(1, $pdf->getNumLines($name, $cols[1][1]));
        $h = max(9.5, 4.9 * $lines + 4.6);
        if ($y + $h > $limit) {
            $pdf->AddPage();
            $y = $tableHead(14);
            $pdf->setCellPaddings(2.5, 0, 2.5, 0);   // the new page's footer resets it
        }
        $x = 16;
        $font('', 8.5, FS_INV_INK3);
        $pdf->SetXY($x, $y + 2.3);
        $pdf->Cell($cols[0][1], 5, (string)($i + 1), 0, 0, 'C');
        $x += $cols[0][1];
        $font('', 8.8);
        if ($lines === 1) { $pdf->SetXY($x, $y + 2.3); $pdf->Cell($cols[1][1], 5, $name, 0, 0, 'L'); }
        else $pdf->MultiCell($cols[1][1], 4.9, $name, 0, 'L', false, 0, $x, $y + 2.3);
        $x += $cols[1][1];
        $font('', 8.6, FS_INV_INK2);
        $pdf->SetXY($x, $y + 2.3);
        $pdf->Cell($cols[2][1], 5, $r['qty'], 0, 0, 'R');
        $x += $cols[2][1];
        $pdf->SetXY($x, $y + 2.3);
        $pdf->Cell($cols[3][1], 5, $r['rate'], 0, 0, 'R');
        $x += $cols[3][1];
        $font('B', 9);
        $pdf->SetXY($x, $y + 2.3);
        $pdf->Cell($cols[4][1], 5, fs_invoice_money($r['amount']), 0, 0, 'R');
        $y += $h;
        $pdf->SetDrawColor(...FS_INV_LINE);
        $pdf->SetLineWidth(0.2);
        $pdf->Line(16, $y, 194, $y);
    }
    $pdf->setCellPaddings(0, 0, 0, 0);
    $y += 8;

    /* ── Totals (right) and words, payment, notes (left) ── */
    if ($y + 62 > $limit) { $pdf->AddPage(); $y = 20; }
    $tx = 116; $tw = 78;
    $line = function (string $k, string $v, float $yy, bool $strong = false) use ($pdf, $font, $tx, $tw) {
        $font($strong ? 'B' : '', 9, $strong ? FS_INV_INK : FS_INV_INK2);
        $pdf->SetXY($tx, $yy);
        $pdf->Cell(44, 6, $k, 0, 0, 'L');
        $font('B', 9, FS_INV_INK);
        $pdf->Cell($tw - 44, 6, $v, 0, 0, 'R');
    };
    $line('Subtotal', fs_invoice_money($d['subtotal']), $y);
    $line('Delivery charge', $d['transport'] > 0 ? fs_invoice_money($d['transport']) : 'Free', $y + 6.8);
    $pdf->SetDrawColor(...FS_INV_LINE);
    $pdf->Line($tx, $y + 14.2, $tx + $tw, $y + 14.2);
    $pdf->SetFillColor(...FS_INV_FOREST);
    $pdf->RoundedRect($tx, $y + 17, $tw, 12, 2.2, '1111', 'F');
    $font('B', 9.5, [255, 255, 255]);
    $pdf->SetXY($tx + 5, $y + 17);
    $pdf->Cell(30, 12, 'Total', 0, 0, 'L', false, '', 0, false, 'T', 'M');
    $font('B', 12.5, [255, 255, 255]);
    $pdf->Cell($tw - 40, 12, fs_invoice_money($d['total']), 0, 0, 'R', false, '', 0, false, 'T', 'M');
    if ($paid) {
        $line('Amount paid', fs_invoice_money($d['total']), $y + 32.2);
        $line('Balance due', fs_invoice_money(0), $y + 38.6, true);
    } else {
        $line('Payable on delivery', fs_invoice_money($d['total']), $y + 32.2, true);
    }
    $rightEnd = $y + ($paid ? 45 : 39);

    $lx = 16; $lw = 90;
    $label('Amount in words', $lx, $y, $lw);
    $font('', 8.6, FS_INV_INK2);
    $pdf->MultiCell($lw, 4.5, fs_invoice_words($d['total']), 0, 'L', false, 1, $lx, $y + 5.2);
    $ly = $pdf->GetY() + 4;
    $label('Payment', $lx, $ly, $lw);
    $font('', 8.6, FS_INV_INK2);
    $payText = [
        'cash'     => 'Paid in cash on delivery. Received by our delivery person.',
        'upi'      => 'Paid by UPI on delivery.' . ($d['pay_ref'] !== '' ? "\nTransaction ID: " . $d['pay_ref'] : "\nPayment confirmed by our delivery person."),
        'razorpay' => 'Paid online through Razorpay.' . ($d['pay_ref'] !== '' ? "\nReference: " . $d['pay_ref'] : ''),
    ][$d['method']] ?? 'Cash or UPI on delivery.';
    $pdf->MultiCell($lw, 4.5, $payText, 0, 'L', false, 1, $lx, $ly + 5.2);
    $ly = $pdf->GetY() + 4;
    $noteText = trim(($d['note'] !== '' ? $pdf->clean($d['note']) : '') . ($d['note'] !== '' && $s['note'] !== '' ? "\n\n" : '') . ($s['note'] !== '' ? $pdf->clean($s['note']) : ''));
    if ($noteText !== '') {
        $label($d['note'] !== '' ? 'Notes' : 'Note', $lx, $ly, $lw);
        $font('', 8.4, FS_INV_INK2);
        $pdf->MultiCell($lw, 4.4, $noteText, 0, 'L', false, 1, $lx, $ly + 5.2);
        $ly = $pdf->GetY();
    }

    /* ── Closing line ── */
    $y = max($rightEnd, $ly) + 12;
    if ($y > $limit - 8) { $pdf->AddPage(); $y = 20; }
    $pdf->SetDrawColor(...FS_INV_LINE);
    $pdf->Line(16, $y, 194, $y);
    $font('', 8, FS_INV_INK3);
    $help = 'Questions about this invoice?' . ($s['phone'] !== '' ? ' Call or WhatsApp ' . $s['phone'] . '.' : '') . ' Quote order ' . $d['order_id'] . '.';
    $pdf->SetXY(16, $y + 4);
    $pdf->Cell(178, 5, $help, 0, 0, 'C');

    return $pdf->Output('invoice.pdf', 'S');
}
