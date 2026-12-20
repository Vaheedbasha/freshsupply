<?php
/**
 * FreshSupply - refunds.php
 * Refunds on delivered orders, each with a numbered credit note (CN-00001) the customer can download.
 * Money is handed back outside the site (cash or UPI); this records it.
 * The refunded total of an order can never pass what the customer paid.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/invoice.php';

const FS_REFUND_METHODS = ['cash' => 'Cash', 'upi' => 'UPI'];
const FS_REFUND_REASONS = ['Item missing', 'Quality problem', 'Wrong item', 'Weight was short', 'Delivered late', 'Other'];

function fs_ensure_refunds(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS order_refunds (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            order_id VARCHAR(30) NOT NULL,
            credit_no VARCHAR(16) NOT NULL DEFAULT \'\',
            amount DECIMAL(10,2) NOT NULL,
            reason VARCHAR(200) NOT NULL DEFAULT \'\',
            method VARCHAR(8) NOT NULL DEFAULT \'cash\',
            ref VARCHAR(40) NOT NULL DEFAULT \'\',
            created_by VARCHAR(60) NOT NULL DEFAULT \'\',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_order (order_id), KEY idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('[FreshSupply] refunds table failed: ' . $e->getMessage());
        return $ok = false;
    }
}

/** Refunds of one order, oldest first. */
function fs_order_refunds(string $orderId): array {
    if (!fs_ensure_refunds()) return [];
    try {
        $q = db()->prepare('SELECT * FROM order_refunds WHERE order_id = ? ORDER BY id'); $q->execute([$orderId]);
        return $q->fetchAll();
    } catch (Throwable $e) { return []; }
}
function fs_refund_total(string $orderId): float {
    $t = 0.0; foreach (fs_order_refunds($orderId) as $r) $t += (float)$r['amount']; return round($t, 2);
}

/**
 * Record a refund. Returns [true, $row] or [false, 'message'].
 * Only a delivered order can be refunded, and never more than its total minus earlier refunds.
 */
function fs_refund_create(string $orderId, $amount, string $reason, string $method, string $ref, string $by): array {
    if (!fs_ensure_refunds()) return [false, 'Refunds are not available right now.'];
    $reason = trim(mb_substr($reason, 0, 200));
    $ref    = trim(mb_substr($ref, 0, 40));
    if (!isset(FS_REFUND_METHODS[$method])) return [false, 'Choose how the money goes back.'];
    if (!is_numeric($amount) || (float)$amount <= 0) return [false, 'Enter the amount to refund.'];
    if ($reason === '') return [false, 'Give a short reason.'];
    if ($ref !== '' && !preg_match('/^[A-Za-z0-9._\-\/ ]{1,40}$/', $ref)) return [false, 'The reference has characters we cannot keep.'];
    $amount = round((float)$amount, 2);
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $q = $pdo->prepare('SELECT order_id, status, total FROM orders WHERE order_id = ? FOR UPDATE'); $q->execute([$orderId]);
        $o = $q->fetch();
        if (!$o) { $pdo->rollBack(); return [false, 'Order not found.']; }
        if ($o['status'] !== 'delivered') { $pdo->rollBack(); return [false, 'Only a delivered order can be refunded.']; }
        $s = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM order_refunds WHERE order_id = ?'); $s->execute([$orderId]);
        $left = round((float)$o['total'] - (float)$s->fetchColumn(), 2);
        if ($amount > $left + 0.001) { $pdo->rollBack(); return [false, $left > 0 ? 'You can refund at most ' . fs_money($left) . ' on this order.' : 'This order is already fully refunded.']; }
        $pdo->prepare('INSERT INTO order_refunds (order_id, amount, reason, method, ref, created_by) VALUES (?,?,?,?,?,?)')->execute([$orderId, $amount, $reason, $method, $ref, mb_substr($by, 0, 60)]);
        $id = (int)$pdo->lastInsertId();
        $no = 'CN-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE order_refunds SET credit_no = ? WHERE id = ?')->execute([$no, $id]);
        $pdo->commit();
        $row = $pdo->prepare('SELECT * FROM order_refunds WHERE id = ?'); $row->execute([$id]);
        return [true, $row->fetch()];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[FreshSupply] refund failed: ' . $e->getMessage());
        return [false, 'Could not save the refund. Please try again.'];
    }
}

