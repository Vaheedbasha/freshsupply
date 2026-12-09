<?php
/**
 * FreshSupply — Place Order API
 * POST JSON with cart items, customer details, delivery info.
 * Validates: min order, store hours, zone, delivery date.
 * Writes order to the `orders` table.
 */
require_once __DIR__ . '/../includes/config.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Invalid JSON payload.']);
    exit;
}

// ── Validations ────────────────────────────────────────────────

// 1. Items
$items = $data['items'] ?? [];
if (!is_array($items) || count($items) === 0) {
    echo json_encode(['success' => false, 'message' => 'Cart is empty.']);
    exit;
}

// 2. Store open
$storeOpen = isStoreOpen();
if (!$storeOpen) {
    echo json_encode(['success' => false, 'message' => 'Store is currently closed.']);
    exit;
}

// 3. Min order
$subtotal = (float)($data['subtotal'] ?? 0);
$minOrder = getMinOrderValue();
if ($subtotal < $minOrder) {
    echo json_encode(['success' => false, 'message' => "Minimum order value is ₹{$minOrder}."]);
    exit;
}

// 4. Delivery date
$deliveryDate = trim($data['delivery_date'] ?? '');
if (!$deliveryDate) {
    echo json_encode(['success' => false, 'message' => 'Delivery date is required.']);
    exit;
}
$today = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
$deliveryDT = DateTime::createFromFormat('Y-m-d', $deliveryDate, new DateTimeZone('Asia/Kolkata'));
if (!$deliveryDT || $deliveryDT->format('Y-m-d') < $today->format('Y-m-d')) {
    echo json_encode(['success' => false, 'message' => 'Delivery date cannot be in the past.']);
    exit;
}

// 5. Customer details
$customerType = $data['customer_type'] ?? 'guest';
$customerName = trim($data['customer_name'] ?? '');
$customerPhone = trim($data['customer_phone'] ?? '');
$customerAddress = trim($data['delivery_address'] ?? '');
if (!$customerName || !$customerPhone || !$customerAddress) {
    echo json_encode(['success' => false, 'message' => 'Name, phone, and address are required.']);
    exit;
}

// 6. Delivery type
$deliveryType = $data['delivery_type'] ?? 'next_day';
if (!in_array($deliveryType, ['same_day', 'next_day'])) {
    $deliveryType = 'next_day';
}

// If same_day selected, check cutoff
if ($deliveryType === 'same_day') {
    $cutoff = getStoreSetting('same_day_cutoff_time', '11:00');
    $nowTime = $today->format('H:i');
    if ($nowTime > $cutoff) {
        $deliveryType = 'next_day'; // fallback to next day
    }
}

// 7. Build order data
$transport = (float)($data['delivery_fee'] ?? getTransportFee());
$total = $subtotal + $transport;

// Apply free delivery if above threshold
$freeThreshold = (int)getStoreSetting('free_delivery_threshold', '500');
if ($subtotal >= $freeThreshold) {
    $transport = 0;
    $total = $subtotal;
}

// Generate order ID (generate early so we can use as Razorpay receipt)
$orderId = 'ORD-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

// Items as JSON (for items column) and plain text (for items_text)
$itemsJson = json_encode(array_map(function($it) {
    return [
        'id'    => $it['id']    ?? '',
        'name'  => $it['name']  ?? '',
        'qty'   => (float)($it['qty'] ?? 0),
        'unit'  => $it['unit']  ?? 'Kg',
        'price' => (float)($it['price'] ?? 0),
    ];
}, $items));
$itemsText = implode(', ', array_map(function($it) {
    $qty = (float)($it['qty'] ?? 0);
    $unit = $it['unit'] ?? 'Kg';
    if ($unit === 'Kg') {
        // Format weight with embedded unit
        if ($qty == 0.25) $qtyDisplay = '250g';
        elseif ($qty == 0.5) $qtyDisplay = '500g';
        elseif ($qty == 0.75) $qtyDisplay = '750g';
        elseif ($qty == 1) $qtyDisplay = '1kg';
        elseif ($qty == 2) $qtyDisplay = '2kg';
        elseif ($qty > 0 && $qty < 1) $qtyDisplay = round($qty * 1000) . 'g';
        else $qtyDisplay = $qty . 'kg';
    } else {
        $qtyDisplay = $qty . ' ' . $unit;
    }
    return ($it['name'] ?? '') . ' - ' . $qtyDisplay;
}, $items));

