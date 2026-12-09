<?php
/**
 * FreshSupply - razorpay_lib.php
 * Razorpay helpers shared by api/razorpay.php and api/place-order.php.
 */
require_once __DIR__ . '/store.php';

function getRazorpayCredentials(): array {
    return [
        'key_id'     => getStoreSetting('razorpay_key_id', ''),
        'key_secret' => getStoreSetting('razorpay_key_secret', ''),
        'enabled'    => (bool)(int)getStoreSetting('razorpay_enabled', '0'),
    ];
}

/** Call the Razorpay REST API. GET when $data is empty, POST otherwise. null = not configured / network error. */
function razorpayApiCall(string $endpoint, array $data = []): ?array {
    $creds = getRazorpayCredentials();
    if (!$creds['key_id'] || !$creds['key_secret']) {
        return null;
    }
    $ch = curl_init('https://api.razorpay.com/v1/' . ltrim($endpoint, '/'));
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode($creds['key_id'] . ':' . $creds['key_secret']),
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
    return is_array($result) ? $result : null;
}

/**
 * Is this payment real, paid, for this Razorpay order, and for the amount WE computed?
 * Fails closed: any doubt (bad signature, API unreachable, wrong amount) returns false.
 */
function fs_razorpay_verify_payment(string $orderId, string $paymentId, string $signature, int $expectedPaise): bool {
    $creds = getRazorpayCredentials();
    if (!$creds['enabled'] || !$creds['key_secret'] || $orderId === '' || $paymentId === '' || $signature === '') {
        return false;
    }
    $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $creds['key_secret']);
    if (!hash_equals($expected, $signature)) {
        return false;
    }
    $payment = razorpayApiCall('payments/' . rawurlencode($paymentId));
    if (!$payment || isset($payment['error'])) {
        return false;
    }
    return ($payment['order_id'] ?? '') === $orderId
        && in_array($payment['status'] ?? '', ['captured', 'authorized'], true)
        && (int)($payment['amount'] ?? -1) === $expectedPaise
        && ($payment['currency'] ?? '') === 'INR';
}
