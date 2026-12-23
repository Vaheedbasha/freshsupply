<?php
/**
 * FreshSupply Admin: Inventory.
 * One switch per vegetable: selling or sold out. A vegetable may also be limited by quantity; orders then take
 * from that quantity and cancelled orders give it back (includes/stock.php). Without a limit any amount sells.
 * Add and Remove change the quantity in one step, so an order placed at the same moment is not lost.
 * Above the list: what the orders for today and tomorrow add up to, for buying.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/audit.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/stock.php';
require_once BASEPATH . '/includes/order_events.php';   // fs_local_time
require_once BASEPATH . '/includes/format.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('stock');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
fs_ensure_stock_columns();

$filter = in_array($_GET['show'] ?? '', ['low', 'out'], true) ? (string)$_GET['show'] : 'all';
$self   = 'inventory.php' . ($filter === 'all' ? '' : '?show=' . $filter);

// One change to one vegetable. The security token is checked for every POST in bootstrap.php.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do  = (string)($_POST['do'] ?? '');
    $vid = (string)($_POST['id'] ?? '');
    $raw = trim((string)($_POST['amount'] ?? ''));
    $num = is_numeric($raw) && (float)$raw >= 0 && (float)$raw <= 100000 ? round((float)$raw, 2) : null;
    $flash = ['err', 'That did not work. Please try again.'];
    try {
        $find = db()->prepare('SELECT veg_id, name, unit, stock_qty, low_stock_at, is_available FROM vegetables WHERE veg_id = ?');
        $find->execute([$vid]);
        $v = $find->fetch();
        if ($v) {
            $name = (string)$v['name'];
            $unit = (string)$v['unit'];
            $was  = $v['stock_qty'] === null ? null : (float)$v['stock_qty'];
            $line = $v['low_stock_at'] ?? '';
            $text = fn($n) => $n === null ? 'no limit' : fs_stock_text($n, $unit);
            $done = null;

            if ($do === 'add' || $do === 'remove') {
                if ($num === null || $num <= 0) {
                    $flash = ['err', 'Type a quantity above zero for ' . $name . ' first.'];
                } elseif ($do === 'remove' && $was === null) {
                    $flash = ['err', $name . ' has no limit yet. Turn on "Limit by quantity" first.'];
                } elseif ($r = fs_stock_adjust($vid, $do === 'add' ? $num : -$num)) {
                    [$old, $new] = $r;
                    $moved = fs_stock_text(abs($new - (float)$old), $unit);
                    $done = ($do === 'add' ? 'Added ' : 'Removed ') . $moved . '. Stock ' . $text($old) . ' to ' . $text($new) . '.';
                    fs_audit('stock.' . $do, $name, $done);
                }
            } elseif ($do === 'count') {
                if ($num === null) {
                    $flash = ['err', 'Type how much ' . $name . ' you have first.'];
                } else {
                    $new = fs_stock_set($vid, $num, $line);
                    $done = $was === null ? 'Limit on. ' . $text($new) . ' to sell.' : 'Stock ' . $text($was) . ' to ' . $text($new) . '.';
                    fs_audit('stock.set', $name, $done);
                }
            } elseif ($do === 'min') {
                if ($raw !== '' && $num === null) {
                    $flash = ['err', 'The warning level for ' . $name . ' must be a number, zero or more.'];
                } else {
                    fs_stock_set_line($vid, $raw === '' ? '' : $num);
                    $done = $raw === '' ? 'Warns at the shop default again.' : 'Warns at ' . fs_stock_text($num, $unit) . '.';
                    fs_audit('stock.min', $name, $done);
                }
            } elseif ($do === 'uncount') {
                fs_stock_set($vid, '', $line);
                $done = 'Limit removed. Customers can order any amount.';
                fs_audit('stock.set', $name, $done);
            } elseif ($do === 'on' || $do === 'off') {
                if ($do === 'on' && $was !== null && $was <= 0) {
                    $flash = ['err', 'Type the new quantity for ' . $name . ' first. It is at zero.'];
                } else {
                    fs_stock_available($vid, $do === 'on');
                    $done = $do === 'on' ? 'Selling. Customers can order it.' : 'Sold out. Customers cannot order it.';
                    fs_audit('veg.toggle', $name, $done);
                }
            }

            if ($done !== null) {
                $find->execute([$vid]);
                $now = $find->fetch();
                if (!in_array($do, ['on', 'off'], true) && $now && !(int)$now['is_available'] && (float)$now['stock_qty'] > 0) {
                    $done .= ' It is still switched off, so customers cannot order it.';
                }
                $flash = ['ok', $name . ': ' . $done];
            }
        }
    } catch (Throwable $e) {
        error_log('[FreshSupply] inventory change failed: ' . $e->getMessage());
    }
    $_SESSION['inv_flash'] = $flash;
    // the row just worked in stays open; a flick of the switch leaves it closed, unless it needs a quantity
    if (!in_array($do, ['on', 'off'], true) || $flash[0] !== 'ok') $_SESSION['inv_open'] = $vid;
    header('Location: ' . $self . '#v-' . rawurlencode($vid));
    exit;
}
$flash = $_SESSION['inv_flash'] ?? null; unset($_SESSION['inv_flash']);
$open  = (string)($_SESSION['inv_open'] ?? ''); unset($_SESSION['inv_open']);

$default = fs_low_stock_default();
$plain = fn($n) => rtrim(rtrim(number_format((float)$n, 2, '.', ''), '0'), '.');
$rows = []; $history = []; $dbError = false;
$counts = ['all' => 0, 'out' => 0, 'low' => 0];
try {
    foreach (db()->query('SELECT veg_id, name, unit, stock_qty, low_stock_at, stock_off, is_available FROM vegetables ORDER BY sort_order ASC, id ASC')->fetchAll() as $v) {
        $v['state'] = fs_stock_state($v, $default);
        $counts['all']++;
        if ($v['state'] !== 'ok') $counts[$v['state']]++;
        $rows[] = $v;
    }
    if ($filter !== 'all') $rows = array_values(array_filter($rows, fn($v) => $v['state'] === $filter));
    fs_ensure_audit();
    $history = db()->query("SELECT actor, target, detail, created_at FROM audit_log WHERE action LIKE 'stock.%' OR action = 'veg.toggle' ORDER BY id DESC LIMIT 20")->fetchAll();
} catch (Throwable $e) {
    error_log('[FreshSupply] inventory list failed: ' . $e->getMessage());
    $dbError = true;
}

// What to buy: the vegetables in orders still to be delivered today and tomorrow. Totals only, no customer details.
$now = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
$buy = [];
foreach (['today' => $now->format('Y-m-d'), 'tomorrow' => (clone $now)->modify('+1 day')->format('Y-m-d')] as $when => $date) {
    $buy[$when] = ['items' => [], 'waiting' => 0];
    try {
        $q = db()->prepare("SELECT status, items FROM orders WHERE delivery_date = ? AND status IN ('pending','confirmed','processing')");
        $q->execute([$date]);
        foreach ($q->fetchAll() as $o) {
            if ($o['status'] === 'pending') $buy[$when]['waiting']++;
            foreach (json_decode((string)$o['items'], true) ?: [] as $it) {
                $name = trim((string)($it['name'] ?? '')); $unit = (string)($it['unit'] ?? 'Kg');
                if ($name === '') continue;
                $k = mb_strtolower($name) . '|' . strtolower($unit);
                if (!isset($buy[$when]['items'][$k])) $buy[$when]['items'][$k] = ['name' => $name, 'unit' => $unit, 'qty' => 0.0];
                $buy[$when]['items'][$k]['qty'] += (float)($it['qty'] ?? 0);
            }
        }
        ksort($buy[$when]['items']);
    } catch (Throwable $e) { error_log('[FreshSupply] buying list failed: ' . $e->getMessage()); }
}
$tabs = ['all' => 'All', 'out' => 'Sold out', 'low' => 'Running low'];
?><?php adminHead('Stock'); ?>
<?php adminThemeInit(); ?>
<?php adminChrome('inventory', 'Stock', $admin, null); ?>
<div class="app-content">
  <?php adminHelp('inventory'); ?>
<div class="card">
  <h2>Stock <span style="font-weight:600;color:var(--fs-ink-3);font-size:14px;">(<?= (int)$counts['all'] ?> vegetables)</span></h2>
  <?php if ($flash): ?><div class="app-alert app-alert-<?= $flash[0] === 'ok' ? 'success' : 'error' ?>" id="invFlash" role="<?= $flash[0] === 'ok' ? 'status' : 'alert' ?>"><?= $h($flash[1]) ?></div><?php endif; ?>
  <?php if ($dbError): ?><div class="app-alert app-alert-error" role="alert">The stock list could not be loaded. Please try again.</div><?php endif; ?>
  <p class="inv-note">Switch a vegetable off when you cannot get it. Limit by quantity only what you keep in the store. The shop warns at <?= $h($plain($default)) ?> (<a href="settings.php">change</a>).</p>

  <?php foreach (['tomorrow', 'today'] as $when):
      $list = $buy[$when]['items'];
      if ($when === 'today' && !$list) continue; ?>
  <details class="inv-buy">
    <summary>To buy for <?= $when ?> <small><?= $list ? count($list) . (count($list) === 1 ? ' vegetable' : ' vegetables') : 'no orders yet' ?></small></summary>
    <?php if ($list): ?>
    <ul>
      <?php foreach ($list as $it): ?><li><span><?= $h($it['name']) ?></span><b><?= $h(fsQtyText($it['qty'], $it['unit'])) ?></b></li><?php endforeach; ?>
    </ul>
    <?php if ($buy[$when]['waiting']): ?><p>Includes <?= (int)$buy[$when]['waiting'] ?> <?= $buy[$when]['waiting'] === 1 ? 'order' : 'orders' ?> not confirmed yet.</p><?php endif; ?>
    <?php endif; ?>
  </details>
  <?php endforeach; ?>

  <nav class="inv-tabs" aria-label="Filter by stock">
    <?php foreach ($tabs as $key => $label): ?>
    <a href="inventory.php<?= $key === 'all' ? '' : '?show=' . $key ?>" class="<?= $filter === $key ? 'on' : '' ?>"<?= $filter === $key ? ' aria-current="page"' : '' ?>><?= $h($label) ?> <b><?= (int)$counts[$key] ?></b></a>
    <?php endforeach; ?>
  </nav>
  <input type="search" class="inv-search" id="invSearch" placeholder="Search vegetables" aria-label="Search vegetables" autocomplete="off">
  <?php if (!$rows && !$dbError): ?>
    <div class="inv-empty"><?= $filter === 'all' ? 'No vegetables yet.' : ($filter === 'out' ? 'Nothing is sold out.' : 'Nothing is running low.') ?></div>
  <?php else: ?>
  <ul class="inv-list">
    <?php foreach ($rows as $v):
        $unit = (string)$v['unit'];
        $short = strcasecmp($unit, 'Kg') === 0 ? 'kg' : (strcasecmp($unit, 'Piece') === 0 ? 'pc' : strtolower($unit));
        $qty = $v['stock_qty'] === null ? null : (float)$v['stock_qty'];
        $min = $v['low_stock_at'] === null ? '' : $plain($v['low_stock_at']);
        $selling = $v['state'] !== 'out';
        $word = ['out' => 'Sold out', 'low' => 'Running low', 'ok' => 'Selling'][$v['state']];
        $key = (string)$v['veg_id'];
    ?>
    <li class="inv <?= $v['state'] ?>" id="v-<?= $h($key) ?>" data-name="<?= $h(mb_strtolower((string)$v['name'])) ?>">
      <form method="post" action="<?= $h($self) ?>" class="inv-switch">
        <input type="hidden" name="id" value="<?= $h($key) ?>">
        <button type="submit" name="do" value="<?= $selling ? 'off' : 'on' ?>" role="switch" aria-checked="<?= $selling ? 'true' : 'false' ?>" aria-label="Sell <?= $h($v['name']) ?>"><span></span></button>
      </form>
      <details class="inv-more"<?= $open === $key ? ' open' : '' ?>>
      <summary class="inv-head">
        <span class="inv-main">
          <span class="inv-name"><?= $h($v['name']) ?></span>
          <span class="inv-line"><em class="<?= $v['state'] ?>"><?= $word ?></em><?= $qty === null ? '' : ' &middot; ' . $h(fs_stock_text($qty, $unit)) . ' left' ?></span>
        </span>
      </summary>
      <div class="inv-body">
      <?php if ($qty === null): ?>
      <form method="post" action="<?= $h($self) ?>" class="inv-limit-form">
        <input type="hidden" name="id" value="<?= $h($key) ?>">
        <label class="inv-check"><input type="checkbox" class="inv-limit"> Limit by quantity</label>
        <p class="inv-sub inv-free">No limit: customers can order any amount.</p>
        <div class="inv-set">
          <input type="number" class="amount" name="amount" min="0" max="100000" step="0.01" inputmode="decimal" placeholder="You have (<?= $h($short) ?>)" aria-label="How much <?= $h($v['name']) ?> you have, in <?= $h($short) ?>" required>
          <button type="submit" name="do" value="count" class="btn-green">Save</button>
        </div>
      </form>
      <?php else: ?>
      <form method="post" action="<?= $h($self) ?>" class="inv-limit-form">
        <input type="hidden" name="id" value="<?= $h($key) ?>">
        <label class="inv-check"><input type="checkbox" class="inv-limit" data-unlimit checked> Limit by quantity</label>
        <button type="submit" name="do" value="uncount" hidden>Remove the limit</button>
      </form>
      <p class="inv-sub">Orders for any day take from this. Sold out at zero.</p>
      <form method="post" action="<?= $h($self) ?>" class="inv-change">
        <input type="hidden" name="id" value="<?= $h($key) ?>">
        <input type="number" class="amount" name="amount" min="0" max="100000" step="0.01" inputmode="decimal" placeholder="Quantity (<?= $h($short) ?>)" aria-label="Quantity of <?= $h($v['name']) ?> in <?= $h($short) ?>" required>
        <button type="submit" name="do" value="add" class="btn-green">Add</button>
        <button type="submit" name="do" value="remove" class="btn-outline" title="Spoiled, damaged or sold outside the website">Remove</button>
        <button type="submit" name="do" value="count" class="btn-outline" title="You counted the stock: this is the new total">Set total</button>
      </form>
      <form method="post" action="<?= $h($self) ?>" class="inv-warn">
        <input type="hidden" name="id" value="<?= $h($key) ?>">
        <label for="min-<?= $h($key) ?>">Warn at</label>
        <input type="number" class="min" id="min-<?= $h($key) ?>" name="amount" min="0" max="100000" step="0.01" inputmode="decimal" value="<?= $h($min) ?>" placeholder="<?= $h($plain($default)) ?>">
        <span><?= $h($short) ?></span>
        <button type="submit" name="do" value="min" class="btn-outline">Save</button>
      </form>
      <?php endif; ?>
      </div>
      </details>
    </li>
    <?php endforeach; ?>
  </ul>
  <div class="inv-empty" id="invNone" hidden>No vegetable matches that.</div>
  <?php endif; ?>
</div>

<?php if ($history): ?>
<div class="card inv-history">
  <details>
    <summary>Recent stock changes</summary>
    <ul>
      <?php foreach ($history as $r): ?>
      <li><strong><?= $h($r['target']) ?>:</strong> <?= $h($r['detail']) ?><span><?= $h(date('j M Y, g:i A', strtotime(fs_local_time((string)$r['created_at'])))) ?> &middot; <?= $h($r['actor']) ?></span></li>
      <?php endforeach; ?>
    </ul>
  </details>
</div>
<?php endif; ?>
</div>
<?php adminThemeScript(); ?>
<script>
(function(){
  // the result of a change shows as a short message where the eyes are, not only at the top of the list
  document.addEventListener('DOMContentLoaded',function(){
    var f=document.getElementById('invFlash');
    if(!f||!window.adminToast)return;
    var bad=f.getAttribute('role')==='alert';
    adminToast(f.textContent, bad?'bad':'');
    if(!bad)f.hidden=true;
  });
  // unticking "Limit by quantity" removes the limit at once
  document.addEventListener('change',function(e){
    if(!e.target.matches('[data-unlimit]')||e.target.checked)return;
    var form=e.target.form; form.requestSubmit(form.querySelector('button'));
  });
  // every change reloads the page: stay at the same place in the list
  document.addEventListener('submit',function(e){
    if(e.target.closest('.inv'))try{sessionStorage.setItem('inv_y',String(window.scrollY));}catch(x){}
  });
  window.addEventListener('load',function(){
    var y=null; try{y=sessionStorage.getItem('inv_y');sessionStorage.removeItem('inv_y');}catch(x){}
    if(y!==null)setTimeout(function(){window.scrollTo(0,Number(y));},0);
  });
  var box=document.getElementById('invSearch'), none=document.getElementById('invNone');
  if(!box)return;
  box.addEventListener('input',function(){
    var q=box.value.trim().toLowerCase(), shown=0;
    document.querySelectorAll('.inv').forEach(function(row){ var ok=row.dataset.name.indexOf(q)!==-1; row.hidden=!ok; if(ok)shown++; });
    if(none)none.hidden=shown>0;
  });
})();
</script>
</body></html>
