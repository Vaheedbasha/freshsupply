<?php
/**
 * FreshSupply Admin: Inventory.
 * Every vegetable with how much is in stock, its minimum, and whether it is In stock, Low or Out of stock.
 * Add and Remove change the count in one step, so an order placed at the same moment is not lost.
 * Orders take stock off by themselves and cancelled orders give it back (includes/stock.php).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/audit.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/stock.php';
require_once BASEPATH . '/includes/order_events.php';   // fs_local_time
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('stock');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
fs_ensure_stock_columns();

$filter = in_array($_GET['show'] ?? '', ['in', 'low', 'out', 'uncounted'], true) ? (string)$_GET['show'] : 'all';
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
            $text = fn($n) => $n === null ? 'not counted' : fs_stock_text($n, $unit);
            $done = null;

            if ($do === 'add' || $do === 'remove') {
                if ($num === null || $num <= 0) {
                    $flash = ['err', 'Type a quantity above zero for ' . $name . ' first.'];
                } elseif ($do === 'remove' && $was === null) {
                    $flash = ['err', $name . ' is not counted yet. Type how much you have and press Set total.'];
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
                    $done = 'Stock ' . $text($was) . ' to ' . $text($new) . '.';
                    fs_audit('stock.set', $name, $done);
                }
            } elseif ($do === 'min') {
                if ($raw !== '' && $num === null) {
                    $flash = ['err', 'The minimum for ' . $name . ' must be a number, zero or more.'];
                } else {
                    fs_stock_set_line($vid, $raw === '' ? '' : $num);
                    $done = $raw === '' ? 'Minimum set back to the shop default.' : 'Minimum set to ' . fs_stock_text($num, $unit) . '.';
                    fs_audit('stock.min', $name, $done);
                }
            } elseif ($do === 'uncount') {
                fs_stock_set($vid, '', $line);
                $done = 'Stopped counting. Stock ' . $text($was) . ' to not counted.';
                fs_audit('stock.set', $name, $done);
            } elseif ($do === 'on' || $do === 'off') {
                if ($do === 'on' && $was !== null && $was <= 0) {
                    $flash = ['err', 'Add stock for ' . $name . ' first. Its count is zero.'];
                } else {
                    fs_stock_available($vid, $do === 'on');
                    $done = $do === 'on' ? 'Marked in stock. Customers can order it.' : 'Marked out of stock. Customers cannot order it.';
                    fs_audit('veg.toggle', $name, $done);
                }
            }

            if ($done !== null) {
                $find->execute([$vid]);
                $now = $find->fetch();
                if (!in_array($do, ['on', 'off'], true) && $now && !(int)$now['is_available'] && (float)$now['stock_qty'] > 0) {
                    $done .= ' It is still marked out of stock, so customers cannot order it.';
                }
                $flash = ['ok', $name . ': ' . $done];
            }
        }
    } catch (Throwable $e) {
        error_log('[FreshSupply] inventory change failed: ' . $e->getMessage());
    }
    $_SESSION['inv_flash'] = $flash;
    $_SESSION['inv_open'] = $vid;   // the one just changed stays open
    header('Location: ' . $self . '#v-' . rawurlencode($vid));
    exit;
}
$flash = $_SESSION['inv_flash'] ?? null; unset($_SESSION['inv_flash']);
$open  = (string)($_SESSION['inv_open'] ?? ''); unset($_SESSION['inv_open']);

$default = fs_low_stock_default();
$rows = []; $history = []; $dbError = false;
$counts = ['all' => 0, 'in' => 0, 'low' => 0, 'out' => 0, 'uncounted' => 0];
try {
    foreach (db()->query('SELECT veg_id, name, unit, stock_qty, low_stock_at, stock_off, is_available FROM vegetables ORDER BY sort_order ASC, id ASC')->fetchAll() as $v) {
        $v['state'] = fs_stock_state($v, $default);
        $v['uncounted'] = $v['stock_qty'] === null;
        $counts['all']++;
        $counts[$v['state'] === 'ok' ? 'in' : $v['state']]++;
        if ($v['uncounted']) $counts['uncounted']++;
        $rows[] = $v;
    }
    // what needs attention first
    $rank = ['out' => 0, 'low' => 1, 'ok' => 2];
    usort($rows, fn($a, $b) => $rank[$a['state']] <=> $rank[$b['state']]);
    if ($filter !== 'all') {
        $rows = array_values(array_filter($rows, fn($v) => $filter === 'uncounted' ? $v['uncounted'] : $v['state'] === ($filter === 'in' ? 'ok' : $filter)));
    }
    fs_ensure_audit();
    $history = db()->query("SELECT actor, target, detail, created_at FROM audit_log WHERE action LIKE 'stock.%' OR action = 'veg.toggle' ORDER BY id DESC LIMIT 20")->fetchAll();
} catch (Throwable $e) {
    error_log('[FreshSupply] inventory list failed: ' . $e->getMessage());
    $dbError = true;
}
$tabs = ['all' => 'All', 'in' => 'In stock', 'low' => 'Low', 'out' => 'Out of stock', 'uncounted' => 'Not counted'];
?><?php adminHead('Inventory'); ?>
<?php adminThemeInit(); ?>
<?php adminChrome('inventory', 'Stock', $admin, null); ?>
<div class="app-content">
  <?php adminHelp('inventory'); ?>
<div class="card">
  <h2>Inventory <span style="font-weight:600;color:var(--fs-ink-3);font-size:14px;">(<?= (int)$counts['all'] ?> vegetables)</span></h2>
  <?php if ($flash): ?><div class="app-alert app-alert-<?= $flash[0] === 'ok' ? 'success' : 'error' ?>" role="<?= $flash[0] === 'ok' ? 'status' : 'alert' ?>"><?= $h($flash[1]) ?></div><?php endif; ?>
  <?php if ($dbError): ?><div class="app-alert app-alert-error" role="alert">The stock list could not be loaded. Please try again.</div><?php endif; ?>
  <p class="inv-note">Orders take stock off by themselves, and cancelled orders give it back. A vegetable is Low at or below its minimum. The shop default minimum is <?= $h(rtrim(rtrim(number_format($default, 2, '.', ''), '0'), '.')) ?> (<a href="settings.php">change</a>).</p>
  <nav class="inv-tabs" aria-label="Filter by stock">
    <?php foreach ($tabs as $key => $label): ?>
    <a href="inventory.php<?= $key === 'all' ? '' : '?show=' . $key ?>" class="<?= $filter === $key ? 'on' : '' ?>"<?= $filter === $key ? ' aria-current="page"' : '' ?>><?= $h($label) ?> <b><?= (int)$counts[$key] ?></b></a>
    <?php endforeach; ?>
  </nav>
  <input type="search" class="inv-search" id="invSearch" placeholder="Search vegetables" aria-label="Search vegetables" autocomplete="off">
  <?php if (!$rows && !$dbError): ?>
    <div class="inv-empty"><?= $filter === 'all' ? 'No vegetables yet.' : 'Nothing here right now.' ?></div>
  <?php else: ?>
  <ul class="inv-list">
    <?php foreach ($rows as $v):
        $unit = (string)$v['unit'];
        $short = strcasecmp($unit, 'Kg') === 0 ? 'kg' : (strcasecmp($unit, 'Piece') === 0 ? 'pc' : strtolower($unit));
        $qty = $v['stock_qty'] === null ? null : (float)$v['stock_qty'];
        $min = $v['low_stock_at'] === null ? '' : rtrim(rtrim(number_format((float)$v['low_stock_at'], 2, '.', ''), '0'), '.');
        $offByHand = !(int)$v['is_available'] && !(int)$v['stock_off'];
        $label = ['out' => 'Out of stock', 'low' => 'Low', 'ok' => 'In stock'][$v['state']];
        $key = (string)$v['veg_id'];
    ?>
    <li class="inv <?= $v['state'] ?>" id="v-<?= $h($key) ?>" data-name="<?= $h(mb_strtolower((string)$v['name'])) ?>">
      <details class="inv-more"<?= $open === $key ? ' open' : '' ?>>
      <summary class="inv-head">
        <span class="inv-name"><?= $h($v['name']) ?></span>
        <span class="pill <?= $v['state'] ?>"><?= $label ?></span>
        <span class="inv-qty<?= $qty === null ? ' none' : '' ?>"><?= $qty === null ? 'Not counted' : $h(fs_stock_text($qty, $unit)) ?></span>
      </summary>
      <div class="inv-body">
      <div class="inv-sub">
        <?php if ($offByHand): ?>Marked out of stock by you.<?php elseif ($qty === null): ?>No count, so orders are not limited.<?php else: ?>Minimum <?= $h(fs_stock_text($v['low_stock_at'] === null ? $default : (float)$v['low_stock_at'], $unit)) ?><?= $v['low_stock_at'] === null ? ' (shop default)' : '' ?>.<?php endif; ?>
      </div>
      <form method="post" action="<?= $h($self) ?>" class="inv-change">
        <input type="hidden" name="id" value="<?= $h($key) ?>">
        <input type="number" class="amount" name="amount" min="0" max="100000" step="0.01" inputmode="decimal" placeholder="Quantity (<?= $h($short) ?>)" aria-label="Quantity of <?= $h($v['name']) ?> in <?= $h($short) ?>" required>
        <button type="submit" name="do" value="add" class="btn-green">Add</button>
        <button type="submit" name="do" value="remove" class="btn-outline" title="Spoiled, damaged or sold outside the website">Remove</button>
        <button type="submit" name="do" value="count" class="btn-outline" title="You counted the stock: this is the new total">Set total</button>
      </form>
      <form method="post" action="<?= $h($self) ?>" class="inv-extra">
        <input type="hidden" name="id" value="<?= $h($key) ?>">
        <span style="display:flex;align-items:center;gap:8px">
          <label for="min-<?= $h($key) ?>">Minimum</label>
          <input type="number" class="min" id="min-<?= $h($key) ?>" name="amount" min="0" max="100000" step="0.01" inputmode="decimal" value="<?= $h($min) ?>" placeholder="<?= $h(rtrim(rtrim(number_format($default, 2, '.', ''), '0'), '.')) ?>">
          <button type="submit" name="do" value="min" class="btn-outline">Save</button>
        </span>
        <span style="display:flex;gap:8px;flex-wrap:wrap">
          <?php if ($qty !== null): ?><button type="submit" name="do" value="uncount" class="btn-outline" formnovalidate>Stop counting</button><?php endif; ?>
          <?php if ((int)$v['is_available']): ?><button type="submit" name="do" value="off" class="btn-outline" formnovalidate>Mark out of stock</button>
          <?php elseif ($qty === null || $qty > 0): ?><button type="submit" name="do" value="on" class="btn-green" formnovalidate>Mark in stock</button><?php endif; ?>
        </span>
      </form>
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
