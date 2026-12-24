<?php
/**
 * FreshSupply - staff_push.php
 * Notifications for the people who run the shop, on phones where they are signed in to the admin and allowed them.
 *  - whoever handles orders: a new order, and an order the customer cancelled
 *  - delivery people (they deliver but do not handle orders): a new stop, a changed stop, a cancelled stop
 */
require_once __DIR__ . '/push.php';
require_once __DIR__ . '/auth.php';

/** Is an order in this state on the route list? */
function fs_on_route(string $status): bool {
    return in_array($status, ['confirmed', 'processing', 'out_for_delivery'], true);
}

/** The words of one staff alert. $o is the order row. */
function fs_staff_message(array $o, string $event): ?array {
    $id    = (string)$o['order_id'];
    $name  = (string)($o['hotel_name'] ?: $o['contact']);
    $area  = (string)($o['delivery_area'] ?? '');
    $money = 'Rs ' . rtrim(rtrim(number_format((float)$o['total'], 2, '.', ''), '0'), '.');
    $day   = !empty($o['delivery_date']) ? date('D, d M', strtotime((string)$o['delivery_date'])) : '';
    $who   = $name . ($area !== '' ? ', ' . $area : '');
    $stop  = ($area !== '' ? $area : $name) . '. ' . $money . ', deliver ' . $day . '.';

    $text = [
        'new'                => ['New order ' . $money, $who . '. ' . (string)($o['items_text'] ?? '') . '. Deliver ' . $day . '.'],
        'customer_cancelled' => ['Order cancelled by the customer', $who . '. ' . $money . ', was for ' . $day . '. Do not pack it.'],
        'stop_added'         => ['New delivery stop', $stop],
        'stop_changed'       => ['A delivery stop changed', $stop . ' Check the amount to collect.'],
        'stop_removed'       => ['Stop cancelled', 'Do not deliver order ' . $id . ' (' . ($area !== '' ? $area : $name) . ').'],
    ][$event] ?? null;
    if (!$text) return null;
    $delivery = strpos($event, 'stop_') === 0;
    return ['title' => $text[0], 'body' => $text[1], 'tag' => 'staff-' . $id,
            'url' => $delivery ? 'admin/delivery.php' : 'admin/orders.php?search=' . rawurlencode($id),
            'kind' => $delivery ? 'staff-delivery' : 'staff-order'];
}

/**
 * The phones of signed-in staff whose access passes $wants. A phone is told nothing once the account is
 * switched off, or its password was changed or reset.
 */
function fs_staff_phones(callable $wants, int $exceptAdmin = 0): array {
    if (!fs_ensure_push()) return [];
    $subs = db()->query('SELECT id, endpoint, p256dh, auth, admin_id, admin_mark FROM push_subscriptions WHERE admin_id IS NOT NULL ORDER BY id DESC LIMIT 200')->fetchAll();
    $find = db()->prepare('SELECT * FROM admins WHERE id = ? AND is_active = 1');
    $people = []; $phones = [];
    foreach ($subs as $s) {
        $who = (int)$s['admin_id'];
        if ($who === $exceptAdmin) continue;   // no alert for what you just did yourself
        if (!array_key_exists($who, $people)) { $find->execute([$who]); $people[$who] = $find->fetch() ?: null; }
        $row = $people[$who];
        if (!$row || !hash_equals(fs_admin_password_mark((string)$row['password_hash']), (string)$s['admin_mark'])) continue;
        if ($wants(fs_admin_row_access($row))) $phones[] = $s;
    }
    return $phones;
}

/** Send one staff alert. Returns how many phones accepted it; registrations that are gone are removed. */
function fs_push_staff(array $msg, callable $wants, int $exceptAdmin = 0): int {
    $sent = 0;
    foreach (fs_staff_phones($wants, $exceptAdmin) as $s) {
        $code = fs_webpush_send($s, $msg);
        if ($code >= 200 && $code < 300) { $sent++; db()->prepare('UPDATE push_subscriptions SET last_ok = NOW() WHERE id = ?')->execute([$s['id']]); }
        elseif ($code === 404 || $code === 410) db()->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([$s['id']]);
    }
    return $sent;
}

/** Who gets a kind of alert: order alerts go to whoever handles orders, stop alerts to people who only deliver. */
function fs_staff_wants(string $kind): callable {
    return $kind === 'staff-delivery'
        ? fn(array $can) => in_array('delivery', $can, true) && !in_array('orders', $can, true)
        : fn(array $can) => in_array('orders', $can, true);
}

/** Tell the right staff about an order. Safe to call after the response; never throws. */
function fs_push_staff_order(string $orderId, string $event, int $exceptAdmin = 0): void {
    try {
        $q = db()->prepare('SELECT * FROM orders WHERE order_id = ?'); $q->execute([$orderId]);
        $o = $q->fetch(PDO::FETCH_ASSOC);
        if (!$o || ($event === 'stop_changed' && !fs_on_route((string)$o['status']))) return;
        $msg = fs_staff_message($o, $event);
        if (!$msg) return;
        fs_push_staff($msg, fs_staff_wants($msg['kind']), $exceptAdmin);
    } catch (Throwable $e) {
        error_log('[FreshSupply] staff push failed: ' . $e->getMessage());
    }
}

/** A customer says they paid by UPI: whoever handles orders is asked to look in the UPI app. */
function fs_push_staff_upi(string $orderId): void {
    try {
        $q = db()->prepare('SELECT order_id, hotel_name, contact, total, upi_claim_ref FROM orders WHERE order_id = ?'); $q->execute([$orderId]);
        $o = $q->fetch(PDO::FETCH_ASSOC);
        if (!$o) return;
        $money = 'Rs ' . rtrim(rtrim(number_format((float)$o['total'], 2, '.', ''), '0'), '.');
        $ref   = (string)($o['upi_claim_ref'] ?? '');
        fs_push_staff(['title' => 'Check UPI payment ' . $money,
            'body' => ($o['hotel_name'] ?: $o['contact']) . ' says they paid order ' . $orderId . ($ref !== '' ? ', transaction ' . $ref : '') . '. Check your UPI app.',
            'tag' => 'upi-' . $orderId, 'url' => 'admin/orders.php?search=' . rawurlencode($orderId), 'kind' => 'staff-order'], fs_staff_wants('staff-order'));
    } catch (Throwable $e) {
        error_log('[FreshSupply] UPI alert failed: ' . $e->getMessage());
    }
}

/** A message came in from the Customer support form. */
function fs_push_staff_contact(string $name, string $subject, string $message): void {
    try {
        $text = trim(preg_replace('/\s+/u', ' ', ($subject !== '' ? $subject . ': ' : '') . $message));
        fs_push_staff(['title' => 'Message from ' . mb_substr(trim($name), 0, 40),
            'body' => mb_strlen($text) > 140 ? mb_substr($text, 0, 137) . '...' : $text,
            'tag' => 'contact-' . time(), 'url' => 'admin/inbox.php', 'kind' => 'staff-order'], fs_staff_wants('staff-order'));
    } catch (Throwable $e) {
        error_log('[FreshSupply] message alert failed: ' . $e->getMessage());
    }
}

/** An order changed state: add it to, or take it off, the delivery people's list. */
function fs_staff_on_status(string $orderId, string $old, string $new, int $exceptAdmin = 0): void {
    if (!fs_on_route($old) && fs_on_route($new)) fs_push_staff_order($orderId, 'stop_added', $exceptAdmin);
    elseif (fs_on_route($old) && in_array($new, ['cancelled', 'failed', 'pending'], true)) fs_push_staff_order($orderId, 'stop_removed', $exceptAdmin);
}
