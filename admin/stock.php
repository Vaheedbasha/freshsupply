<?php
/**
 * FreshSupply Admin: Stock. The stock book: what was bought and at what price, what was thrown away, and what
 * was counted. Quantities need the "stock" access; buying and selling prices need "prices" as well.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/audit.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/format.php';
require_once BASEPATH . '/includes/order_events.php';   // fs_local_time
require_once BASEPATH . '/includes/costing.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('stock');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$canPrice = adminCan('prices');
fs_ensure_costing();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $num = function (string $k): ?float { $v = trim((string)($_POST[$k] ?? '')); return is_numeric($v) ? (float)$v : null; };
    $vid = (string)($_POST['id'] ?? '');
    $kind = (string)($_POST['kind'] ?? '');
    if (($_POST['do'] ?? '') === 'undo') {
        [$ok, $msg] = fs_stock_undo((int)($_POST['entry'] ?? 0));
    } elseif (!$canPrice && $kind === 'bought') {
        [$ok, $msg] = [false, 'Your sign-in does not include prices.'];
    } else {
        [$ok, $msg] = fs_stock_record($vid, $kind, $num('qty'), $canPrice ? $num('cost') : null, $canPrice ? $num('price') : null,
                                      !empty($_POST['limit']), (string)($_POST['note'] ?? ''), (string)($admin['username'] ?? ''));
    }
    // the message starts with the vegetable's name, which is what the history lists the change under
    if ($ok) { [$who, $what] = array_pad(explode(': ', $msg, 2), 2, ''); fs_audit(($_POST['do'] ?? '') === 'undo' ? 'stock.undo' : 'stock.' . $kind, $who, ucfirst($what)); }
    $_SESSION['stock_flash'] = [$ok ? 'ok' : 'err', $msg];
    if (!$ok && ($_POST['do'] ?? '') !== 'undo') $_SESSION['stock_typed'] = array_intersect_key($_POST, array_flip(['id', 'kind', 'qty', 'cost', 'price', 'note']));
    header('Location: stock.php');
    exit;
}
$flash = $_SESSION['stock_flash'] ?? null; unset($_SESSION['stock_flash']);
$typed = $_SESSION['stock_typed'] ?? []; unset($_SESSION['stock_typed']);

$costs = fs_cost_map();
$vegs = db()->query('SELECT veg_id, name, unit, price, stock_qty FROM vegetables ORDER BY sort_order ASC, id ASC')->fetchAll();
$worth = 0.0; $sellsFor = 0.0; $unpriced = 0;
foreach ($vegs as $v) {
    if (!isset($costs[$v['veg_id']])) { $unpriced++; continue; }
    if ($v['stock_qty'] !== null) { $worth += (float)$v['stock_qty'] * $costs[$v['veg_id']]; $sellsFor += (float)$v['stock_qty'] * (float)$v['price']; }
}
$entries = db()->query('SELECT * FROM stock_entries WHERE undone = 0 ORDER BY id DESC LIMIT 40')->fetchAll();
$newest = [];
foreach (db()->query('SELECT MAX(id) AS id FROM stock_entries WHERE undone = 0 GROUP BY veg_id')->fetchAll() as $r) $newest[(int)$r['id']] = true;

// the Vegetables page links here with the vegetable (and sometimes the kind of entry) already chosen
$pick = (string)($typed['id'] ?? $_GET['veg'] ?? '');
$kindNow = (string)($typed['kind'] ?? $_GET['kind'] ?? '');
if (!in_array($kindNow, FS_STOCK_KINDS, true) || ($kindNow === 'bought' && !$canPrice)) $kindNow = $canPrice ? 'bought' : 'wasted';
$money = fn($n) => '&#8377;' . $h(fs_plain($n));
?><?php adminHead('Stock'); ?>
<?php adminThemeInit(); ?>
<?php adminChrome('stock', 'Stock', $admin, null); ?>
<div class="app-content stock-book">
  <?php adminHelp('stock'); ?>
  <?php if ($flash): ?><div class="st-flash <?= $flash[0] === 'ok' ? 'ok' : 'bad' ?>" role="<?= $flash[0] === 'ok' ? 'status' : 'alert' ?>"><?= $h($flash[1]) ?></div><?php endif; ?>

  <form class="card st-form" method="post" action="stock.php" id="stForm">
    <h2>New entry</h2>
    <div class="st-kinds" role="radiogroup" aria-label="What happened">
      <?php foreach (['bought' => 'Bought', 'wasted' => 'Wasted', 'counted' => 'Counted'] as $k => $label): if ($k === 'bought' && !$canPrice) continue; ?>
      <label><input type="radio" name="kind" value="<?= $k ?>"<?= $kindNow === $k ? ' checked' : '' ?>><span><?= $label ?></span></label>
      <?php endforeach; ?>
    </div>
    <div class="st-grid">
      <label class="st-wide">Vegetable
        <select name="id" id="stVeg" required>
          <option value="">Choose…</option>
          <?php foreach ($vegs as $v): ?>
          <option value="<?= $h($v['veg_id']) ?>"<?= $pick === $v['veg_id'] ? ' selected' : '' ?> data-unit="<?= $h(strtolower($v['unit'])) ?>" data-price="<?= $h(fs_plain($v['price'])) ?>" data-cost="<?= isset($costs[$v['veg_id']]) ? $h(fs_plain($costs[$v['veg_id']])) : '' ?>" data-stock="<?= $v['stock_qty'] === null ? '' : $h(fs_plain($v['stock_qty'])) ?>"><?= $h($v['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><span id="stQtyLabel">Quantity</span>
        <input type="number" name="qty" id="stQty" min="0" step="0.25" inputmode="decimal" required value="<?= $h($typed['qty'] ?? '') ?>">
      </label>
      <?php if ($canPrice): ?>
      <label class="st-money"><span id="stCostLabel">Buying price</span>
        <input type="number" name="cost" id="stCost" min="0" step="0.01" inputmode="decimal" value="<?= $h($typed['cost'] ?? '') ?>">
      </label>
      <label class="st-money">Selling price
        <input type="number" name="price" id="stPrice" min="0.01" step="0.01" inputmode="decimal" value="<?= $h($typed['price'] ?? '') ?>">
      </label>
      <?php endif; ?>
      <label class="st-wide">Note
        <input type="text" name="note" maxlength="200" placeholder="Supplier, or why it was thrown away" value="<?= $h($typed['note'] ?? '') ?>">
      </label>
    </div>
    <p class="st-hint" id="stHint" aria-live="polite"></p>
    <label class="st-check" id="stLimit" hidden><input type="checkbox" name="limit" value="1" checked> Stop orders when this stock runs out</label>
    <button type="submit" class="btn-green st-save">Save</button>
  </form>

  <?php if ($canPrice): ?>
  <div class="rp-kpis st-kpis">
    <div class="rp-k"><b><?= $money(round($worth, 2)) ?></b><span>Stock, at buying price</span></div>
    <div class="rp-k"><b><?= $money(round($sellsFor, 2)) ?></b><span>Same stock, at selling price</span></div>
    <div class="rp-k"><b><?= $money(round($sellsFor - $worth, 2)) ?></b><span>Profit if it all sells</span></div>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2>Vegetables</h2>
    <?php if ($canPrice && $unpriced): ?><p class="st-note"><?= (int)$unpriced ?> have no buying price yet, so their sales are left out of profit.</p><?php endif; ?>
    <ul class="st-list">
      <?php foreach ($vegs as $v): $cost = $costs[$v['veg_id']] ?? null; $price = (float)$v['price']; ?>
      <li><button type="button" data-pick="<?= $h($v['veg_id']) ?>">
        <span class="st-name"><b><?= $h($v['name']) ?></b><small><?= $v['stock_qty'] === null ? 'Not counted' : $h(fs_stock_text($v['stock_qty'], $v['unit'])) . ' in stock' ?></small></span>
        <?php if ($canPrice): ?>
        <span class="st-prices"><b><?= $cost === null ? '&ndash;' : $money($cost) ?> &rarr; <?= $money($price) ?></b>
          <?php if ($cost !== null): $m = $price > 0 ? round(($price - $cost) / $price * 100) : 0; ?><small class="<?= $price < $cost ? 'bad' : 'good' ?>"><?= $price < $cost ? 'Below cost' : $m . '% margin' ?></small><?php else: ?><small>No buying price</small><?php endif; ?></span>
        <?php endif; ?>
      </button></li>
      <?php endforeach; ?>
    </ul>
  </div>

  <div class="card">
    <h2>History</h2>
    <?php if (!$entries): ?><p class="st-note">Nothing yet. Start with what you have now: choose "Counted", type the quantity and what it cost you.</p><?php else: ?>
    <ul class="st-history">
      <?php foreach ($entries as $e):
          $qty = fs_stock_text($e['qty'], $e['unit']);
          $rate = $canPrice && $e['unit_cost'] !== null ? ' at ' . $money($e['unit_cost']) : '';
          if ($e['kind'] === 'bought') $what = 'Bought ' . $h($qty) . $rate;
          elseif ($e['kind'] === 'wasted') $what = 'Wasted ' . $h($qty) . ($canPrice && (float)$e['loss'] > 0 ? ', ' . $money($e['loss']) . ' lost' : '');
          elseif ((int)$e['opening']) $what = 'Opening stock ' . $h($qty) . $rate;
          else $what = 'Counted ' . $h($qty) . ($canPrice && (float)$e['loss'] != 0 ? ', ' . $money(abs((float)$e['loss'])) . ((float)$e['loss'] > 0 ? ' short' : ' extra') : ''); ?>
      <li>
        <span class="st-name"><b><?= $h($e['veg_name']) ?></b><span><?= $what ?><?= $canPrice && $e['new_price'] !== null ? '. Selling at ' . $money($e['new_price']) : '' ?></span>
          <small><?= $h(date('j M, g:i a', strtotime(fs_local_time((string)$e['created_at'])))) ?> &middot; <?= $h($e['actor']) ?><?= $e['note'] !== '' ? ' &middot; ' . $h($e['note']) : '' ?></small></span>
        <?php if (isset($newest[(int)$e['id']]) && ($canPrice || $e['kind'] !== 'bought')): ?>
        <form method="post" action="stock.php" data-confirm="Undo this entry for <?= $h($e['veg_name']) ?>?" data-confirm-ok="Undo">
          <input type="hidden" name="do" value="undo"><input type="hidden" name="entry" value="<?= (int)$e['id'] ?>"><input type="hidden" name="id" value="<?= $h($e['veg_id']) ?>">
          <button type="submit" class="btn-outline">Undo</button>
        </form>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
</div>
<script src="<?= $h(assetUrl('assets/js/admin-stock.js', true)) ?>"></script>
<?php adminThemeScript(); ?>
</body></html>
