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
            'total_revenue' => (float)$revenue,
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

        fs_after_response(function () use ($orderId) { fs_push_order($orderId, 'update'); });   // the sheet row follows the edit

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

    if ($status === 'delivered') {
        try {
            [$done, $note] = fs_confirm_delivery($orderId, trim((string)($data['pay_mode'] ?? '')), (string)($data['pay_ref'] ?? ''),
                $_FILES['proof'] ?? null, (string)($_SESSION['admin_username'] ?? 'admin'));
        } catch (Throwable $e) {
            error_log('[FreshSupply] delivery confirm failed: ' . $e->getMessage());
            jsonOut(['success' => false, 'message' => 'Could not save the delivery. Please try again.']);
        }
        if ($done) fs_after_response(function () use ($orderId) { fs_push_order($orderId, 'status'); });
        jsonOut(['success' => $done, 'message' => $note]);
    }

    try {
        $stmt = db()->prepare("UPDATE orders SET status = ?, failure_reason = ? WHERE order_id = ?");
        $stmt->execute([$status, $failureReason ?: null, $orderId]);
        fs_after_response(function () use ($orderId) { fs_push_order($orderId, 'status'); });   // the Status column follows
        jsonOut(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request.']);
