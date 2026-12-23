<?php
/**
 * FreshSupply Admin: Home.
 * One screen that answers "what needs doing?". Everything on it is filtered to what the signed-in person may use.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/audit.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/format.php';
require_once BASEPATH . '/includes/areas.php';
require_once __DIR__ . '/chrome.php';

requireAdminLogin();

if (isset($_GET['logout'])) {
    logoutAdmin();
    header('Location: login.php');
    exit;
}
if (adminAccess() === ['delivery']) { header('Location: delivery.php'); exit; }   // delivering is their only job

$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// Open or close the shop from here. The security token is checked for every POST in bootstrap.php.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['do'] ?? '', ['open_shop', 'close_shop'], true)) {
    if (!adminCan('settings')) fs_admin_no_access();
    $open = $_POST['do'] === 'open_shop' ? '1' : '0';
    try {
        db()->prepare('INSERT INTO admin_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?')->execute(['store_open', $open, $open]);
        fs_audit('settings.save', 'Settings', $open === '1' ? 'Shop opened.' : 'Shop closed.');
    } catch (Throwable $e) {
        error_log('[FreshSupply] shop open switch failed: ' . $e->getMessage());
        $_SESSION['home_error'] = 'The shop could not be switched. Please try again.';
    }
    header('Location: index.php');
    exit;
}
$error = $_SESSION['home_error'] ?? null; unset($_SESSION['home_error']);

$now = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
$hour = (int)$now->format('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$today = $now->format('Y-m-d');
$tomorrow = (clone $now)->modify('+1 day')->format('Y-m-d');
$count = function (string $sql, array $args = []): int {
    try { $q = db()->prepare($sql); $q->execute($args); return (int)$q->fetchColumn(); } catch (Throwable $e) { return 0; }
};

// ── To do now: one row per job, only the jobs this person has ──
$todo = [];   // [href, number, title, small line, needs attention]
if (adminCan('orders')) {
    $pending = $count("SELECT COUNT(*) FROM orders WHERE status='pending'");
    $late = $count("SELECT COUNT(*) FROM orders WHERE status='pending' AND created_at < NOW() - INTERVAL 2 HOUR");
    $due = "SELECT COUNT(*) FROM orders WHERE delivery_date = ? AND status NOT IN ('cancelled','failed')";
    $todo[] = ['orders.php?status=pending&sort=old', $pending, 'Orders to confirm', $late ? $late . ' waiting over 2 hours' : 'New orders from customers', $pending > 0];
    $todo[] = ['orders.php?when=today', $count($due, [$today]), 'To deliver today', 'Orders due today', false];
    $todo[] = ['orders.php?when=tomorrow', $count($due, [$tomorrow]), 'To deliver tomorrow', 'Open it for the shopping list', false];
}
if (adminCan('delivery')) {
    $left = $count("SELECT COUNT(*) FROM orders WHERE delivery_date <= ? AND status IN ('confirmed','processing','out_for_delivery')", [$today]);
    $todo[] = ['delivery.php', $left, 'Stops left to deliver', 'Call, map and mark delivered', $left > 0];
}
$stockRows = [];
if (adminCan('stock')) {
    require_once BASEPATH . '/includes/stock.php';
    try { $stockRows = fs_stock_alerts(); } catch (Throwable $e) {}
    $show = in_array(true, array_column($stockRows, 'out'), true) ? 'out' : 'low';
    $todo[] = [$stockRows ? 'inventory.php?show=' . $show : 'inventory.php', count($stockRows), 'Running low or sold out', 'Add stock when it arrives', count($stockRows) > 0];
}
if (adminCan('orders')) {
    require_once BASEPATH . '/includes/saved_carts.php';
    try { fs_ensure_saved_carts_table(); } catch (Throwable $e) {}
    $todo[] = ['carts.php', $count('SELECT COUNT(*) FROM saved_carts WHERE updated_at < NOW() - INTERVAL 30 MINUTE AND updated_at > NOW() - INTERVAL 7 DAY'), 'Unfinished carts', 'Remind them on WhatsApp', false];
}

// ── Quick actions ──
$quick = [];   // [access needed, href, icon, label]
foreach ([
    ['prices',   'vegetables.php',  'vegetables', 'Change prices'],
    ['stock',    'inventory.php',   'inventory',  'Update stock'],
    ['orders',   '../index.php',    'phone',      'Take a phone order'],
    ['delivery', 'delivery.php',    'truck',      'Route list'],
    ['offers',   'offers.php',      'offers',     'New offer'],
    ['offers',   'broadcast.php',   'megaphone',  'Send a message'],
    ['customers','customers.php',   'users',      'Find a customer'],
    ['reports',  'reports.php',     'chart',      'Reports'],
    ['owner',    'team.php',        'team',       'Staff and access'],
    ['settings', 'settings.php',    'settings',   'Shop settings'],
] as $q) {
    if ($q[0] === 'owner' ? isFullAdmin() : adminCan($q[0])) $quick[] = $q;
}

// ── Money (only for those allowed to see it) ──
$money = null;
if (adminCan('reports')) {
    $sum = function (string $where, array $args = []): float {
        try { $q = db()->prepare("SELECT COALESCE(SUM(total),0) FROM orders WHERE status='delivered'" . $where); $q->execute($args); return (float)$q->fetchColumn(); } catch (Throwable $e) { return 0.0; }
    };
    $money = ['Today' => $sum(' AND delivery_date = ?', [$today]), 'This month' => $sum(' AND delivery_date >= ?', [$now->format('Y-m-01')]), 'All time' => $sum('')];
}

$recent = [];
if (adminCan('orders')) {
    try { $recent = db()->query('SELECT order_id, hotel_name, contact, total, status, delivery_date FROM orders ORDER BY created_at DESC LIMIT 5')->fetchAll(); }
    catch (Throwable $e) {}
}
// New orders can be confirmed right here: the ones due today first, then later days, then any left over.
$queue = []; $queueTotal = 0;
if (adminCan('orders')) {
    try {
        $queueTotal = $count("SELECT COUNT(*) FROM orders WHERE status='pending'");
        $next = db()->prepare("SELECT * FROM orders WHERE status='pending' ORDER BY (delivery_date < ?), delivery_date, created_at LIMIT 3");
        $next->execute([$today]);
        $queue = $next->fetchAll();
    } catch (Throwable $e) { error_log('[FreshSupply] home queue failed: ' . $e->getMessage()); }
}
$shopOpen = isStoreOpen();
?><?php adminHead('Home'); ?>
<?php adminThemeInit(); ?>
<?php adminChrome('index', 'Home', $admin); ?>

<div class="app-content home">

  <section class="home-top">
    <div>
      <h1><?= $greeting ?>, <?= $h($admin['username']) ?></h1>
      <p><?= $now->format('l, d F') ?></p>
    </div>
    <div class="home-shop<?= $shopOpen ? '' : ' closed' ?>">
      <span><?= $shopOpen ? 'Shop is open' : 'Shop is closed' ?></span>
      <?php if (adminCan('settings')): ?>
      <form method="post" data-confirm="<?= $shopOpen ? 'Close the shop?' : 'Open the shop for orders?' ?>" data-confirm-text="<?= $shopOpen ? 'Customers cannot order until you open it again.' : 'Customers can order again at once.' ?>" data-confirm-ok="<?= $shopOpen ? 'Close shop' : 'Open shop' ?>"<?= $shopOpen ? ' data-confirm-danger' : '' ?>>
        <input type="hidden" name="do" value="<?= $shopOpen ? 'close_shop' : 'open_shop' ?>">
        <button type="submit"><?= $shopOpen ? 'Close shop' : 'Open shop' ?></button>
      </form>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($error): ?><div class="app-alert app-alert-error" role="alert"><?= $h($error) ?></div><?php endif; ?>
  <?php if (isset($_GET['msg'])): ?><div class="app-alert app-alert-success" role="status"><?= $h($_GET['msg']) ?></div><?php endif; ?>

  <div class="home-cols">
    <div>
      <?php if ($queue): ?>
      <h2 class="home-h"><span>New orders (<span id="queueCount"><?= $queueTotal ?></span>)</span> <a href="orders.php?status=pending&amp;sort=old">See all</a></h2>
      <ul class="home-queue">
        <?php foreach ($queue as $q):
          $lines = implode(', ', array_map(fn($i) => ($i['name'] ?? '') . ' ' . fsQtyText($i['qty'] ?? 0, (string)($i['unit'] ?? 'Kg')), json_decode((string)$q['items'], true) ?: []));
          $slot = fs_slot_label($q['delivery_slot'] ?? '');
          $who = $q['hotel_name'] ?: ($q['contact'] ?: '-'); ?>
        <li data-order="<?= $h($q['order_id']) ?>">
          <div class="q-top"><strong><?= $h($who) ?></strong><b>&#8377;<?= $h(fs_money($q['total'])) ?></b></div>
          <p><?= $h($lines) ?><br>Deliver <?= $h(date('D, d M', strtotime($q['delivery_date']))) ?><?= $slot !== '' ? ', ' . $h($slot) : '' ?></p>
          <div class="q-acts">
            <button type="button" class="btn-green" data-confirm-order>Confirm order</button>
            <a class="btn-outline" href="orders.php?search=<?= rawurlencode($q['order_id']) ?>" aria-label="Open the order of <?= $h($who) ?>">Open</a>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>

      <?php if ($todo): ?>
      <h2 class="home-h">To do now</h2>
      <ul class="home-todo">
        <?php foreach ($todo as [$href, $n, $title, $small, $hot]): ?>
        <li><a href="<?= $h($href) ?>"<?= $hot ? ' class="hot"' : '' ?>><b><?= (int)$n ?></b><span><strong><?= $h($title) ?></strong><small><?= $h($small) ?></small></span></a></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>

      <?php if ($stockRows): ?>
      <section class="stock-panel" aria-label="Stock alerts">
        <div class="stock-panel-head"><strong><?= count($stockRows) ?> <?= count($stockRows) === 1 ? 'vegetable needs' : 'vegetables need' ?> stock</strong><a href="inventory.php">Update stock</a></div>
        <ul>
          <?php foreach ($stockRows as $r): ?>
          <li class="<?= !empty($r['out']) ? 'out' : 'low' ?>"><span><?= $h($r['name']) ?></span><b><?= !empty($r['out']) ? 'Sold out' : $h(fs_stock_text((float)$r['stock_qty'], (string)$r['unit']) . ' left') ?></b></li>
          <?php endforeach; ?>
        </ul>
      </section>
      <?php endif; ?>
    </div>

    <div>
      <?php if ($quick): ?>
      <h2 class="home-h">Quick actions</h2>
      <nav class="home-quick" aria-label="Quick actions">
        <?php foreach ($quick as [$need, $href, $icon, $label]): ?>
        <a href="<?= $h($href) ?>"<?= $href === '../index.php' ? ' target="_blank" rel="noopener"' : '' ?>><?= adminIcon($icon, 22) ?><span><?= $h($label) ?></span></a>
        <?php endforeach; ?>
      </nav>
      <?php endif; ?>

      <?php if ($money !== null): ?>
      <h2 class="home-h">Delivered sales</h2>
      <div class="home-money">
        <?php foreach ($money as $label => $amount): ?>
        <div><b>&#8377;<?= number_format($amount, 0) ?></b><span><?= $h($label) ?></span></div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <?php if ($recent): ?>
      <h2 class="home-h">Latest orders</h2>
      <ul class="home-recent">
        <?php foreach ($recent as $r):
          $st = preg_replace('/[^a-z_]/', '', strtolower((string)$r['status'])); if ($st === 'processing') $st = 'confirmed'; ?>
        <li><a href="orders.php?search=<?= rawurlencode($r['order_id']) ?>">
          <span><strong><?= $h($r['hotel_name'] ?: ($r['contact'] ?: '-')) ?></strong><small><?= $h($r['order_id']) ?> &middot; <?= $h(date('d M', strtotime($r['delivery_date']))) ?></small></span>
          <span class="badge status-<?= $st ?>"><?= $h(ucfirst(str_replace('_', ' ', $st))) ?></span>
          <b>&#8377;<?= $h(fs_money($r['total'])) ?></b>
        </a></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
// Fresh numbers each minute while the screen is being looked at.
setInterval(function () { if (!document.hidden && !document.querySelector('.sidebar-drawer.open, .ui-dialog-back, .home-queue .is-busy')) location.reload(); }, 60000);

// One tap confirms a new order, without leaving Home.
document.addEventListener('click', async function (e) {
  var btn = e.target.closest('[data-confirm-order]');
  if (!btn) return;
  var li = btn.closest('li');
  btn.classList.add('is-busy');
  try {
    var res = await fetch('../api/admin-orders.php?action=status', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ order_id: li.dataset.order, status: 'confirmed' }) });
    var data = await res.json();
    if (!data.success) throw new Error(data.message || 'Could not confirm the order.');
    var left = Math.max(0, Number(document.getElementById('queueCount').textContent) - 1);
    li.remove();
    adminToast('Order confirmed');
    if (!document.querySelector('.home-queue li')) location.reload();
    else document.getElementById('queueCount').textContent = left;
  } catch (err) {
    btn.classList.remove('is-busy');
    adminToast(err.message || 'Network problem. Try again.', 'bad');
  }
});
</script>
<?php adminThemeScript(); ?>
</body>
</html>
