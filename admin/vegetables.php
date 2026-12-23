<?php
/**
 * FreshSupply Admin: Vegetables. One screen for prices, stock and the catalogue.
 *
 * On the list: the price and one switch (selling or sold out). Under a vegetable's name: an optional limit by
 * quantity (orders take from it and cancelled orders give it back, includes/stock.php), its details, photo and delete.
 * "Arrange" sets the order customers see in the shop. Above the list: what to buy for today and tomorrow.
 * Price controls need the "prices" access, quantity controls need "stock".
 *
 * Stock changes are ordinary form posts to this page. assets/js/admin-veg.js sends them without reloading.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/audit.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/stock.php';
require_once BASEPATH . '/includes/veg_limits.php';
require_once BASEPATH . '/includes/order_events.php';   // fs_local_time
require_once BASEPATH . '/includes/format.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('vegetables');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
fs_ensure_stock_columns();
fs_ensure_veg_limit_column();
$canPrice = adminCan('prices');
$canStock = adminCan('stock');

$filter = in_array($_GET['show'] ?? '', ['low', 'out'], true) ? (string)$_GET['show'] : 'all';
$self   = 'vegetables.php' . ($filter === 'all' ? '' : '?show=' . $filter);

// One stock change to one vegetable. The security token is checked for every POST in bootstrap.php.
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
        if ($v && !$canStock && !in_array($do, ['on', 'off'], true)) {
            $flash = ['err', 'Your sign-in does not include stock quantities.'];
        } elseif ($v) {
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
        error_log('[FreshSupply] stock change failed: ' . $e->getMessage());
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
$all = []; $history = []; $dbError = false;
$counts = ['all' => 0, 'out' => 0, 'low' => 0];
try {
    foreach (db()->query('SELECT * FROM vegetables ORDER BY sort_order ASC, id ASC')->fetchAll() as $v) {
        $v['state'] = fs_stock_state($v, $default);
        $counts['all']++;
        if ($v['state'] !== 'ok') $counts[$v['state']]++;
        $all[] = $v;
    }
    fs_ensure_audit();
    $history = db()->query("SELECT actor, target, detail, created_at FROM audit_log WHERE action LIKE 'stock.%' OR action IN ('veg.toggle','veg.update','veg.add','veg.delete') ORDER BY id DESC LIMIT 20")->fetchAll();
} catch (Throwable $e) {
    error_log('[FreshSupply] vegetable list failed: ' . $e->getMessage());
    $dbError = true;
}
$rows = $filter === 'all' ? $all : array_values(array_filter($all, fn($v) => $v['state'] === $filter));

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
$tabs  = ['all' => 'All', 'out' => 'Sold out', 'low' => 'Running low'];
$units = ['Kg', 'Bunch', 'Piece', 'Gram', 'Dozen', '250g'];

/** Same photo rule as the shop: the saved picture, else the one that ships with the site, else a letter tile. */
function vegAdminPhoto(array $v): string {
    $src = (string)($v['image_url'] ?? '');
    if ($src !== '' && stripos($src, 'placeholder') === false) return preg_match('#^(https?:|data:|/|\.\./)#i', $src) ? $src : '../' . $src;
    $first = preg_split('/[^a-z]+/', strtolower((string)$v['name']))[0] ?? '';
    return in_array($first, ['cabbage', 'capsicum', 'carrot', 'cauliflower', 'onion', 'potato', 'spinach', 'tomato'], true) ? '../assets/images/vegetables/' . $first . '.jpg' : '';
}
function vegAdminThumb(array $v): string {
    $src = vegAdminPhoto($v);
    $letter = htmlspecialchars(mb_strtoupper(mb_substr(trim((string)$v['name']), 0, 1)), ENT_QUOTES, 'UTF-8');
    return '<span class="veg-thumb' . ($src ? '' : ' no-photo') . '">'
        . ($src ? '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" alt="" loading="lazy" onerror="this.parentElement.classList.add(\'no-photo\');this.remove()">' : '')
        . '<span class="veg-thumb-initial" aria-hidden="true">' . $letter . '</span></span>';
}
?><?php adminHead('Vegetables'); ?>
<?php adminThemeInit(); ?>
<?php adminChrome('vegetables', 'Vegetables', $admin, null); ?>
<div class="app-content vg<?= $canPrice ? '' : ' no-price' ?>" id="vg">
  <?php adminHelp('vegetables'); ?>
  <div class="veg-head">
    <h2>Vegetables <span class="order-count">(<?= (int)$counts['all'] ?>)</span></h2>
    <?php if ($canPrice): ?>
    <div class="vg-head-acts">
      <button type="button" class="btn-outline" id="arrangeBtn" aria-pressed="false">Arrange</button>
      <button type="button" class="btn-green" id="addBtn" aria-expanded="false" aria-controls="addVegForm">Add</button>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($canPrice): ?>
  <div id="addVegForm" hidden>
    <h3>Add a vegetable</h3>
    <div class="add-grid">
      <div><label for="newVegName">Name</label><input type="text" id="newVegName" placeholder="e.g. Drumstick"></div>
      <div><label for="newVegPrice">Price (&#8377;)</label><input type="number" id="newVegPrice" inputmode="decimal" placeholder="0" min="0" step="0.5"></div>
      <div><label for="newVegUnit">Unit</label><select id="newVegUnit"><?php foreach ($units as $u): ?><option value="<?= $u ?>"><?= $u ?></option><?php endforeach; ?></select></div>
      <div><label for="newVegMax">Max per order</label><input type="number" id="newVegMax" value="10" min="1" max="<?= fs_unit_ceiling((string)reset($units)) ?>" step="1" title="The most a customer can order of this vegetable in one order"></div>
      <div class="full-width">
        <label for="newVegFile">Photo</label>
        <div class="vg-photo-pick">
          <span class="veg-thumb no-photo" id="newVegPreview"><span class="veg-thumb-initial" aria-hidden="true">+</span></span>
          <label class="btn-outline vt-upload"><input type="file" accept="image/jpeg,image/png,image/webp" id="newVegFile" hidden><?= adminIcon('camera', 16) ?> Choose photo</label>
          <span id="newVegFileName">JPG, PNG or WebP</span>
        </div>
      </div>
      <div class="full-width"><label for="newVegImageUrl">Or paste an image link (optional)</label><input type="text" id="newVegImageUrl" placeholder="https://..."></div>
    </div>
    <div class="add-actions">
      <button type="button" id="addVegBtn" class="btn-green">Add vegetable</button>
      <span id="addVegMsg" class="vt-msg" role="status"></span>
    </div>
  </div>
  <?php endif; ?>

  <div id="vgMain">
    <div id="vgTop">
      <?php if ($flash): ?><div class="app-alert app-alert-<?= $flash[0] === 'ok' ? 'success' : 'error' ?>" id="invFlash" role="<?= $flash[0] === 'ok' ? 'status' : 'alert' ?>"><?= $h($flash[1]) ?></div><?php endif; ?>
      <?php if ($dbError): ?><div class="app-alert app-alert-error" role="alert">The list could not be loaded. Please try again.</div><?php endif; ?>
      <?php foreach (['tomorrow', 'today'] as $when):
          $list = $buy[$when]['items'];
          if ($when === 'today' && !$list) continue; ?>
      <details class="inv-buy" id="buy-<?= $when ?>">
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
        <a href="vegetables.php<?= $key === 'all' ? '' : '?show=' . $key ?>" class="<?= $filter === $key ? 'on' : '' ?>"<?= $filter === $key ? ' aria-current="page"' : '' ?>><?= $h($label) ?> <b><?= (int)$counts[$key] ?></b></a>
        <?php endforeach; ?>
      </nav>
    </div>
    <input type="search" class="inv-search" id="vegSearch" placeholder="Search vegetables" aria-label="Search vegetables" autocomplete="off">

    <div id="vgList">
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
          $id = (int)$v['id'];
          $max = (int)($v['max_qty'] ?? 0) > 0 ? fs_order_limit($v) : FS_DEFAULT_MAX_QTY;
      ?>
      <li class="inv <?= $v['state'] ?>" id="v-<?= $h($key) ?>" data-id="<?= $id ?>" data-title="<?= $h($v['name']) ?>" data-name="<?= $h(mb_strtolower((string)$v['name'])) ?>" data-price="<?= $h($plain($v['price'])) ?>">
        <details class="inv-more"<?= $open === $key ? ' open' : '' ?>>
          <summary class="inv-head">
            <?= vegAdminThumb($v) ?>
            <span class="inv-main">
              <span class="inv-name"><?= $h($v['name']) ?></span>
              <span class="inv-line"><em class="<?= $v['state'] ?>"><?= $word ?></em><?= $qty === null ? '' : ' &middot; ' . $h(fs_stock_text($qty, $unit)) . ' left' ?></span>
            </span>
          </summary>
          <div class="inv-body">
          <?php if ($canStock): ?>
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
          <?php endif; ?>
          <?php if ($canPrice): ?>
            <div class="inv-edit">
              <div class="veg-card-field"><label for="vname-<?= $id ?>">Name</label><input type="text" id="vname-<?= $id ?>" value="<?= $h($v['name']) ?>"></div>
              <div class="veg-card-two">
                <div class="veg-card-field"><label for="vunit-<?= $id ?>">Unit</label><select id="vunit-<?= $id ?>"><?php foreach ($units as $u): ?><option value="<?= $u ?>"<?= $u === $unit ? ' selected' : '' ?>><?= $u ?></option><?php endforeach; ?></select></div>
                <div class="veg-card-field"><label for="vmax-<?= $id ?>">Max per order</label><input type="number" id="vmax-<?= $id ?>" value="<?= $max ?>" min="1" max="<?= fs_unit_ceiling((string)$unit) ?>" step="1"></div>
              </div>
              <div class="veg-card-field"><label for="vimg-<?= $id ?>">Photo link</label>
                <div class="vt-img">
                  <input type="text" id="vimg-<?= $id ?>" value="<?= $h($v['image_url'] ?? '') ?>" placeholder="Image URL">
                  <label class="btn-outline vt-upload"><input type="file" accept="image/*" data-upload hidden><?= adminIcon('camera', 16) ?> Upload</label>
                </div>
              </div>
              <div class="veg-card-actions">
                <button type="button" class="btn-green" data-act="details">Save details</button>
                <button type="button" class="btn-outline btn-icon" data-act="delete" aria-label="Delete <?= $h($v['name']) ?>" title="Delete"><?= adminIcon('trash', 16) ?></button>
              </div>
            </div>
          <?php endif; ?>
          </div>
        </details>
        <?php if ($canPrice): ?>
        <form class="inv-price" data-price-form novalidate>
          <label>&#8377;<input type="number" inputmode="decimal" class="price" value="<?= $h($plain($v['price'])) ?>" min="0" step="0.5" enterkeyhint="done" aria-label="Price of <?= $h($v['name']) ?> per <?= $h($unit) ?>"></label>
          <small>per <?= $h($short) ?></small>
          <button type="submit" class="btn-green">Save</button>
        </form>
        <?php endif; ?>
        <form method="post" action="<?= $h($self) ?>" class="inv-switch">
          <input type="hidden" name="id" value="<?= $h($key) ?>">
          <button type="submit" name="do" value="<?= $selling ? 'off' : 'on' ?>" role="switch" aria-checked="<?= $selling ? 'true' : 'false' ?>" aria-label="Sell <?= $h($v['name']) ?>"><span></span></button>
        </form>
      </li>
      <?php endforeach; ?>
    </ul>
    <div class="inv-empty" id="vgNone" hidden>No vegetable matches that.</div>
    <?php endif; ?>
    </div>

    <div id="vgHistory">
    <?php if ($history): ?>
    <details class="inv-history">
      <summary>Recent changes</summary>
      <ul>
        <?php foreach ($history as $r): ?>
        <li><strong><?= $h($r['target']) ?>:</strong> <?= $h($r['detail']) ?><span><?= $h(date('j M Y, g:i A', strtotime(fs_local_time((string)$r['created_at'])))) ?> &middot; <?= $h($r['actor']) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </details>
    <?php endif; ?>
    </div>
  </div>

  <?php if ($canPrice): ?>
  <section id="arrange" hidden aria-label="Arrange the shop order">
    <p class="arr-help">Customers see the vegetables in this order. Hold one and move it up or down.</p>
    <ol class="arr-list" id="arrList">
      <?php foreach ($all as $v): ?>
      <li data-id="<?= (int)$v['id'] ?>">
        <?= vegAdminThumb($v) ?>
        <span class="arr-name"><?= $h($v['name']) ?></span>
        <button type="button" class="arr-step" data-step="-1" aria-label="Move <?= $h($v['name']) ?> up"></button>
        <button type="button" class="arr-step down" data-step="1" aria-label="Move <?= $h($v['name']) ?> down"></button>
        <span class="arr-grip" aria-hidden="true"></span>
      </li>
      <?php endforeach; ?>
    </ol>
  </section>
  <?php endif; ?>
</div>
<?php adminThemeScript(); ?>
<script src="<?= $h(assetUrl('assets/js/admin-veg.js', true)) ?>" defer></script>
</body></html>