/** One refund with its order, by credit note number; null when there is none. */
function fs_refund_find(string $creditNo): ?array {
    if (!fs_ensure_refunds() || !preg_match('/^CN-\d{5,}$/', $creditNo)) return null;
    try {
        // Two queries, not a JOIN: the two tables can use different text collations.
        $q = db()->prepare('SELECT * FROM order_refunds WHERE credit_no = ? LIMIT 1');
        $q->execute([$creditNo]);
        $r = $q->fetch();
        if (!$r) return null;
        $o = db()->prepare('SELECT hotel_id, hotel_name, contact, delivery_address, total AS order_total, created_at AS order_created, items, subtotal, transport FROM orders WHERE order_id = ? LIMIT 1');
        $o->execute([$r['order_id']]);
        $order = $o->fetch();
        return $order ? $r + $order : null;
    } catch (Throwable $e) { error_log('[FreshSupply] credit note lookup failed: ' . $e->getMessage()); return null; }
}

class FS_CreditNotePDF extends FS_InvoicePDF {
    public function Footer() {
        $y = 297 - 17;
        $this->SetDrawColor(...FS_INV_LINE);
        $this->SetLineWidth(0.25);
        $this->Line(16, $y, 194, $y);
        $this->SetFont('dejavusans', '', 7);
        $this->SetTextColor(...FS_INV_INK3);
        $this->setCellPaddings(0, 0, 0, 0);
        $this->SetXY(16, $y + 2.5);
        $this->Cell(130, 4, 'FreshSupply. Skip the market rush.', 0, 0, 'L');
        $this->SetXY(16, $y + 6.5);
        $this->Cell(178, 4, 'This is a computer-generated credit note and does not need a signature.', 0, 0, 'L');
    }
}

