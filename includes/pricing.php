<?php
/**
 * FreshSupply - pricing.php
 *
 * The ONLY place where an order's money is calculated. Prices, units, availability,
 * delivery fee and free-delivery threshold all come from the database; whatever
 * the browser sends for prices, subtotal, fee or total is ignored.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/store.php';

const FS_MAX_LINES    = 60;
const FS_MAX_QTY      = 100;   // matches the 100 kg ceiling of the ordering screen

/** Is $qty an allowed amount for $unit? Kg: 250g/500g/750g or whole kg. Others: whole numbers. */
function fs_valid_qty(float $qty, string $unit): bool {
    if ($qty <= 0 || $qty > FS_MAX_QTY) return false;
    if (strcasecmp($unit, 'Kg') === 0) {
        return in_array($qty, [0.25, 0.5, 0.75], true) || floor($qty) === $qty;
    }
    return floor($qty) === $qty;
}

/**
 * Price a cart from the database.
 *
 * @param array $items  [['id' => int|string veg id, 'qty' => number], ...] (other keys ignored)
 * @return array{ok:bool,error?:string,lines?:array,subtotal?:float,fee?:float,total?:float}
 */
function fs_price_cart(array $items): array {
    if (!$items || count($items) > FS_MAX_LINES) {
        return ['ok' => false, 'error' => 'Cart is empty or too large.'];
    }
    // Merge duplicate lines so one item cannot dodge the quantity limits.
    $wanted = [];
    foreach ($items as $it) {
        if (!is_array($it) || !isset($it['id']) || !is_numeric($it['qty'] ?? null)) {
            return ['ok' => false, 'error' => 'Invalid item in cart.'];
        }
        $key = (string)$it['id'];
        $wanted[$key] = ($wanted[$key] ?? 0.0) + (float)$it['qty'];
    }

    $lines = [];
    $subtotal = 0.0;
    $find = db()->prepare('SELECT id, veg_id, name, price, unit, is_available FROM vegetables WHERE id = ? OR veg_id = ? LIMIT 1');
    foreach ($wanted as $key => $qty) {
        $key = (string)$key; // PHP turns numeric array keys into ints
        $find->execute([ctype_digit($key) ? (int)$key : 0, $key]);
        $veg = $find->fetch();
        if (!$veg) {
            return ['ok' => false, 'error' => 'An item in your cart is no longer available.'];
        }
        if (!(int)$veg['is_available']) {
            return ['ok' => false, 'error' => $veg['name'] . ' is currently unavailable. Please remove it and try again.'];
        }
        if (!fs_valid_qty($qty, (string)$veg['unit'])) {
            return ['ok' => false, 'error' => 'Invalid quantity for ' . $veg['name'] . '.'];
        }
        $price = (float)$veg['price'];
        $lineTotal = round($price * $qty, 2);
        $subtotal += $lineTotal;
        $lines[] = [
            'id' => (int)$veg['id'], 'veg_id' => $veg['veg_id'], 'name' => $veg['name'],
            'unit' => $veg['unit'], 'qty' => $qty, 'price' => $price, 'line_total' => $lineTotal,
        ];
    }
    $subtotal = round($subtotal, 2);

    $freeMin = (float)getStoreSetting('free_delivery_threshold', '500');
    $fee = $subtotal >= $freeMin ? 0.0 : (float)getTransportFee();
    if ($fee < 0) $fee = 0.0;

    return ['ok' => true, 'lines' => $lines, 'subtotal' => $subtotal, 'fee' => $fee, 'total' => round($subtotal + $fee, 2)];
}
