<?php
/**
 * FreshSupply — api/orders.php
 * Handles: save new order, fetch order history, update existing order.
 */
header('Content-Type: application/json');
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/order_events.php';
require_once BASEPATH . '/includes/areas.php';
require_once BASEPATH . '/includes/ratings.php';
require_once BASEPATH . '/includes/delivery.php';
require_once BASEPATH . '/includes/upi.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── FETCH ORDER HISTORY ───────────────────────────────────────
if ($method === 'GET' && $action === 'history') {
    $ownerKey = orderOwnerKey();
    if (!$ownerKey) {
        echo json_encode(['success' => false, 'message' => 'Login required.']);
        exit;
    }

    fs_ensure_delivery_columns(); fs_ensure_order_upi_columns();
    try {
        require_once BASEPATH . '/includes/refunds.php';
        fs_ensure_order_area_columns();
        fs_ensure_order_rating_columns();
        $stmt = db()->prepare(
            'SELECT order_id, delivery_date, delivery_slot, eta_at, pay_mode, upi_claimed_at, rating, rating_note, items_text, items, subtotal, transport, total,
                    instructions, status, edited, created_at, updated_at
             FROM orders
             WHERE hotel_id = ?
             ORDER BY created_at DESC
             LIMIT 50'
        );
        $stmt->execute([$ownerKey]);
        $orders = $stmt->fetchAll();

        // Add editable/cancellable flags, format dates as ISO 8601 for JS
        $ist = new DateTimeZone('Asia/Kolkata');
        $utc = new DateTimeZone('UTC');
        foreach ($orders as &$order) {
            $order['refunds'] = [];
            if ($order['status'] === 'delivered') {
                foreach (fs_order_refunds((string)$order['order_id']) as $rf) {
                    $order['refunds'][] = ['credit_no' => $rf['credit_no'], 'amount' => (float)$rf['amount'], 'method' => $rf['method']];
                }
            }
            $order['delivery_slot'] = fs_slot_label($order['delivery_slot'] ?? '');
            $open = in_array($order['status'], ['pending', 'confirmed', 'processing', 'out_for_delivery'], true);
            $order['eta'] = $open ? fs_eta_label($order['eta_at'] ?? null) : '';
            $order['upi'] = fs_upi_for_order($order);
            unset($order['eta_at'], $order['pay_mode'], $order['upi_claimed_at']);
            $order['editable']    = isOrderEditable($order['created_at']);
            $order['cancellable'] = isOrderCancellable($order['created_at']);
            $order['items']       = json_decode($order['items'], true);
            // MySQL stores UTC — convert to IST for correct display in JS
            $order['created_at'] = (new DateTime($order['created_at'], $utc))
                                       ->setTimezone($ist)->format('c');
            $order['updated_at'] = (new DateTime($order['updated_at'], $utc))
                                       ->setTimezone($ist)->format('c');
        }
        unset($order);

        echo json_encode(['success' => true, 'orders' => $orders]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Could not fetch orders.']);
    }
    exit;
}

// ── LEGACY SAVE / UPDATE (disabled) ─────────────────────────────────────────────
// save and update trusted prices/totals from the browser and are not used by the site any more.
if ($method === 'POST' && in_array($action, ['save', 'update'], true)) {
    http_response_code(410);
    echo json_encode(['success' => false, 'message' => 'This action is no longer available.']);
    exit;
}
// ── CANCEL ORDER ─────────────────────────────────────────────
if ($method === 'POST' && $action === 'cancel') {
    $owner = orderOwnerProfile();
    if (!$owner) {
        echo json_encode(['success' => false, 'message' => 'Login required.']);
        exit;
    }
    $ownerKey = $owner['hotel_id'];

    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    $orderId = trim($data['order_id'] ?? '');

    if (!$orderId) {
        echo json_encode(['success' => false, 'message' => 'Missing order ID.']);
        exit;
    }

    try {
        // Fetch order — must belong to this hotel
        $stmt = db()->prepare(
            'SELECT * FROM orders WHERE order_id = ? AND hotel_id = ? LIMIT 1'
        );
        $stmt->execute([$orderId, $ownerKey]);
        $order = $stmt->fetch();

        if (!$order) {
            echo json_encode(['success' => false, 'message' => 'Order not found.']);
            exit;
        }

        if ($order['status'] === 'cancelled') {
            echo json_encode(['success' => false, 'message' => 'Order is already cancelled.']);
            exit;
        }

        // Only allow cancellation if status is pending (before confirmed or processing)
        if ($order['status'] !== 'pending') {
            echo json_encode([
                'success'          => false,
                'message'          => 'Order cannot be cancelled at this stage (status: ' . $order['status'] . '). Please contact us.',
                'contact_required' => true,
            ]);
            exit;
        }

        if (!isOrderCancellable($order['created_at'])) {
            echo json_encode([
                'success'          => false,
                'message'          => 'Cancellation window has closed (30 mins since placing). Please contact us.',
                'contact_required' => true,
            ]);
            exit;
        }

        // Mark as cancelled
        $stmt = db()->prepare(
            "UPDATE orders SET status = 'cancelled', cancelled_at = NOW()
             WHERE order_id = ? AND hotel_id = ?"
        );
        $stmt->execute([$orderId, $ownerKey]);

        require_once BASEPATH . '/includes/stock.php';
        require_once BASEPATH . '/includes/audit.php';
        fs_stock_on_status($order, 'pending', 'cancelled');
        fs_audit('order.cancel', $orderId, 'Cancelled by the customer.', 'customer');

        // The sheet row and the owners hear about it after the customer has their answer
        fs_after_response(function () use ($orderId) {
            require_once BASEPATH . '/includes/staff_push.php';
            fs_push_staff_order($orderId, 'customer_cancelled');
            fs_push_order($orderId, 'cancel');
            fs_notify_owners($orderId, 'cancelled');
            require_once BASEPATH . '/includes/push.php';
            fs_push_order_update($orderId, 'cancelled');
        });

        echo json_encode(['success' => true, 'order_id' => $orderId]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Could not cancel order.']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request.']);
