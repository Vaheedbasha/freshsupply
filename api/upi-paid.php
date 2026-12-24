<?php
/**
 * FreshSupply - api/upi-paid.php
 *
 * The customer says they have paid an order by UPI. POST {order_id, phone, ref}
 * A signed-in customer may report their own order; a guest must give the phone number it was placed with.
 * This never marks the order paid: it only tells staff to look in their UPI app.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/delivery.php';
require_once BASEPATH . '/includes/upi.php';
require_once BASEPATH . '/includes/order_events.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

function fs_upi_out(bool $ok, string $message, int $status = 200): void {
    http_response_code($status);
    echo json_encode(['success' => $ok, 'message' => $message]);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fs_upi_out(false, 'Method not allowed.', 405);
if (!fs_rate_limit('upi_paid', fs_client_ip(), 15, 900)) fs_too_many(900);

$data    = json_decode((string)file_get_contents('php://input'), true) ?: [];
$orderId = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($data['order_id'] ?? ''));
$phone   = trim((string)($data['phone'] ?? ''));
$ref     = trim((string)($data['ref'] ?? ''));
if ($ref !== '' && !preg_match('/^[A-Za-z0-9]{8,35}$/D', $ref)) fs_upi_out(false, 'The transaction ID looks wrong. Check it, or leave it empty.');

try {
    if (!fs_ensure_delivery_columns() || !fs_ensure_order_upi_columns()) throw new RuntimeException('columns');
    $order = null;
    $key = orderOwnerKey();
    if ($key !== null) {
        $q = db()->prepare('SELECT * FROM orders WHERE order_id = ? AND hotel_id = ? LIMIT 1');
        $q->execute([$orderId, $key]);
        $order = $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$order && $phone !== '') {
        $q = db()->prepare('SELECT * FROM orders WHERE order_id = ? AND contact = ? LIMIT 1');
        $q->execute([$orderId, $phone]);
        $order = $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$order) fs_upi_out(false, 'Order not found.', 404);
    if (!fs_upi_for_order($order)) fs_upi_out(false, 'This order has nothing left to pay online.');
    db()->prepare('UPDATE orders SET upi_claimed_at = NOW(), upi_claim_ref = COALESCE(?, upi_claim_ref) WHERE order_id = ?')
        ->execute([$ref !== '' ? $ref : null, $orderId]);
    // tell staff the first time, and again only when a new transaction ID arrives
    if (empty($order['upi_claimed_at']) || ($ref !== '' && $ref !== (string)($order['upi_claim_ref'] ?? ''))) {
        fs_after_response(function () use ($orderId) { require_once BASEPATH . '/includes/staff_push.php'; fs_push_staff_upi($orderId); });
    }
    fs_upi_out(true, 'You told us you paid. We will check it before delivery.');
} catch (Throwable $e) {
    error_log('[FreshSupply] UPI claim failed: ' . $e->getMessage());
    fs_upi_out(false, 'Could not save that. Please try again.', 500);
}
