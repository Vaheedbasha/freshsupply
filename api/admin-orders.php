<?php
/**
 * FreshSupply — api/admin-orders.php
 * Admin-only order management. No edit time window restriction.
 */
header('Content-Type: application/json');

// Start output buffering to catch any stray output from required files
ob_start();

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/order_events.php';
require_once BASEPATH . '/includes/delivery.php';
require_once BASEPATH . '/includes/audit.php';
require_once BASEPATH . '/includes/stock.php';
require_once BASEPATH . '/includes/push.php';
require_once BASEPATH . '/includes/refunds.php';
require_once BASEPATH . '/includes/pricing.php';

// Admin session check
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isAdminLoggedIn()) {
    ob_clean();
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
// What each action needs (any one of these). Someone who only delivers can do nothing but the last two steps of an order.
$needs = ['dashboard_stats' => ['orders', 'reports'], 'export_csv' => ['orders'], 'list' => ['orders'], 'change_items' => ['orders'],
          'update' => ['orders'], 'status' => ['orders', 'delivery'], 'refund' => ['refunds']];
$deliverOnly = $action === 'status' && !adminCan('orders');
if (!array_filter($needs[$action] ?? [], 'adminCan')) {
    ob_clean();
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Not allowed for this account.']);
    exit;
}
$utc    = new DateTimeZone('UTC');
$ist    = new DateTimeZone('Asia/Kolkata');

/** Helper: clean buffer and output JSON, then exit. */
function jsonOut(array $data, int $code = 200): void {
    ob_clean();
    if ($code !== 200) http_response_code($code);
    echo json_encode($data);
    exit;
}

// ── DASHBOARD STATS ─────────────────────────────────────────
if ($method === 'GET' && $action === 'dashboard_stats') {
    try {
        $total    = db()->query('SELECT COUNT(*) FROM orders')->fetchColumn();
        $pending  = db()->query("SELECT COUNT(*) FROM orders WHERE status='pending'")->fetchColumn();
        $confirmed= db()->query("SELECT COUNT(*) FROM orders WHERE status IN ('confirmed','processing')")->fetchColumn();
        $delivered= db()->query("SELECT COUNT(*) FROM orders WHERE status='delivered'")->fetchColumn();
        $cancelled= db()->query("SELECT COUNT(*) FROM orders WHERE status='cancelled'")->fetchColumn();
        $revenue  = db()->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE status='delivered'")->fetchColumn();
        
        // Weekly orders (last 7 days)
        $weekly = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $count = db()->prepare("SELECT COUNT(*) FROM orders WHERE DATE(created_at) = ?");
            $count->execute([$date]);
            $dayName = date('D', strtotime($date));
            $weekly[] = ['day' => $dayName, 'count' => (int)$count->fetchColumn()];
        }
        
        echo json_encode([
            'success' => true,
            'total_orders' => (int)$total,
            'pending' => (int)$pending,
            'confirmed' => (int)$confirmed,
            'delivered' => (int)$delivered,
            'cancelled' => (int)$cancelled,
            'total_revenue' => adminCan('reports') ? (float)$revenue : null,
            'weekly' => $weekly
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── EXPORT CSV (all orders, no pagination limit) ──────────────
if ($method === 'GET' && $action === 'export_csv') {
    try {
        $orders = db()->query("SELECT * FROM orders ORDER BY created_at DESC")->fetchAll();
        echo json_encode(['success' => true, 'orders' => $orders]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── FETCH ALL ORDERS ──────────────────────────────────────────
if ($method === 'GET' && $action === 'list') {
    $status = $_GET['status'] ?? '';
    $search = trim($_GET['search'] ?? '');
    $limit  = min((int)($_GET['limit'] ?? 100), 500);

    $where  = [];
    $params = [];

    if ($status && in_array($status, ['pending','confirmed','delivered','cancelled'])) {
        $where[]  = 'status = ?';
        $params[] = $status;
    }
    if ($search) {
        $where[]  = '(order_id LIKE ? OR hotel_name LIKE ? OR hotel_id LIKE ?)';
        $like     = "%$search%";
        $params   = array_merge($params, [$like, $like, $like]);
    }

    $whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $sql      = "SELECT * FROM orders $whereStr ORDER BY created_at DESC LIMIT $limit";

    try {
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $orders = $stmt->fetchAll();

        foreach ($orders as &$order) {
            $order['items'] = json_decode($order['items'], true) ?: [];
            // UTC → IST
            $order['created_at'] = (new DateTime($order['created_at'], $utc))
                ->setTimezone($ist)->format('c');
            $order['updated_at'] = (new DateTime($order['updated_at'], $utc))
                ->setTimezone($ist)->format('c');
        }
        unset($order);

        echo json_encode(['success' => true, 'orders' => $orders]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── UPDATE ORDER (admin — no time window) ────────────────────
// ── CHANGE THE VEGETABLES ON AN ORDER (the customer asked by phone or WhatsApp) ──
// Only quantities come from the browser. Vegetables already on the order keep the price the customer was
// given; added ones are priced from the list. All money is worked out here.
if ($method === 'POST' && $action === 'change_items') {
    $data    = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $orderId = trim((string)($data['order_id'] ?? ''));
    try {
        fs_ensure_delivery_columns();
        $q = db()->prepare('SELECT * FROM orders WHERE order_id = ? LIMIT 1');
        $q->execute([$orderId]);
        $order = $q->fetch(PDO::FETCH_ASSOC);
        if (!$order) jsonOut(['success' => false, 'message' => 'Order not found.']);
        $open = ['pending', 'confirmed', 'processing', 'out_for_delivery'];
        if (!in_array($order['status'], $open, true) || !empty($order['pay_mode'])) {
            jsonOut(['success' => false, 'message' => 'This order can no longer be changed.']);
        }

        $old = [];
        foreach (json_decode((string)$order['items'], true) ?: [] as $it) $old[(string)($it['id'] ?? '')] = $it;
        $lines = []; $added = []; $seen = [];
        foreach (is_array($data['items'] ?? null) ? $data['items'] : [] as $it) {
            $id  = (string)($it['id'] ?? '');
            $qty = is_numeric($it['qty'] ?? null) ? (float)$it['qty'] : -1;
            if ($id === '' || $qty < 0 || isset($seen[$id])) jsonOut(['success' => false, 'message' => 'Check the quantities and try again.']);
            $seen[$id] = true;
            if ($qty == 0.0) continue;   // taken off the order
            if (!isset($old[$id])) { $added[] = ['id' => $id, 'qty' => $qty]; continue; }
            $line = ['id' => $old[$id]['id'], 'name' => (string)$old[$id]['name'], 'qty' => $qty, 'unit' => (string)$old[$id]['unit'], 'price' => (float)$old[$id]['price']];
            if (!fs_valid_qty($qty, $line['unit'])) jsonOut(['success' => false, 'message' => 'Invalid quantity for ' . $line['name'] . '.']);
            $lines[] = $line;
        }
        if ($added) {
            $priced = fs_price_cart($added);
            if (!$priced['ok']) jsonOut(['success' => false, 'message' => $priced['error']]);
            foreach ($priced['lines'] as $l) $lines[] = ['id' => $l['veg_id'], 'name' => $l['name'], 'qty' => $l['qty'], 'unit' => $l['unit'], 'price' => $l['price']];
        }
        if (!$lines) jsonOut(['success' => false, 'message' => 'An order needs at least one vegetable. To remove them all, cancel the order.']);

        $subtotal = 0.0;
        foreach ($lines as $l) $subtotal += round($l['price'] * $l['qty'], 2);
        $subtotal = round($subtotal, 2);
        $free = (float)getStoreSetting('free_delivery_threshold', '500');
        $fee  = $subtotal >= $free ? 0.0 : ((float)$order['transport'] > 0 ? (float)$order['transport'] : max(0.0, (float)getTransportFee()));
        $total = round($subtotal + $fee, 2);

        $over = fs_kg_over(fs_stock_lines(array_values($old)), fs_stock_lines($lines));
        if ($over !== '') jsonOut(['success' => false, 'message' => 'One order can take at most ' . FS_KG_MAX_QTY . ' kg of ' . $over . '.']);

        // stock: what is newly needed is taken first (all or nothing), what is no longer needed goes back after saving
        $count = function (array $ls) { $m = []; foreach (fs_stock_lines($ls) as $l) { $q = ($m[$l['veg_id']]['qty'] ?? 0) + $l['qty']; $m[$l['veg_id']] = ['qty' => $q] + $l; } return $m; };
        $was = $count(array_values($old)); $now = $count($lines); $more = []; $less = [];
        foreach ($now + $was as $id => $row) {
            $d = round(($now[$id]['qty'] ?? 0) - ($was[$id]['qty'] ?? 0), 3);
            if ($d > 0) $more[] = ['qty' => $d] + $row;
            if ($d < 0) $less[] = ['qty' => -$d] + $row;
        }
        [$ok, $why] = fs_stock_take($more);
        if (!$ok) jsonOut(['success' => false, 'message' => $why]);

        $u = db()->prepare("UPDATE orders SET items = ?, items_text = ?, subtotal = ?, transport = ?, total = ?, edited = 1
                            WHERE order_id = ? AND status = ? AND pay_mode IS NULL");
        $u->execute([json_encode($lines), fs_items_text($lines), $subtotal, $fee, $total, $orderId, $order['status']]);
        fs_stock_give($less);
        fs_audit('order.edit', $orderId, 'Vegetables changed: ' . fs_items_text($lines) . '. Total ' . fs_money($order['total']) . ' to ' . fs_money($total) . '.');

        $actor = (int)($_SESSION['admin_id'] ?? 0);
        fs_after_response(function () use ($orderId, $total, $actor) {
            require_once BASEPATH . '/includes/staff_push.php';
            fs_push_staff_order($orderId, 'stop_changed', $actor);
            fs_push_order($orderId, 'update');   // the sheet row follows the change
            fs_push_order_update($orderId, 'changed', ['title' => 'Order updated', 'body' => 'Order ' . $orderId . ' was changed. New total Rs ' . fs_money($total) . '.',
                                                      'url' => 'my-account.php#acc-orders', 'tag' => 'order-' . $orderId, 'kind' => 'order']);
        });

        $message = 'Order changed. New total Rs ' . fs_money($total) . '.';
        if (!empty($order['upi_claimed_at']) && abs($total - (float)$order['total']) > 0.001) {
            $message .= ' The customer said they already paid Rs ' . fs_money($order['total']) . ' by UPI, so settle the difference.';
        }
        jsonOut(['success' => true, 'message' => $message, 'total' => $total]);
    } catch (Throwable $e) {
        error_log('[FreshSupply] order change failed: ' . $e->getMessage());
        jsonOut(['success' => false, 'message' => 'Could not change the order. Please try again.']);
    }
}

if ($method === 'POST' && $action === 'update') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    $orderId      = trim($data['order_id']      ?? '');
    $items        = $data['items_array']         ?? [];
    $itemsText    = $data['items']               ?? '';
    $subtotal     = (float)($data['subtotal']    ?? 0);
    $transport    = (float)($data['transport']   ?? TRANSPORT_FEE);
    $total        = (float)($data['total']       ?? 0);
    $instructions = htmlspecialchars(strip_tags($data['instructions'] ?? ''), ENT_QUOTES);
    $deliveryDate = $data['delivery_date']        ?? '';
    $status       = $data['status']              ?? null;

    if (!$orderId) {
        jsonOut(['success' => false, 'message' => 'Missing order ID.']);
    }

    try {
        $stmt = db()->prepare('SELECT * FROM orders WHERE order_id = ? LIMIT 1');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            jsonOut(['success' => false, 'message' => 'Order not found.']);
        }

        $oldStatus = (string)$order['status'];
        $newStatus = ($status && in_array($status, ['pending','confirmed','cancelled'])) ? $status : $oldStatus;
        $dead = fn($s) => in_array($s, ['cancelled', 'failed'], true);
        $oldLines = fs_stock_lines(json_decode((string)$order['items'], true) ?: []);
        $newLines = fs_stock_lines(is_array($items) ? $items : []);
        $over = fs_kg_over($oldLines, $newLines);
        if ($over !== '') jsonOut(['success' => false, 'message' => 'One order can take at most ' . FS_KG_MAX_QTY . ' kg of ' . $over . '.']);

        // Build update
        $sets   = ['items = ?', 'items_text = ?', 'subtotal = ?', 'transport = ?',
                   'total = ?', 'instructions = ?', 'delivery_date = ?', 'edited = 1'];
        $vals   = [json_encode($items), $itemsText, $subtotal, $transport,
                   $total, $instructions, $deliveryDate];

        // "delivered" goes through the status action only: it needs how the customer paid.
        if ($status && in_array($status, ['pending','confirmed','cancelled'])) {
            $sets[] = 'status = ?';
            $vals[] = $status;
        }

        $vals[] = $orderId;
        $stmt   = db()->prepare('UPDATE orders SET ' . implode(', ', $sets) . ' WHERE order_id = ?');
        $stmt->execute($vals);

        // keep the stock counts right: a cancelled order gives its quantities back, an edit moves only the difference
        if (!$dead($oldStatus) && $dead($newStatus)) fs_stock_give($oldLines);
        elseif ($dead($oldStatus) && !$dead($newStatus)) fs_stock_take($newLines);
        elseif (!$dead($oldStatus)) {
            $by = function (array $ls) { $m = []; foreach ($ls as $l) { $m[$l['veg_id']] = ($m[$l['veg_id']] ?? ['qty' => 0] ) ; $m[$l['veg_id']] = ['veg_id' => $l['veg_id'], 'name' => $l['name'], 'unit' => $l['unit'], 'qty' => ($m[$l['veg_id']]['qty'] ?? 0) + $l['qty']]; } return $m; };
            $o = $by($oldLines); $n = $by($newLines); $more = []; $less = [];
            foreach ($n + $o as $id => $_) {
                $d = round(($n[$id]['qty'] ?? 0) - ($o[$id]['qty'] ?? 0), 3);
                $row = $n[$id] ?? $o[$id];
                if ($d > 0) $more[] = ['veg_id' => $id, 'name' => $row['name'], 'unit' => $row['unit'], 'qty' => $d];
                if ($d < 0) $less[] = ['veg_id' => $id, 'name' => $row['name'], 'unit' => $row['unit'], 'qty' => -$d];
            }
            if ($more) fs_stock_take($more);
            if ($less) fs_stock_give($less);
        }
        fs_audit('order.edit', $orderId, 'Order edited' . ($newStatus !== $oldStatus ? ': ' . $oldStatus . ' to ' . $newStatus : '') . '. Total now ' . fs_money($total) . '.');

        $actor = (int)($_SESSION['admin_id'] ?? 0);
        fs_after_response(function () use ($orderId, $oldStatus, $newStatus, $actor) {
            require_once BASEPATH . '/includes/staff_push.php';
            if ($newStatus !== $oldStatus) fs_staff_on_status($orderId, (string)$oldStatus, (string)$newStatus, $actor);
            else fs_push_staff_order($orderId, 'stop_changed', $actor);
            fs_push_order($orderId, 'update');   // the sheet row follows the edit
            if ($newStatus !== $oldStatus) fs_push_order_update($orderId, $newStatus);
        });

        jsonOut(['success' => true]);
    } catch (Exception $e) {
        jsonOut(['success' => false, 'message' => $e->getMessage()]);
    }
}

// ── UPDATE STATUS ONLY ────────────────────────────────────────
if ($method === 'POST' && $action === 'status') {
    // Sent as JSON, or as a form with a photo when a delivery is being confirmed.
    $data    = isset($_POST['order_id']) ? $_POST : (json_decode(file_get_contents('php://input'), true) ?: []);
    $orderId = trim((string)($data['order_id'] ?? ''));
    $status  = trim((string)($data['status']   ?? ''));
    $failureReason = trim((string)($data['failure_reason'] ?? ''));

    $validStatuses = ['pending','confirmed','out_for_delivery','delivered','cancelled','failed'];   // Confirmed and Processing are one stage
    if (!$orderId || !in_array($status, $validStatuses)) {
        echo json_encode(['success' => false, 'message' => 'Invalid data.']);
        exit;
    }

    // Require failure_reason for 'failed' status
    if ($status === 'failed' && !$failureReason) {
        echo json_encode(['success' => false, 'message' => 'Failure reason is required when marking an order as failed.']);
        exit;
    }

    if ($deliverOnly && !in_array($status, ['out_for_delivery', 'delivered'], true)) {
        jsonOut(['success' => false, 'message' => 'Not allowed for this account.'], 403);
    }
    $before = db()->prepare('SELECT status, items FROM orders WHERE order_id = ?');
    $before->execute([$orderId]);
    $prev = $before->fetch();
    if (!$prev) jsonOut(['success' => false, 'message' => 'Order not found.']);
    // A delivery account works only on orders that have been confirmed.
    if ($deliverOnly && $prev['status'] === 'pending') {
        jsonOut(['success' => false, 'message' => 'This order is not confirmed yet.']);
    }
    if ($deliverOnly && $status === 'out_for_delivery' && !in_array($prev['status'], ['confirmed', 'processing'], true)) {
        jsonOut(['success' => false, 'message' => 'This order cannot be started now.']);
    }

    if ($status === 'delivered') {
        try {
            [$done, $note] = fs_confirm_delivery($orderId, trim((string)($data['pay_mode'] ?? '')), (string)($data['pay_ref'] ?? ''),
                $_FILES['proof'] ?? null, (string)($_SESSION['admin_username'] ?? 'admin'));
        } catch (Throwable $e) {
            error_log('[FreshSupply] delivery confirm failed: ' . $e->getMessage());
            jsonOut(['success' => false, 'message' => 'Could not save the delivery. Please try again.']);
        }
        if ($done) {
            fs_audit('order.delivered', $orderId, 'Delivered. Paid by ' . strtolower((string)($data['pay_mode'] ?? '')) . (trim((string)($data['pay_ref'] ?? '')) !== '' ? ', ref ' . trim((string)$data['pay_ref']) : '') . '.');
            fs_after_response(function () use ($orderId) { fs_push_order($orderId, 'status'); fs_push_order_update($orderId, 'delivered'); });
        }
        jsonOut(['success' => $done, 'message' => $note]);
    }

    try {
        $stmt = db()->prepare("UPDATE orders SET status = ?, failure_reason = ? WHERE order_id = ?");
        $stmt->execute([$status, $failureReason ?: null, $orderId]);
        fs_stock_on_status($prev, (string)$prev['status'], $status);
        fs_audit('order.status', $orderId, ucfirst(str_replace('_', ' ', (string)$prev['status'])) . ' to ' . str_replace('_', ' ', $status) . ($failureReason ? '. Reason: ' . $failureReason : ''));
        $actor = (int)($_SESSION['admin_id'] ?? 0);
        $was = (string)$prev['status'];
        fs_after_response(function () use ($orderId, $status, $was, $actor) {
            require_once BASEPATH . '/includes/staff_push.php';
            fs_staff_on_status($orderId, $was, $status, $actor);
            fs_push_order($orderId, 'status');   // the Status column follows
            fs_push_order_update($orderId, $status);
        });
        jsonOut(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── REFUND (a delivered order; gives a numbered credit note) ──
if ($method === 'POST' && $action === 'refund') {
    $data = json_decode(file_get_contents('php://input'), true) ?: [];
    $orderId = trim((string)($data['order_id'] ?? ''));
    [$ok, $res] = fs_refund_create($orderId, $data['amount'] ?? 0, (string)($data['reason'] ?? ''), (string)($data['method'] ?? ''), (string)($data['ref'] ?? ''), (string)($_SESSION['admin_username'] ?? 'admin'));
    if (!$ok) jsonOut(['success' => false, 'message' => $res]);
    fs_audit('refund.create', $orderId, $res['credit_no'] . ': ' . fs_money($res['amount']) . ' by ' . $res['method'] . '. ' . $res['reason']);
    $refundAmount = (float)$res['amount'];
    fs_after_response(function () use ($orderId, $refundAmount) { require_once BASEPATH . '/includes/push.php'; fs_push_order_update($orderId, 'refund', fs_push_refund_message($orderId, $refundAmount)); });
    jsonOut(['success' => true, 'credit_no' => $res['credit_no'], 'amount' => (float)$res['amount'], 'left' => round((float)db()->query("SELECT total FROM orders WHERE order_id = " . db()->quote($orderId))->fetchColumn() - fs_refund_total($orderId), 2)]);
}

echo json_encode(['success' => false, 'message' => 'Invalid request.']);