$instructions = trim($data['instructions'] ?? '');
$paymentMethod = $data['payment_method'] ?? 'cod';
$paymentId = trim($data['payment_id'] ?? '');
$razorpayOrderId = trim($data['razorpay_order_id'] ?? '');

// Validate Razorpay payment references server-side
if ($paymentMethod === 'razorpay') {
    if (!$paymentId || !str_starts_with($paymentId, 'pay_') || !$razorpayOrderId || !str_starts_with($razorpayOrderId, 'order_')) {
        $paymentMethod = 'cod';
        $paymentId = '';
        $razorpayOrderId = '';
    }
}

// For Razorpay orders, mark as confirmed (pre-paid) instead of pending
$orderStatus = ($paymentMethod === 'razorpay' && $paymentId) ? 'confirmed' : 'pending';

// Append payment info to instructions for admin reference
if ($paymentMethod === 'razorpay' && $paymentId) {
    $paymentNote = '[Payment: Razorpay | Ref: ' . $paymentId;
    if ($razorpayOrderId) $paymentNote .= ' | Order: ' . $razorpayOrderId;
    $paymentNote .= ']';
    $instructions = $paymentNote . ($instructions ? "\n\n" . $instructions : '');
}

// Use correct hotel_id for logged-in public users so orders appear in their history
if (isPublicLoggedIn()) {
    $user = currentPublicUser();
    $hotelId = publicOrderKey((int)$user['id']);
} else {
    $hotelId = $data['hotel_id'] ?? 'GUEST-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
}

try {
    $stmt = db()->prepare(
        "INSERT INTO orders (order_id, hotel_id, hotel_name, contact, delivery_date,
         delivery_address, items, items_text, subtotal, transport, total,
         instructions, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())"
    );
    $stmt->execute([
        $orderId,
        $hotelId,
        $customerName,
        $customerPhone,
        $deliveryDate,
        $customerAddress,
        $itemsJson,
        $itemsText,
        $subtotal,
        $transport,
        $total,
        $instructions,
        $orderStatus,
    ]);

    // Push to Google Sheets
    pushToSheets([
        'timestamp'     => date('Y-m-d H:i:s'),
        'order_id'      => $orderId,
        'hotel_id'      => $hotelId,
        'hotel_name'    => $customerName,
        'contact'       => $customerPhone,
        'delivery_date' => $deliveryDate,
        'items'         => $itemsText,
        'subtotal'      => $subtotal,
        'transport'     => $transport,
        'total'         => $total,
        'instructions'  => $instructions,
        'payment_method' => $paymentMethod,
        'payment_id'    => $paymentId,
        'action'        => 'new',
    ]);

    echo json_encode([
        'success'    => true,
        'order_id'   => $orderId,
        'total'      => $total,
        'subtotal'   => $subtotal,
        'delivery_fee' => $transport,
        'payment_method' => $paymentMethod,
        'message'    => $orderStatus === 'confirmed' ? 'Order placed & payment received!' : 'Order placed successfully!',
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Failed to save order: ' . $e->getMessage()]);
}

// ── Google Sheets push via cURL ───────────────────────────────
function pushToSheets(array $payload): void {
    if (strpos(GOOGLE_SCRIPT_URL, 'YOUR_SCRIPT_ID') !== false) return;
    if (!function_exists('curl_init')) return;

    $ch = curl_init(GOOGLE_SCRIPT_URL);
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
