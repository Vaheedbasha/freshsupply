<?php
/**
 * FreshSupply - Place Order API
 * POST JSON with cart items (id + qty), customer details, delivery info.
 *
 * Money rules: prices, units, availability, delivery fee and the order total are
 * ALWAYS taken from the database (includes/pricing.php). Any price, subtotal,
 * delivery_fee or total in the request is ignored.
 * Online payments are accepted only after the payment is verified with Razorpay
 * for the exact amount the server calculated.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/pricing.php';
require_once BASEPATH . '/includes/razorpay_lib.php';
require_once BASEPATH . '/includes/geo.php';

header('Content-Type: application/json');

function fs_fail(string $message, int $status = 200): void {
    if ($status !== 200) http_response_code($status);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fs_fail('POST required.', 405);
}

// Orders are cheap to spam: allow a generous but bounded number per IP.
if (!fs_rate_limit('place_order', fs_client_ip(), 20, 3600)) {
    fs_too_many(3600);
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    fs_fail('Invalid JSON payload.');
}

// 1. Store open
if (!isStoreOpen()) {
    fs_fail('Store is currently closed.');
}

// 2. Price the cart from the database
$items = $data['items'] ?? [];
if (!is_array($items) || count($items) === 0) {
    fs_fail('Cart is empty.');
}
$priced = fs_price_cart($items);
if (!$priced['ok']) {
    fs_fail($priced['error']);
}
$subtotal  = $priced['subtotal'];
$transport = $priced['fee'];
$total     = $priced['total'];

// 3. Minimum order (on the server-calculated subtotal)
$minOrder = getMinOrderValue();
if ($subtotal < $minOrder) {
    fs_fail("Minimum order value is ₹{$minOrder}.");
}

// 4. Delivery date
$deliveryDate = trim((string)($data['delivery_date'] ?? ''));
if (!$deliveryDate) {
    fs_fail('Delivery date is required.');
}
$today = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
$deliveryDT = DateTime::createFromFormat('Y-m-d', $deliveryDate, new DateTimeZone('Asia/Kolkata'));
if (!$deliveryDT || $deliveryDT->format('Y-m-d') < $today->format('Y-m-d')) {
    fs_fail('Delivery date cannot be in the past.');
}

// 5. Customer details
$customerName    = mb_substr(trim((string)($data['customer_name'] ?? '')), 0, 100);
$customerPhone   = mb_substr(trim((string)($data['customer_phone'] ?? '')), 0, 20);
$customerAddress = mb_substr(trim((string)($data['delivery_address'] ?? '')), 0, 500);
if (!$customerName || !$customerPhone || !$customerAddress) {
    fs_fail('Name, phone, and address are required.');
}
if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $customerPhone)) {
    fs_fail('Please enter a valid phone number.');
}

// 6. Delivery type
$deliveryType = $data['delivery_type'] ?? 'next_day';
if (!in_array($deliveryType, ['same_day', 'next_day'], true)) {
    $deliveryType = 'next_day';
}
if ($deliveryType === 'same_day') {
    $cutoff = getStoreSetting('same_day_cutoff_time', '11:00');
    if ($today->format('H:i') > $cutoff) {
        $deliveryType = 'next_day';
    }
}

// 7. Order id (also used as the Razorpay receipt)
$orderId = 'ORD-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

// 8. Items as stored/displayed - built ONLY from the priced (database) lines
$itemsJson = json_encode(array_map(function ($l) {
    return ['id' => $l['veg_id'], 'name' => $l['name'], 'qty' => $l['qty'], 'unit' => $l['unit'], 'price' => $l['price']];
}, $priced['lines']));
$itemsText = implode(', ', array_map(function ($l) {
    $qty = $l['qty'];
    if (strcasecmp($l['unit'], 'Kg') === 0) {
        if ($qty == 0.25)      $qtyDisplay = '250g';
        elseif ($qty == 0.5)   $qtyDisplay = '500g';
        elseif ($qty == 0.75)  $qtyDisplay = '750g';
        else                   $qtyDisplay = rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.') . 'kg';
    } else {
        $qtyDisplay = rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.') . ' ' . $l['unit'];
    }
    return $l['name'] . ' - ' . $qtyDisplay;
}, $priced['lines']));

$instructions = mb_substr(trim((string)($data['instructions'] ?? '')), 0, 1000);

// Optional "current location" pin (coordinates only; the typed address stays the main thing)
$geo = fs_clean_geo($data['geo_lat'] ?? null, $data['geo_lng'] ?? null, $data['geo_accuracy'] ?? null);
if ($geo && !fs_ensure_order_geo_columns()) $geo = null;

// 9. Payment: cash on delivery, or a Razorpay payment we have verified ourselves
$paymentMethod   = ($data['payment_method'] ?? 'cod') === 'razorpay' ? 'razorpay' : 'cod';
$paymentId       = trim((string)($data['payment_id'] ?? ''));
$razorpayOrderId = trim((string)($data['razorpay_order_id'] ?? ''));
$signature       = trim((string)($data['razorpay_signature'] ?? ''));

if ($paymentMethod === 'razorpay') {
    $paise = (int)round($total * 100);
    if (!fs_razorpay_verify_payment($razorpayOrderId, $paymentId, $signature, $paise)) {
        error_log('[FreshSupply] Razorpay payment could not be verified for ' . $paymentId . ' (expected ' . $paise . ' paise)');
        fs_fail('We could not verify your payment. If money was deducted, please contact support with your payment id.');
    }
    // One payment may only ever pay for one order.
    $dup = db()->prepare('SELECT 1 FROM orders WHERE instructions LIKE ? LIMIT 1');
    $dup->execute(['%[Payment: Razorpay | Ref: ' . $paymentId . ' %']);
    if ($dup->fetchColumn()) {
        fs_fail('This payment has already been used for an order.');
    }
    $orderStatus = 'confirmed';
    $paymentNote = '[Payment: Razorpay | Ref: ' . $paymentId . ' | Order: ' . $razorpayOrderId . ']';
    $instructions = $paymentNote . ($instructions ? "\n\n" . $instructions : '');
} else {
    $paymentId = '';
    $orderStatus = 'pending';
}

// 10. Who owns the order. Never trust a hotel_id from the browser.
if (isPublicLoggedIn()) {
    $user = currentPublicUser();
    $hotelId = publicOrderKey((int)$user['id']);
} else {
    $hotelId = 'GUEST-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
}

try {
    $geoCols = $geo ? ', geo_lat, geo_lng, geo_accuracy' : '';
    $geoVals = $geo ? ', ?, ?, ?' : '';
    $stmt = db()->prepare(
        "INSERT INTO orders (order_id, hotel_id, hotel_name, contact, delivery_date,
         delivery_address, items, items_text, subtotal, transport, total,
         instructions, status, created_at{$geoCols})
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(){$geoVals})"
    );
    $stmt->execute(array_merge([
        $orderId, $hotelId, $customerName, $customerPhone, $deliveryDate, $customerAddress,
        $itemsJson, $itemsText, $subtotal, $transport, $total, $instructions, $orderStatus,
    ], $geo ?: []));

    if (isPublicLoggedIn()) {   // the cart became an order: it is no longer an unfinished cart
        require_once BASEPATH . '/includes/saved_carts.php';
        fs_forget_saved_cart((int)currentPublicUser()['id']);
    }

    pushToSheets([
        'timestamp'      => date('Y-m-d H:i:s'),
        'order_id'       => $orderId,
        'hotel_id'       => $hotelId,
        'hotel_name'     => fs_sheet_safe($customerName),
        'contact'        => fs_sheet_safe($customerPhone),
        'delivery_date'  => $deliveryDate,
        'items'          => $itemsText,
        'subtotal'       => $subtotal,
        'transport'      => $transport,
        'total'          => $total,
        'instructions'   => fs_sheet_safe($instructions),
        'payment_method' => $paymentMethod,
        'payment_id'     => $paymentId,
        'action'         => 'new',
    ]);

    echo json_encode([
        'success'        => true,
        'order_id'       => $orderId,
        'total'          => $total,
        'subtotal'       => $subtotal,
        'delivery_fee'   => $transport,
        'payment_method' => $paymentMethod,
        'message'        => $orderStatus === 'confirmed' ? 'Order placed & payment received!' : 'Order placed successfully!',
    ]);
} catch (Throwable $e) {
    error_log('[FreshSupply] place-order failed: ' . $e->getMessage());
    fs_fail('We could not save your order. Please try again.', 500);
}

/** Stop spreadsheet formula injection: text that starts with = + - @ is made literal. */
function fs_sheet_safe(string $v): string {
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

// ── Google Sheets push via cURL ───────────────────────────────
function pushToSheets(array $payload): void {
    $url = defined('GOOGLE_SCRIPT_URL') ? (string)GOOGLE_SCRIPT_URL : '';
    if ($url === '' || strpos($url, 'YOUR_SCRIPT_ID') !== false || strpos($url, 'PASTE_YOUR') !== false) return;
    if (!function_exists('curl_init')) return;

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    curl_exec($ch);
    curl_close($ch);
}