/** The credit note as PDF bytes. */
function fs_credit_note_pdf(array $r): string {
    $sellerName = trim((string)getStoreSetting('invoice_business_name', '')) ?: (defined('APP_NAME') ? APP_NAME : 'FreshSupply');
    $addr = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)getStoreSetting('invoice_business_address', '')))));
    $pdf = new FS_CreditNotePDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->setCreator($sellerName); $pdf->setAuthor($sellerName);
    $pdf->setTitle('Credit note ' . $r['credit_no']);
    $pdf->setMargins(16, 14, 16); $pdf->setHeaderMargin(0); $pdf->setFooterMargin(0);
    $pdf->setAutoPageBreak(true, 24); $pdf->setFontSubsetting(true);
    $pdf->AddPage(); $pdf->setCellPaddings(0, 0, 0, 0); $pdf->setCellHeightRatio(1.25);
    $font = function (string $style = '', float $size = 9, array $color = FS_INV_INK) use ($pdf) { $pdf->SetFont('dejavusans', $style, $size); $pdf->SetTextColor(...$color); };

    $pdf->Image(BASEPATH . '/assets/images/brand/invoice-logo.jpg', 16, 14, 54, 0, 'JPG', '', '', false, 300);
    $font('B', 21, FS_INV_FOREST); $pdf->SetXY(90, 13); $pdf->Cell(104, 10, 'CREDIT NOTE', 0, 0, 'R');
    $font('', 8.5, FS_INV_INK3);   $pdf->SetXY(90, 24); $pdf->Cell(104, 5, 'No. ' . $r['credit_no'], 0, 0, 'R');
    $pdf->SetDrawColor(...FS_INV_LINE); $pdf->SetLineWidth(0.3); $pdf->Line(16, 41, 194, 41);

    // seller | customer | details
    $cols = [16, 77, 138]; $w = 56; $top = 46;
    $lab = function (string $t, float $x) use ($pdf, $font, $top) { $font('B', 6.8, FS_INV_MOSS); $pdf->setFontSpacing(0.35); $pdf->SetXY($x, $top); $pdf->Cell(56, 3.5, strtoupper($t), 0, 0, 'L'); $pdf->setFontSpacing(0); };
    $lab('From', $cols[0]);
    $font('B', 9.5); $pdf->MultiCell($w, 4.6, $pdf->clean($sellerName, 'B') ?: 'FreshSupply', 0, 'L', false, 1, $cols[0], $top + 5.5);
    $font('', 8, FS_INV_INK2);
    $pdf->MultiCell($w, 4.1, implode("\n", array_map([$pdf, 'clean'], $addr)), 0, 'L', false, 1, $cols[0], $pdf->GetY() + 0.8);
    $e1 = $pdf->GetY();
    $lab('Issued to', $cols[1]);
    $font('B', 9.5); $pdf->MultiCell($w, 4.6, $pdf->clean((string)$r['hotel_name'], 'B') ?: 'Customer', 0, 'L', false, 1, $cols[1], $top + 5.5);
    $font('', 8, FS_INV_INK2);
    $pdf->MultiCell($w, 4.1, 'Phone: ' . $r['contact'], 0, 'L', false, 1, $cols[1], $pdf->GetY() + 0.8);
    $e2 = $pdf->GetY();
    $lab('Details', $cols[2]);
    $when = date('d M Y, h:i A', strtotime(fs_local_time((string)$r['created_at'])));
    $pairs = [['Order ID', $r['order_id']], ['Invoice', fs_invoice_number((string)$r['order_id'])], ['Issued', $when], ['Returned as', FS_REFUND_METHODS[$r['method']] ?? $r['method']]];
    if ($r['ref'] !== '') $pairs[] = ['Reference', $r['ref']];
    $py = $top + 5.5;
    foreach ($pairs as [$k, $v]) {
        $font('', 7.6, FS_INV_INK3); $pdf->SetXY($cols[2], $py); $pdf->Cell(21, 4.4, $k, 0, 0, 'L');
        $font('B', 7.6, FS_INV_INK); $pdf->MultiCell($w - 21, 4.4, $v, 0, 'L', false, 1, $cols[2] + 21, $py);
        $py = max($py + 4.9, $pdf->GetY() + 0.5);
    }
    $y = max($e1, $e2, $py) + 12;

    // the reason and the amount
    $pdf->SetFillColor(...FS_INV_BEIGE); $pdf->Rect(16, $y, 178, 8, 'F');
    $font('B', 7, FS_INV_INK2); $pdf->setFontSpacing(0.3);
    $pdf->SetXY(18.5, $y); $pdf->Cell(120, 8, 'REASON', 0, 0, 'L', false, '', 0, false, 'T', 'M');
    $pdf->SetXY(140, $y); $pdf->Cell(51.5, 8, 'AMOUNT', 0, 0, 'R', false, '', 0, false, 'T', 'M');
    $pdf->setFontSpacing(0); $y += 8;
    $font('', 9.5); $pdf->MultiCell(118, 5, $pdf->clean((string)$r['reason']) ?: 'Refund', 0, 'L', false, 1, 18.5, $y + 3);
    $endText = $pdf->GetY();
    $font('B', 10); $pdf->SetXY(140, $y + 3); $pdf->Cell(51.5, 5, fs_invoice_money($r['amount']), 0, 0, 'R');
    $y = max($endText, $y + 11) + 3;
    $pdf->SetDrawColor(...FS_INV_LINE); $pdf->SetLineWidth(0.2); $pdf->Line(16, $y, 194, $y);

    $y += 8;
    $pdf->SetFillColor(...FS_INV_FOREST); $pdf->RoundedRect(116, $y, 78, 12, 2.2, '1111', 'F');
    $font('B', 9.5, [255, 255, 255]); $pdf->SetXY(121, $y); $pdf->Cell(30, 12, 'Total credited', 0, 0, 'L', false, '', 0, false, 'T', 'M');
    $font('B', 12.5, [255, 255, 255]); $pdf->Cell(38, 12, fs_invoice_money($r['amount']), 0, 0, 'R', false, '', 0, false, 'T', 'M');
    $font('', 8.6, FS_INV_INK2);
    $pdf->MultiCell(90, 4.5, 'Amount in words' . "\n" . fs_invoice_words((float)$r['amount']), 0, 'L', false, 1, 16, $y);
    $y = max($pdf->GetY(), $y + 12) + 6;
    $font('', 8.2, FS_INV_INK3);
    $note = 'Original order total ' . fs_invoice_money($r['order_total']) . '. ' . 'This amount has been returned to you.';
    $pdf->MultiCell(178, 4.3, $note, 0, 'L', false, 1, 16, $y);
    return $pdf->Output('credit-note.pdf', 'S');
}
