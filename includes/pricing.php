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
require_once __DIR__ . '/veg_limits.php';
require_once __DIR__ . '/offers.php';

const FS_MAX_LINES    = 60;
const FS_MAX_QTY      = FS_ABSOLUTE_MAX_QTY;   // the hard ceiling; each vegetable also has its own max_qty

/** Is $qty an allowed amount for $unit? Kg: 250g/500g/750g or whole kg. Others: whole numbers. */
function fs_valid_qty(float $qty, string $unit): bool {
    if ($qty <= 0 || $qty > FS_MAX_QTY) return false;
    if (strcasecmp($unit, 'Kg') === 0) {
        return in_array($qty, [0.25, 0.5, 0.75], true) || floor($qty) === $qty;
    }
    return floor($qty) === $qty;
}

/** "Tomato - 2kg, Cabbage - 1 pc": how an order's vegetables are written on the order. */
function fs_items_text(array $lines): string {
    return implode(', ', array_map(function ($l) {
        $qty = (float)$l['qty'];
        $number = rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');
        if (strcasecmp($l['unit'], 'Kg') !== 0) return $l['name'] . ' - ' . $number . ' ' . $l['unit'];
        $grams = ['0.25' => '250g', '0.5' => '500g', '0.75' => '750g'];
        return $l['name'] . ' - ' . ($grams[$number] ?? $number . 'kg');
    }, $lines));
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
    foreach ($items as $it) {
        if (!is_array($it) || !isset($it['id']) || !is_numeric($it['qty'] ?? null)) {
            return ['ok' => false, 'error' => 'Invalid item in cart.'];
        }
    }

    $lines = [];
    $subtotal = 0.0;
    fs_ensure_veg_limit_column();
    $offerPrices = fs_offer_price_map();   // a live offer on a vegetable lowers its price here, the one place money is worked out
    $find = db()->prepare('SELECT id, veg_id, name, price, unit, is_available, max_qty FROM vegetables WHERE id = ? OR veg_id = ? LIMIT 1');

    // Add up every line of the same vegetable, however it was named (number or code), so none can dodge the limits.
    $wanted = [];
    foreach ($items as $it) {
        $key = (string)$it['id'];
        $find->execute([ctype_digit($key) ? (int)$key : 0, $key]);
        $veg = $find->fetch();
        if (!$veg) {
            return ['ok' => false, 'error' => 'An item in your cart is no longer available.'];
        }
        $id = (int)$veg['id'];
        $wanted[$id] = ['veg' => $veg, 'qty' => ($wanted[$id]['qty'] ?? 0.0) + (float)$it['qty']];
    }

    foreach ($wanted as ['veg' => $veg, 'qty' => $qty]) {
        if (!(int)$veg['is_available']) {
            return ['ok' => false, 'error' => $veg['name'] . ' is currently unavailable. Please remove it and try again.'];
        }
        if (!fs_valid_qty($qty, (string)$veg['unit'])) {
            return ['ok' => false, 'error' => 'Invalid quantity for ' . $veg['name'] . '.'];
        }
        $limit = fs_order_limit($veg);
        if ($qty > $limit) {
            $more = $limit < fs_unit_ceiling((string)$veg['unit']) || strcasecmp((string)$veg['unit'], 'Kg') !== 0 ? ', or call us for a larger order' : '';
            return ['ok' => false, 'error' => 'The most you can order of ' . $veg['name'] . ' is ' . fs_qty_text((float)$limit, (string)$veg['unit']) . ' per order. Please reduce it' . $more . '.'];
        }
        $listPrice = (float)$veg['price'];
        $price = isset($offerPrices[$veg['veg_id']]) ? min($listPrice, $offerPrices[$veg['veg_id']]['price']) : $listPrice;
        $lineTotal = round($price * $qty, 2);
        $subtotal += $lineTotal;
        $lines[] = [
            'id' => (int)$veg['id'], 'veg_id' => $veg['veg_id'], 'name' => $veg['name'],
            'unit' => $veg['unit'], 'qty' => $qty, 'price' => $price, 'list_price' => $listPrice, 'line_total' => $lineTotal,
        ];
    }
    $subtotal = round($subtotal, 2);

    $freeMin = (float)getStoreSetting('free_delivery_threshold', '500');
    $fee = $subtotal >= $freeMin ? 0.0 : (float)getTransportFee();
    if ($fee < 0) $fee = 0.0;

    return ['ok' => true, 'lines' => $lines, 'subtotal' => $subtotal, 'fee' => $fee, 'total' => round($subtotal + $fee, 2)];
}
