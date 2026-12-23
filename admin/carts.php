<?php
/**
 * FreshSupply Admin: Unfinished carts.
 * Signed-in customers who filled a cart and have not ordered (see includes/saved_carts.php).
 * Each one has a WhatsApp button with a friendly message already written; the admin only presses send.
 * Both order_manager and full_admin can open this page. The security token is checked for every POST in bootstrap.php.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/saved_carts.php';
require_once BASEPATH . '/includes/format.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('orders');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin  = currentAdmin();
$isFull = isFullAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

$pendingCount = 0;
try { $pendingCount = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status='pending'")->fetchColumn(); } catch (Throwable $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'dismiss') {
    $uid = (int)($_POST['user_id'] ?? 0);
    if ($uid > 0) fs_forget_saved_cart($uid);
    header('Location: carts.php');
    exit;
}

$carts = []; $stillShopping = 0; $dbError = false;
try {
    fs_ensure_saved_carts_table();
    $stillShopping = (int)db()->query('SELECT COUNT(*) FROM saved_carts WHERE updated_at >= NOW() - INTERVAL 30 MINUTE')->fetchColumn();
    $rows = db()->query('SELECT c.user_id, c.items, c.item_count, c.subtotal, TIMESTAMPDIFF(MINUTE, c.updated_at, NOW()) AS mins, c.updated_at,
            u.name, u.phone
        FROM saved_carts c JOIN public_users u ON u.id = c.user_id
        WHERE c.updated_at < NOW() - INTERVAL 30 MINUTE AND c.updated_at > NOW() - INTERVAL 7 DAY AND u.is_active = 1
        ORDER BY c.updated_at DESC LIMIT 100')->fetchAll();
    // Anyone who ordered after filling the cart is not "unfinished"
    $last = [];
    if ($rows) {
        $keys = array_map(fn($r) => publicOrderKey((int)$r['user_id']), $rows);
        $q = db()->prepare('SELECT hotel_id, MAX(created_at) m FROM orders WHERE hotel_id IN (' . implode(',', array_fill(0, count($keys), '?')) . ') GROUP BY hotel_id');
        $q->execute($keys);
        foreach ($q->fetchAll() as $o) $last[$o['hotel_id']] = $o['m'];
    }
    foreach ($rows as $r) {
        $ordered = $last[publicOrderKey((int)$r['user_id'])] ?? null;
        if ($ordered && $ordered >= $r['updated_at']) continue;
        $carts[] = $r;
    }
} catch (Throwable $e) {
    error_log('[FreshSupply] unfinished carts failed: ' . $e->getMessage());
    $dbError = true;
}
$shopUrl = fs_site_url() . '/index.php';
?><?php adminHead('Unfinished carts'); ?>
<?php adminThemeInit(); ?>
<?php adminChrome('carts', 'Unfinished carts', $admin, $pendingCount); ?>
<div class="app-content">
  <?php adminHelp('carts'); ?>
<div class="cart-tabs"><a href="orders.php">Orders</a><a href="carts.php" class="on" aria-current="page">Unfinished carts<?= $carts ? ' (' . count($carts) . ')' : '' ?></a></div>
<div class="card">
  <h2>Unfinished carts</h2>
  <p class="cart-help">Signed-in customers who put vegetables in the cart and did not order. Carts changed in the last 30 minutes are left alone<?= $stillShopping ? ' (' . $stillShopping . ' being filled right now)' : '' ?>. Tap WhatsApp: the message is already written, you only press send. Tap Done once you have followed up.</p>
  <?php if ($dbError): ?><div class="app-alert app-alert-error" role="alert">Carts could not be loaded. Please try again.</div>
  <?php elseif (!$carts): ?><div class="cart-empty">No unfinished carts right now.</div>
  <?php else: ?>
  <ul class="cart-list">
    <?php foreach ($carts as $c):
        $lines = json_decode((string)$c['items'], true) ?: [];
        $text = implode(', ', array_map(fn($l) => ($l['name'] ?? '') . ' ' . fsQtyText($l['qty'] ?? 0, (string)($l['unit'] ?? 'Kg')), $lines));
        $first = trim(explode(' ', trim((string)$c['name']))[0] ?? '');
        $msg = 'Hi ' . ($first !== '' ? $first : 'there') . ", you left these in your FreshSupply cart: $text (about Rs " . fs_money($c['subtotal']) . "). "
             . "Order now and we will deliver tomorrow: $shopUrl\nNeed any change? Just reply here.";
        $wa = 'https://wa.me/' . fs_phone_e164((string)$c['phone']) . '?text=' . rawurlencode($msg);
    ?>
    <li class="cart-item">
      <div class="cart-main">
        <div class="cart-who"><?= $h($c['name']) ?><small><?= $h($c['phone']) ?></small></div>
        <div class="cart-things"><?= $h($text) ?></div>
        <div class="cart-meta"><b>&#8377;<?= $h(fs_money($c['subtotal'])) ?></b> &middot; <?= (int)$c['item_count'] ?> <?= (int)$c['item_count'] === 1 ? 'item' : 'items' ?> &middot; <?= $h(fsAgo((int)$c['mins'])) ?></div>
      </div>
      <div class="cart-acts">
        <a class="btn-wa" href="<?= $h($wa) ?>" target="_blank" rel="noopener noreferrer"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.14-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.22 3.08.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2-1.41.25-.69.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35zM12.05 21.8h-.01a9.9 9.9 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.23-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.89-9.88 2.64 0 5.12 1.03 6.99 2.9a9.82 9.82 0 0 1 2.89 6.99c0 5.45-4.44 9.88-9.89 9.88z"/></svg>WhatsApp</a>
        <form method="post" action="carts.php"><input type="hidden" name="do" value="dismiss"><input type="hidden" name="user_id" value="<?= (int)$c['user_id'] ?>"><button type="submit" class="btn-outline">Done</button></form>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>
</div>
<?php adminThemeScript(); ?></body></html>
