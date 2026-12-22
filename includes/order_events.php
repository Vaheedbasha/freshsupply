<?php
/**
 * FreshSupply — order_events.php
 * What happens after an order is placed, changed or cancelled:
 *   - the row in the Google Sheet is created or updated (one row per order, found by Order ID)
 *   - the owners get an email
 * Everything here runs after the customer already has their answer, and never throws.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/areas.php';

/** Send the reply now and keep working in the background, so the customer is not kept waiting for the sheet or the mail. */
function fs_finish_response(): void {
    ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); return; }
    if (function_exists('litespeed_finish_request')) { litespeed_finish_request(); return; }
    while (ob_get_level() > 0) { @ob_end_flush(); }
    @flush();
}

/** Run $fn after the reply has gone out (also after an exit). The session is released first, so it cannot hold up the customer's next page. */
function fs_after_response(callable $fn): void {
    register_shutdown_function(function () use ($fn) {
        fs_finish_response();
        if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();
        try { $fn(); } catch (Throwable $e) { error_log('[FreshSupply] after-response work failed: ' . $e->getMessage()); }
    });
}

function fs_order_row(string $orderId): ?array {
    $q = db()->prepare('SELECT * FROM orders WHERE order_id = ? LIMIT 1');
    $q->execute([$orderId]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/** The online payment is kept as a note at the start of the instructions; give it back as separate pieces. */
function fs_order_payment(string $instructions): array {
    if (preg_match('/\[Payment: Razorpay \| Ref: (\S+)/', $instructions, $m)) return ['razorpay', $m[1]];
    return ['cod', ''];
}
function fs_order_note(string $instructions): string {
    return trim((string)preg_replace('/\[Payment:[^\]]*\]/', '', $instructions));
}

/** Text that starts with = + - @ would be read as a formula in a sheet: make it literal. */
function fs_sheet_safe(string $v): string {
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

function fs_map_link($lat, $lng): string {
    return ($lat !== null && $lat !== '' && $lng !== null && $lng !== '') ? 'https://www.google.com/maps?q=' . $lat . ',' . $lng : '';
}

/**
 * A time stored by the database (NOW()), shown in the site's own time (India).
 * The database clock can differ from the site's: on the live server MySQL runs in UTC, so an order placed
 * at 4:00 pm showed as 10:30 am. The gap is read from the database itself, so it is right wherever the
 * site runs. $dbOffset (seconds the database clock is ahead of UTC) is only passed by tests.
 */
function fs_local_time(string $dbTime, ?int $dbOffset = null): string {
    if ($dbTime === '') return '';
    try {
        if ($dbOffset === null) {
            $dbOffset = (int)db()->query('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())')->fetchColumn();
        }
        $utc = (new DateTimeImmutable($dbTime, new DateTimeZone('UTC')))->getTimestamp() - $dbOffset;
        return date('Y-m-d H:i:s', $utc);
    } catch (Throwable $e) {
        return $dbTime;
    }
}

/** One order, as the sheet script receives it. The first keys are the old ones, so an older script keeps working. */
function fs_sheet_payload(array $o, string $action): array {
    [$method, $ref] = fs_order_payment((string)($o['instructions'] ?? ''));
    return [
        'action'         => $action,                       // new | update | cancel | status
        'timestamp'      => date('Y-m-d H:i:s'),           // when this happened
        'placed_at'      => fs_local_time((string)($o['created_at'] ?? '')),
        'order_id'       => (string)$o['order_id'],
        'hotel_id'       => (string)($o['hotel_id'] ?? ''),
        'hotel_name'     => fs_sheet_safe((string)($o['hotel_name'] ?? '')),
        'contact'        => fs_sheet_safe((string)($o['contact'] ?? '')),
        'delivery_date'  => (string)($o['delivery_date'] ?? ''),
        'items'          => (string)($o['items_text'] ?? ''),
        'subtotal'       => (float)($o['subtotal'] ?? 0),
        'transport'      => (float)($o['transport'] ?? 0),
        'total'          => (float)($o['total'] ?? 0),
        // the sheet has no slot column, so it rides in front of the note
        'instructions'   => fs_sheet_safe(trim((fs_slot_label($o['delivery_slot'] ?? '') !== '' ? 'Time slot: ' . fs_slot_label($o['delivery_slot']) . '. ' : '')
                            . (fs_eta_label($o['eta_at'] ?? null) !== '' ? 'Arrive by: ' . fs_eta_label($o['eta_at']) . '. ' : '')
                            . fs_order_note((string)($o['instructions'] ?? '')))),
        'address'        => fs_sheet_safe((string)($o['delivery_address'] ?? '')),
        'status'         => (string)($o['status'] ?? ''),
        'payment_method' => $method,
        'payment_id'     => $ref,
        'map_link'       => fs_map_link($o['geo_lat'] ?? null, $o['geo_lng'] ?? null),
    ];
}

/** POST one JSON payload to the Google Apps Script web app. Silent when it is not set up. */
function fs_sheet_post(array $payload): void {
    $url = defined('GOOGLE_SCRIPT_URL') ? (string)GOOGLE_SCRIPT_URL : '';
    if ($url === '' || strpos($url, 'YOUR_SCRIPT_ID') !== false || strpos($url, 'PASTE_YOUR') !== false) return;
    if (!function_exists('curl_init')) return;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    curl_exec($ch);
    if (curl_errno($ch)) error_log('[FreshSupply] sheet push failed: ' . curl_error($ch));
    curl_close($ch);
}

/** Put the current state of an order in the sheet (new row, or the same row updated). */
function fs_push_order(string $orderId, string $action): void {
    try {
        $o = fs_order_row($orderId);
        if ($o) fs_sheet_post(fs_sheet_payload($o, $action));
    } catch (Throwable $e) { error_log('[FreshSupply] sheet push failed: ' . $e->getMessage()); }
}

/** A contact-form message, for the "Messages" tab of the sheet (not the orders). */
function fs_push_message(array $m): void {
    try {
        fs_sheet_post([
            'type' => 'feedback', 'action' => 'feedback', 'timestamp' => date('Y-m-d H:i:s'),
            'name' => fs_sheet_safe((string)($m['name'] ?? '')), 'email' => fs_sheet_safe((string)($m['email'] ?? '')),
            'phone' => fs_sheet_safe((string)($m['phone'] ?? '')), 'subject' => fs_sheet_safe((string)($m['subject'] ?? '')),
            'message' => fs_sheet_safe((string)($m['message'] ?? '')), 'source' => (string)($m['source'] ?? 'customer_support'),
        ]);
    } catch (Throwable $e) { error_log('[FreshSupply] message push failed: ' . $e->getMessage()); }
}

// ── Owner emails ──────────────────────────────────────────────

/** Where order emails go: the addresses in Admin > Settings, else the shop's own mailbox. */
function fs_order_notify_recipients(): array {
    require_once __DIR__ . '/store.php';
    $list = preg_split('/[\s,;]+/', getStoreSetting('order_notify_email', ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (!$list && defined('SMTP_USER')) $list = [(string)SMTP_USER];
    $out = [];
    foreach ($list as $e) if (filter_var($e, FILTER_VALIDATE_EMAIL) && !isset($out[strtolower($e)])) $out[strtolower($e)] = $e;
    return array_slice(array_values($out), 0, 5);
}

/** Tell the owners about an order. $event is 'new' or 'cancelled'. */
function fs_notify_owners(string $orderId, string $event = 'new'): void {
    try {
        if (!defined('SMTP_USER') || !filter_var(SMTP_USER, FILTER_VALIDATE_EMAIL) || !defined('SMTP_PASS') || SMTP_PASS === '') return;
        $to = fs_order_notify_recipients();
        $o = $to ? fs_order_row($orderId) : null;
        if (!$o) return;
        require_once __DIR__ . '/mailer.php';

        [$method, $ref] = fs_order_payment((string)$o['instructions']);
        $total = number_format((float)$o['total'], 2);
        $day = $o['delivery_date'] ? date('D, d M', strtotime((string)$o['delivery_date'])) : '';
        if (fs_slot_label($o['delivery_slot'] ?? '') !== '') $day .= ', ' . fs_slot_label($o['delivery_slot']);
        if (fs_eta_label($o['eta_at'] ?? null) !== '') $day .= ', arrive by ' . fs_eta_label($o['eta_at']);
        $pay = $method === 'razorpay' ? 'Paid online (Razorpay' . ($ref ? ', ref ' . $ref : '') . ')' : 'Cash or UPI on delivery: collect Rs ' . $total;
        $map = fs_map_link($o['geo_lat'] ?? null, $o['geo_lng'] ?? null);
        $note = fs_order_note((string)$o['instructions']);
        $admin = fs_site_url() . '/admin/orders.php?search=' . rawurlencode($orderId);
        $head = $event === 'cancelled' ? 'ORDER CANCELLED by the customer' : 'NEW ORDER';
        $items = array_filter(array_map('trim', explode(',', (string)$o['items_text'])));

        $lines = [$head . ' ' . $orderId, '',
            'Customer: ' . $o['hotel_name'] . ', ' . $o['contact'],
            'Deliver: ' . $day,
            'Address: ' . $o['delivery_address']];
        if ($map) $lines[] = 'Map pin: ' . $map;
        $lines[] = ''; $lines[] = 'Items:';
        foreach ($items as $i) $lines[] = '  - ' . $i;
        $lines[] = ''; $lines[] = 'Subtotal: Rs ' . number_format((float)$o['subtotal'], 2) . '   Delivery: Rs ' . number_format((float)$o['transport'], 2) . '   TOTAL: Rs ' . $total;
        $lines[] = 'Payment: ' . $pay;
        if ($note !== '') { $lines[] = ''; $lines[] = 'Customer note: ' . $note; }
        $lines[] = ''; $lines[] = 'Open in admin: ' . $admin;
        $text = implode("\n", $lines);

        require_once __DIR__ . '/mailer.php';
        $html = fs_email_html($head . ' ' . $orderId, $o['hotel_name'] . ' | Rs ' . $total, array_values(array_filter([
            ['rows' => array_values(array_filter([
                ['Customer', (string)$o['hotel_name']], ['Phone', (string)$o['contact'], 'tel:' . preg_replace('/[^0-9+]/', '', (string)$o['contact'])],
                ['Deliver', $day], ['Address', (string)$o['delivery_address']], $map ? ['Map pin', 'Open in Maps', $map] : null,
            ]))],
            ['title' => 'Items', 'list' => $items],
            ['title' => 'Bill', 'rows' => [['Subtotal', 'Rs ' . number_format((float)$o['subtotal'], 2)], ['Delivery', (float)$o['transport'] > 0 ? 'Rs ' . number_format((float)$o['transport'], 2) : 'Free'], ['Total', 'Rs ' . $total], ['Payment', $pay]]],
            $note !== '' ? ['title' => 'Customer note', 'text' => $note] : null,
        ])), ['Open in admin', $admin]);

        $subject = ($event === 'cancelled' ? 'Cancelled: ' : 'New order: ') . $orderId . ' | Rs ' . $total . ' | ' . $o['hotel_name'];
        foreach ($to as $addr) sendSmtpMail($addr, $subject, $text, $html, APP_NAME . ' Orders');
    } catch (Throwable $e) { error_log('[FreshSupply] owner email failed: ' . $e->getMessage()); }
}
