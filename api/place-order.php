<?php
/**
 * FreshSupply - Place Order API
 * POST JSON with cart items (id + qty), customer details, delivery info.
 *
 * Money rules: prices, units, availability, delivery fee and the order total are
 * ALWAYS taken from the database (includes/pricing.php). Any price, subtotal,
 * delivery_fee or total in the request is ignored.
 * Every order is paid on delivery (cash or UPI). The delivery person records which when the
 * order is marked delivered (includes/delivery.php).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/pricing.php';
require_once BASEPATH . '/includes/geo.php';
require_once BASEPATH . '/includes/areas.php';
require_once BASEPATH . '/includes/order_events.php';

header('Content-Type: application/json');

function fs_fail(string $message, int $status = 200): void {
    if ($status !== 200) http_response_code($status);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fs_fail('POST required.', 405);
}

$data = json_decode(file_get_contents('php://input'), true);

// A phone order is taken by staff with their own admin sign-in (admin/phone-order.php), never a customer's.
$phoneOrder = is_array($data) && !empty($data['phone_order']);
if ($phoneOrder && !(isAdminLoggedIn() && adminCan('orders'))) {
    fs_fail('Your admin sign-in has ended. Please sign in again.', 403);
}

// Orders are cheap to spam: allow a generous but bounded number per IP.
if (!$phoneOrder && !fs_rate_limit('place_order', fs_client_ip(), 20, 3600)) {
    fs_too_many(3600);
}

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

// 6. Same-day orders close in the evening
if ($deliveryDate === $today->format('Y-m-d') && $today->format('H:i') > fs_last_order_time()) {
    fs_fail('Same-day orders close at ' . fs_clock(fs_last_order_time()) . '. Please choose the next day.');
}

// 6b. Where and when: an area from the list is required, the slot only from the owner's slots
$areaRow = fs_area_find((string)($data['delivery_area'] ?? ''));
if (!$areaRow) {
    fs_fail('Please choose your area, or the nearest one.');
}
$area = $areaRow['name'];
if (fs_foreign_pin($customerAddress) !== '') {
    fs_fail(fs_outside_town_message());
}
$slot = trim((string)($data['delivery_slot'] ?? ''));   // empty: as soon as possible
if ($slot !== '') {
    $known = array_column(fs_slot_list(), 'start', 'id');
    if (!isset($known[$slot])) {
        fs_fail('Please pick a delivery time slot again.');
    }
    if ($deliveryDate === $today->format('Y-m-d') && $known[$slot] <= $today->format('H:i')) {
        fs_fail('That time slot has passed for today. Please pick another.');
    }
}
$customerAddress = fs_address_with_area($customerAddress, $area);
// As soon as possible: the arrival time is counted from now. A chosen slot is its own promise.
$etaAt = $slot === '' ? fs_promise_eta($deliveryDate, $areaRow['km'], $today) : null;

// 7. Order id
$orderId = 'ORD-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

// 8. Items as stored/displayed - built ONLY from the priced (database) lines
$itemsJson = json_encode(array_map(function ($l) {
    return ['id' => $l['veg_id'], 'name' => $l['name'], 'qty' => $l['qty'], 'unit' => $l['unit'], 'price' => $l['price']];
}, $priced['lines']));
$itemsText = fs_items_text($priced['lines']);

$instructions = mb_substr(trim((string)($data['instructions'] ?? '')), 0, 1000);

// Optional "current location" pin (coordinates only; the typed address stays the main thing)
$geo = fs_clean_geo($data['geo_lat'] ?? null, $data['geo_lng'] ?? null, $data['geo_accuracy'] ?? null);
if ($geo && !fs_geo_in_town($geo[0], $geo[1])) $geo = null;   // a pin far from town would only mislead the delivery person
if ($geo && !fs_ensure_order_geo_columns()) $geo = null;

// 9. Payment: nothing is taken here. "upi" only shows the pay button after ordering, and only when a UPI ID is set;
//    any payment details a browser sends are ignored.
require_once BASEPATH . '/includes/upi.php';
$paymentMethod = ($data['payment_method'] ?? '') === 'upi' && fs_upi_account() ? 'upi' : 'cod';
$orderStatus   = 'pending';

// 10. Who owns the order. Never trust a hotel_id from the browser.
$ownCart = !$phoneOrder && isPublicLoggedIn();   // staff may also be signed in as a customer in the same browser
if ($ownCart) {
    $user = currentPublicUser();
    $hotelId = publicOrderKey((int)$user['id']);
} else {
    $hotelId = 'GUEST-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
}

// 11. Stock: vegetables with a count are taken off it now (all or nothing); if the order then fails they are put back
require_once BASEPATH . '/includes/stock.php';
$stockLines = array_map(fn($l) => ['veg_id' => $l['veg_id'], 'qty' => (float)$l['qty'], 'name' => $l['name'], 'unit' => $l['unit']], $priced['lines']);
[$stockOk, $stockMsg] = fs_stock_take($stockLines);
if (!$stockOk) fs_fail($stockMsg, 409);

try {
    $geoCols = $geo ? ', geo_lat, geo_lng, geo_accuracy' : '';
    $geoVals = $geo ? ', ?, ?, ?' : '';
    $extra = $geo ?: [];
    if (fs_ensure_order_area_columns()) {
        $geoCols .= ', delivery_area, delivery_slot, eta_at';
        $geoVals .= ', ?, ?, ?';
        array_push($extra, $area, $slot !== '' ? $slot : null, $etaAt);
    }
    $stmt = db()->prepare(
        "INSERT INTO orders (order_id, hotel_id, hotel_name, contact, delivery_date,
         delivery_address, items, items_text, subtotal, transport, total,
         instructions, status, created_at{$geoCols})
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(){$geoVals})"
    );
    $stmt->execute(array_merge([
        $orderId, $hotelId, $customerName, $customerPhone, $deliveryDate, $customerAddress,
        $itemsJson, $itemsText, $subtotal, $transport, $total, $instructions, $orderStatus,
    ], $extra));

    if ($phoneOrder) {
        require_once BASEPATH . '/includes/audit.php';
        fs_audit('order.phone', $orderId, 'Phone order for ' . $customerName . ', ' . fs_money($total) . '.');
    }

    if ($ownCart) {   // the cart became an order: it is no longer an unfinished cart
        require_once BASEPATH . '/includes/saved_carts.php';
        fs_forget_saved_cart((int)currentPublicUser()['id']);
    }

    // After the customer has their answer: the sheet row and the owners' email
    $staffActor = $phoneOrder ? (int)($_SESSION['admin_id'] ?? 0) : 0;   // whoever took a phone order needs no alert about it
    fs_after_response(function () use ($orderId, $staffActor) {
        require_once BASEPATH . '/includes/staff_push.php';
        fs_push_staff_order($orderId, 'new', $staffActor);
        fs_push_order($orderId, 'new');
        fs_notify_owners($orderId, 'new');
        require_once BASEPATH . '/includes/push.php';
        fs_push_order_update($orderId, 'placed');   // "Order received" on the customer's phone
    });

    echo json_encode([
        'success'        => true,
        'order_id'       => $orderId,
        'total'          => $total,
        'subtotal'       => $subtotal,
        'delivery_fee'   => $transport,
        'payment_method' => $paymentMethod,
        'delivery_slot'  => fs_slot_label($slot),
        'delivery_address' => $customerAddress,
        'eta'            => fs_eta_label($etaAt),
        'upi'            => $paymentMethod === 'upi' ? fs_upi_for_order(['order_id' => $orderId, 'total' => $total, 'status' => 'pending']) : null,
        'message'        => 'Order placed successfully!',
    ]);
} catch (Throwable $e) {
    fs_stock_give($stockLines);
    error_log('[FreshSupply] place-order failed: ' . $e->getMessage());
    fs_fail('We could not save your order. Please try again.', 500);
}
