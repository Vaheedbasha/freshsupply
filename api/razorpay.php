<?php
/**
 * FreshSupply - api/razorpay.php
 *   GET  ?action=status        - is online payment enabled (public key only)
 *   POST ?action=create_order  - create a Razorpay order for a CART; the amount is
 *                                calculated on the server, never taken from the browser
 *   POST ?action=verify        - verify a payment signature (the final check, including
 *                                the paid amount, happens again in place-order.php)
 *
 * Razorpay API Docs: https://razorpay.com/docs/api/orders/
 */
header('Content-Type: application/json');
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/pricing.php';
require_once BASEPATH . '/includes/razorpay_lib.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── Is online payment on? ──────────────────────────────────────
if ($method === 'GET' && $action === 'status') {
    $creds = getRazorpayCredentials();
    echo json_encode([
        'success' => true,
        'enabled' => $creds['enabled'] && !empty($creds['key_id']) && !empty($creds['key_secret']),
        'key_id'  => $creds['enabled'] ? $creds['key_id'] : '',
    ]);
    exit;
}

// ── Create a Razorpay order for the cart ───────────────────────
if ($method === 'POST' && $action === 'create_order') {
    if (!fs_rate_limit('rzp_create', fs_client_ip(), 30, 3600)) {
        fs_too_many(3600);
    }
    $data  = json_decode(file_get_contents('php://input'), true);
    $items = is_array($data) ? ($data['items'] ?? []) : [];

    $priced = fs_price_cart(is_array($items) ? $items : []);
    if (!$priced['ok']) {
        echo json_encode(['success' => false, 'message' => $priced['error']]);
        exit;
    }
    if ($priced['subtotal'] < getMinOrderValue()) {
        echo json_encode(['success' => false, 'message' => 'Minimum order value is ₹' . getMinOrderValue() . '.']);
        exit;
    }
    $amount = (int)round($priced['total'] * 100); // paise

    $creds = getRazorpayCredentials();
    if (!$creds['enabled'] || !$creds['key_id'] || !$creds['key_secret']) {
        echo json_encode(['success' => false, 'message' => 'Online payment is not available right now.']);
        exit;
    }

    $result = razorpayApiCall('orders', [
        'amount'          => $amount,
        'currency'        => 'INR',
        'receipt'         => 'fs_' . bin2hex(random_bytes(6)),
        'payment_capture' => 1,
    ]);
    if (!$result || isset($result['error'])) {
        echo json_encode(['success' => false, 'message' => 'Could not start the payment. Please try again.']);
        exit;
    }

    echo json_encode([
        'success'           => true,
        'razorpay_order_id' => $result['id'],
        'amount'            => $result['amount'],
        'currency'          => $result['currency'],
        'key_id'            => $creds['key_id'],
    ]);
    exit;
}

// ── Verify the payment signature ───────────────────────────────
if ($method === 'POST' && $action === 'verify') {
    $data = json_decode(file_get_contents('php://input'), true);
    $orderId   = (string)($data['razorpay_order_id']   ?? '');
    $paymentId = (string)($data['razorpay_payment_id'] ?? '');
    $signature = (string)($data['razorpay_signature']  ?? '');

    if (!$orderId || !$paymentId || !$signature) {
        echo json_encode(['success' => false, 'message' => 'Missing payment verification data.']);
        exit;
    }
    $creds = getRazorpayCredentials();
    if (!$creds['key_secret']) {
        echo json_encode(['success' => false, 'message' => 'Online payment is not available right now.']);
        exit;
    }
    $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $creds['key_secret']);
    if (!hash_equals($expected, $signature)) {
        echo json_encode(['success' => false, 'message' => 'Payment verification failed.']);
        exit;
    }
    echo json_encode(['success' => true, 'message' => 'Payment verified successfully.',
        'razorpay_payment_id' => $paymentId, 'razorpay_order_id' => $orderId]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action.']);
