<?php
/**
 * FreshSupply — api/razorpay.php
 * Handles Razorpay payment processing:
 *   POST ?action=create_order  — Create a Razorpay order
 *   POST ?action=verify        — Verify payment signature
 *
 * Razorpay API Docs: https://razorpay.com/docs/api/orders/
 */
header('Content-Type: application/json');
require_once dirname(__DIR__) . '/includes/config.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/store.php';

if (session_status() === PHP_SESSION_NONE) session_start();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── Get Razorpay credentials from settings ─────────────────────
function getRazorpayCredentials(): array {
    $keyId     = getStoreSetting('razorpay_key_id', '');
    $keySecret = getStoreSetting('razorpay_key_secret', '');
    $enabled   = (bool)(int)getStoreSetting('razorpay_enabled', '0');
    return [
        'key_id'     => $keyId,
        'key_secret' => $keySecret,
        'enabled'    => $enabled,
    ];
}

/**
 * Make a cURL request to Razorpay API.
 */
function razorpayApiCall(string $endpoint, array $data = []): ?array {
    $creds = getRazorpayCredentials();
    if (!$creds['key_id'] || !$creds['key_secret']) {
        return null;
    }

    $url = 'https://api.razorpay.com/v1/' . ltrim($endpoint, '/');
    $auth = base64_encode($creds['key_id'] . ':' . $creds['key_secret']);

    $ch = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Basic ' . $auth,
        ],
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ];

    if (!empty($data)) {
        $options[CURLOPT_POST]       = true;
        $options[CURLOPT_POSTFIELDS] = json_encode($data);
    }

    curl_setopt_array($ch, $options);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error    = curl_error($ch);
    curl_close($ch);

    if ($response === false || $error) {
        return null;
    }

    $result = json_decode($response, true);
    if ($httpCode >= 400) {
        return ['error' => $result['error']['description'] ?? 'Razorpay API error'];
    }

    return $result;
}

// ══════════════════════════════════════════════════════════════
// GET CREDENTIALS STATUS (used by frontend to check config)
// ══════════════════════════════════════════════════════════════
if ($method === 'GET' && $action === 'status') {
    $creds = getRazorpayCredentials();
    echo json_encode([
        'success' => true,
        'enabled' => $creds['enabled'] && !empty($creds['key_id']) && !empty($creds['key_secret']),
        'key_id'  => $creds['enabled'] ? $creds['key_id'] : '',
    ]);
    exit;
}

// ══════════════════════════════════════════════════════════════
// CREATE ORDER
// ══════════════════════════════════════════════════════════════
if ($method === 'POST' && $action === 'create_order') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    $amount   = (int)($data['amount'] ?? 0); // amount in paise (₹1 = 100 paise)
    $currency = 'INR';
    $receipt  = $data['receipt'] ?? ('order_' . time());

    if ($amount < 100) { // Minimum ₹1
        echo json_encode(['success' => false, 'message' => 'Invalid amount.']);
        exit;
    }

    $creds = getRazorpayCredentials();
    if (!$creds['enabled'] || !$creds['key_id'] || !$creds['key_secret']) {
        echo json_encode(['success' => false, 'message' => 'Razorpay is not configured.']);
        exit;
    }

    $result = razorpayApiCall('orders', [
        'amount'          => $amount,
        'currency'        => $currency,
        'receipt'         => $receipt,
        'payment_capture' => 1, // auto-capture
    ]);

    if (!$result || isset($result['error'])) {
        $errMsg = $result['error'] ?? 'Could not create payment order. Please try again.';
        echo json_encode(['success' => false, 'message' => $errMsg]);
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

// ══════════════════════════════════════════════════════════════
// VERIFY PAYMENT SIGNATURE
// ══════════════════════════════════════════════════════════════
if ($method === 'POST' && $action === 'verify') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    $orderId   = $data['razorpay_order_id']   ?? '';
    $paymentId = $data['razorpay_payment_id']  ?? '';
    $signature = $data['razorpay_signature']   ?? '';

    if (!$orderId || !$paymentId || !$signature) {
        echo json_encode(['success' => false, 'message' => 'Missing payment verification data.']);
        exit;
    }

    $creds = getRazorpayCredentials();
    if (!$creds['key_secret']) {
        echo json_encode(['success' => false, 'message' => 'Razorpay not configured.']);
        exit;
    }

    // Generate expected signature
    $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $creds['key_secret']);

    if (!hash_equals($expected, $signature)) {
        echo json_encode(['success' => false, 'message' => 'Payment verification failed.']);
        exit;
    }

    echo json_encode([
        'success'            => true,
        'message'            => 'Payment verified successfully.',
        'razorpay_payment_id' => $paymentId,
        'razorpay_order_id'   => $orderId,
    ]);
    exit;
}

// ── Invalid action ─────────────────────────────────────────────
echo json_encode(['success' => false, 'message' => 'Invalid action.']);
