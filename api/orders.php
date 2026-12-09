<?php
/**
 * FreshSupply — api/orders.php
 * Handles: save new order, fetch order history, update existing order.
 */
header('Content-Type: application/json');
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── FETCH ORDER HISTORY ───────────────────────────────────────
if ($method === 'GET' && $action === 'history') {
    $ownerKey = orderOwnerKey();
    if (!$ownerKey) {
        echo json_encode(['success' => false, 'message' => 'Login required.']);
        exit;
    }

    try {
        $stmt = db()->prepare(
            'SELECT order_id, delivery_date, items_text, items, subtotal, transport, total,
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

        // Notify Google Sheets
        pushToSheets([
            'timestamp'     => date('Y-m-d H:i:s'),
            'order_id'      => $orderId,
            'hotel_id'      => $owner['hotel_id'],
            'hotel_name'    => $owner['hotel_name'],
            'contact'       => $owner['contact'],
            'delivery_date' => $order['delivery_date'],
            'items'         => $order['items_text'],
            'subtotal'      => $order['subtotal'],
            'transport'     => $order['transport'],
            'total'         => $order['total'],
            'instructions'  => $order['instructions'],
            'action'        => 'cancel',
        ]);

        echo json_encode(['success' => true, 'order_id' => $orderId]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Could not cancel order.']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request.']);

// ── Google Sheets push via cURL ───────────────────────────────
function pushToSheets(array $payload): void {
    if (strpos(GOOGLE_SCRIPT_URL, 'YOUR_SCRIPT_ID') !== false) return; // not configured
    if (!function_exists('curl_init')) return; // cURL not available

    $ch = curl_init(GOOGLE_SCRIPT_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,   // Google Scripts redirect
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    curl_exec($ch);
    curl_close($ch);
}