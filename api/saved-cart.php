<?php
/**
 * FreshSupply — api/saved-cart.php
 * POST {items:[{id,qty},...]}: remember a signed-in customer's cart (see includes/saved_carts.php).
 * Names and prices are looked up here; whatever the browser sends for them is ignored.
 */
header('Content-Type: application/json');
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/pricing.php';
require_once BASEPATH . '/includes/saved_carts.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['success' => false]); exit; }
if (!isPublicLoggedIn()) { echo json_encode(['success' => false]); exit; }   // guests are not tracked

$userId = (int)currentPublicUser()['id'];
if (!fs_rate_limit('save_cart', (string)$userId, 90, 600)) { http_response_code(429); echo json_encode(['success' => false]); exit; }

$data  = json_decode((string)file_get_contents('php://input'), true);
$items = is_array($data['items'] ?? null) ? array_slice($data['items'], 0, FS_MAX_LINES) : [];

try {
    fs_ensure_saved_carts_table();
    require_once BASEPATH . '/includes/offers.php';
    $offerPrices = fs_offer_price_map();
    $find = db()->prepare('SELECT veg_id, name, price, unit FROM vegetables WHERE veg_id = ? AND is_available = 1 LIMIT 1');
    $lines = []; $subtotal = 0.0;
    foreach ($items as $it) {
        if (!is_array($it) || !isset($it['id']) || !is_string($it['id']) || !is_numeric($it['qty'] ?? null)) continue;
        $find->execute([$it['id']]);
        $v = $find->fetch();
        $qty = (float)$it['qty'];
        if (!$v || !fs_valid_qty($qty, (string)$v['unit'])) continue;
        $each = isset($offerPrices[$v['veg_id']]) ? min((float)$v['price'], $offerPrices[$v['veg_id']]['price']) : (float)$v['price'];
        $line = round($each * $qty, 2);
        $subtotal += $line;
        $lines[] = ['id' => $v['veg_id'], 'name' => $v['name'], 'qty' => $qty, 'unit' => $v['unit'], 'price' => $each];
    }
    if (!$lines) {
        fs_forget_saved_cart($userId);
    } else {
        db()->prepare('INSERT INTO saved_carts (user_id, items, item_count, subtotal) VALUES (?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE items = VALUES(items), item_count = VALUES(item_count), subtotal = VALUES(subtotal)')
            ->execute([$userId, json_encode($lines, JSON_UNESCAPED_UNICODE), count($lines), round($subtotal, 2)]);
    }
    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    error_log('[FreshSupply] saved cart failed: ' . $e->getMessage());
    echo json_encode(['success' => false]);
}
