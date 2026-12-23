<?php
/**
 * FreshSupply Admin: Phone order.
 * Staff take an order for a caller with their own admin sign-in: no customer account or shop sign-in is used.
 * The order goes through api/place-order.php, so prices, stock, areas and slots follow the same rules as the shop.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/areas.php';
require_once BASEPATH . '/includes/offers.php';
require_once BASEPATH . '/includes/stock.php';
require_once BASEPATH . '/includes/veg_limits.php';
require_once BASEPATH . '/includes/format.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('orders');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

// Who called before: fills in the name, address and area from their latest order.
if (isset($_GET['lookup'])) {
    header('Content-Type: application/json');
    $digits = substr(preg_replace('/\D/', '', (string)$_GET['lookup']), -10);
    $out = ['found' => false];
    if (strlen($digits) === 10) {
        try {
            fs_ensure_order_area_columns();
            $q = db()->prepare("SELECT hotel_name, delivery_address, delivery_area, items_text, created_at FROM orders WHERE REPLACE(REPLACE(REPLACE(contact,' ',''),'-',''),'+','') LIKE ? ORDER BY created_at DESC LIMIT 1");
            $q->execute(['%' . $digits]);
            if ($o = $q->fetch()) {
                $out = ['found' => true, 'name' => (string)$o['hotel_name'], 'address' => (string)$o['delivery_address'], 'area' => (string)$o['delivery_area'],
                        'last' => date('d M', strtotime((string)$o['created_at'])) . ': ' . $o['items_text']];
            }
        } catch (Throwable $e) { error_log('[FreshSupply] caller lookup failed: ' . $e->getMessage()); }
    }
    echo json_encode($out);
    exit;
}

$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
fs_ensure_stock_columns();
fs_ensure_veg_limit_column();

$now = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
$lastOrder = fs_last_order_time();
$todayClosed = $now->format('H:i') > $lastOrder;
$days = [];
for ($i = 0; $i < 7; $i++) {
    $d = (clone $now)->modify("+$i day");
    $days[$d->format('Y-m-d')] = ($i === 0 ? 'Today' : ($i === 1 ? 'Tomorrow' : $d->format('l'))) . ', ' . $d->format('d M');
}
$firstDay = array_keys($days)[$todayClosed ? 1 : 0];

$vegs = [];
try {
    $offers = fs_offer_price_map();
    foreach (db()->query('SELECT * FROM vegetables WHERE is_available = 1 ORDER BY sort_order ASC, id ASC')->fetchAll() as $v) {
        $price = (float)$v['price'];
        if (isset($offers[$v['veg_id']])) $price = min($price, (float)$offers[$v['veg_id']]['price']);
        $max = max(1, (int)($v['max_qty'] ?? FS_DEFAULT_MAX_QTY));
        $left = $v['stock_qty'] === null ? null : (float)$v['stock_qty'];
        if ($left !== null) $max = min($max, $left);
        $choices = strcasecmp((string)$v['unit'], 'Kg') === 0 ? [0.25, 0.5, 0.75] : [];
        for ($n = 1; $n <= $max; $n++) $choices[] = $n;
        $choices = array_filter($choices, fn($c) => $c <= $max);
        if ($choices) $vegs[] = ['id' => (int)$v['id'], 'name' => (string)$v['name'], 'unit' => (string)$v['unit'], 'price' => $price, 'left' => $left, 'choices' => $choices];
    }
} catch (Throwable $e) { error_log('[FreshSupply] phone order list failed: ' . $e->getMessage()); }

$fee  = (float)getTransportFee();
$free = (float)getStoreSetting('free_delivery_threshold', '500');
$min  = (int)getMinOrderValue();
$open = isStoreOpen();
?><?php adminHead('Phone order'); ?>
<?php adminThemeInit(); ?>
<?php adminChrome('phone-order', 'Phone order', $admin, null); ?>
<div class="app-content po">
  <?php adminHelp('phone-order'); ?>
  <?php if (!$open): ?><div class="app-alert app-alert-error" role="alert">The shop is closed, so orders cannot be placed. Open it on the Home screen first.</div><?php endif; ?>

  <form id="poForm" data-fee="<?= $h($fee) ?>" data-free="<?= $h($free) ?>" data-min="<?= $min ?>" data-now="<?= $now->format('H:i') ?>" data-today="<?= $now->format('Y-m-d') ?>" novalidate>
    <div class="card">
      <h2>Customer</h2>
      <label for="poPhone">Phone number</label>
      <input type="tel" id="poPhone" inputmode="tel" autocomplete="off" maxlength="20" required>
      <p class="po-last" id="poLast" hidden></p>
      <label for="poName">Name</label>
      <input type="text" id="poName" autocomplete="off" maxlength="100" required>
      <label for="poArea">Area</label>
      <select id="poArea" required><option value="">Choose the area</option><?php foreach (fs_area_list() as $a): ?><option value="<?= $h($a['name']) ?>"><?= $h($a['name']) ?></option><?php endforeach; ?></select>
      <label for="poAddress">Address</label>
      <textarea id="poAddress" rows="2" maxlength="500" required></textarea>
      <div class="po-two">
        <div><label for="poDay">Deliver</label>
          <select id="poDay"><?php foreach ($days as $value => $label): $shut = $todayClosed && $value === $now->format('Y-m-d'); ?><option value="<?= $value ?>"<?= $value === $firstDay ? ' selected' : '' ?><?= $shut ? ' disabled' : '' ?>><?= $h($label . ($shut ? ' (closed)' : '')) ?></option><?php endforeach; ?></select></div>
        <div><label for="poSlot">Time</label>
          <select id="poSlot"><option value="">As soon as possible</option><?php foreach (fs_slot_list() as $s): ?><option value="<?= $h($s['id']) ?>" data-start="<?= $h($s['start']) ?>"><?= $h($s['label']) ?></option><?php endforeach; ?></select></div>
      </div>
    </div>

    <div class="card">
      <h2>Vegetables</h2>
      <input type="search" id="poSearch" placeholder="Search vegetables" aria-label="Search vegetables" autocomplete="off">
      <ul class="po-list">
        <?php foreach ($vegs as $v): ?>
        <li data-name="<?= $h(mb_strtolower($v['name'])) ?>">
          <span class="po-veg"><b><?= $h($v['name']) ?></b><small>&#8377;<?= $h(fs_money($v['price'])) ?> per <?= $h(strtolower($v['unit'])) ?><?= $v['left'] === null ? '' : ' &middot; ' . $h(fs_stock_text($v['left'], $v['unit'])) . ' left' ?></small></span>
          <select class="po-qty" data-id="<?= $v['id'] ?>" data-price="<?= $h($v['price']) ?>" aria-label="Quantity of <?= $h($v['name']) ?>">
            <option value="">-</option>
            <?php foreach ($v['choices'] as $c): ?><option value="<?= $c ?>"><?= $h(fsQtyText($c, $v['unit'])) ?></option><?php endforeach; ?>
          </select>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="card">
      <label for="poNote">Note (optional)</label>
      <input type="text" id="poNote" maxlength="1000" autocomplete="off">
      <label class="po-check"><input type="checkbox" id="poConfirm" checked> Confirm the order now</label>
    </div>

    <div class="po-bar">
      <span id="poTotal">Nothing added yet</span>
      <button type="submit" class="btn-green"<?= $open ? '' : ' disabled' ?>>Place order</button>
    </div>
  </form>

  <div class="card po-done" id="poDone" hidden>
    <h2 id="poDoneTitle">Order placed</h2>
    <p id="poDoneText"></p>
    <div class="po-done-acts">
      <a class="btn-green" id="poOpen" href="orders.php">Open the order</a>
      <a class="btn-outline" href="phone-order.php">Take another</a>
    </div>
  </div>
</div>
<?php adminThemeScript(); ?>
<script>
(function () {
  var form = document.getElementById('poForm');
  var $ = function (id) { return document.getElementById(id); };
  var money = function (n) { return '\u20B9' + (Math.round(n * 100) / 100).toLocaleString('en-IN'); };

  function picked() {
    return Array.prototype.filter.call(form.querySelectorAll('.po-qty'), function (s) { return s.value !== ''; });
  }
  // the same sum the shop makes; the server works it out again when the order is placed
  function total() {
    var lines = picked(), sum = 0;
    lines.forEach(function (s) { sum += Math.round(Number(s.dataset.price) * Number(s.value) * 100) / 100; });
    var fee = sum >= Number(form.dataset.free) ? 0 : Number(form.dataset.fee);
    var text = 'Nothing added yet';
    if (lines.length) {
      text = sum < Number(form.dataset.min) ? money(sum) + ', smallest order is ' + money(Number(form.dataset.min))
        : lines.length + (lines.length === 1 ? ' vegetable, ' : ' vegetables, ') + money(sum + fee) + (fee ? ' with ' + money(fee) + ' delivery' : '');
    }
    $('poTotal').textContent = text;
  }
  // today's times that have already started cannot be picked
  function slots() {
    var today = $('poDay').value === form.dataset.today;
    Array.prototype.forEach.call($('poSlot').options, function (o) {
      o.disabled = !!o.dataset.start && today && o.dataset.start <= form.dataset.now;
    });
    if ($('poSlot').selectedOptions[0].disabled) $('poSlot').value = '';
  }
  form.addEventListener('change', function (e) {
    if (e.target.classList.contains('po-qty')) { e.target.closest('li').classList.toggle('on', e.target.value !== ''); total(); }
    if (e.target.id === 'poDay') slots();
  });
  $('poSearch').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase();
    form.querySelectorAll('.po-list li').forEach(function (li) { li.hidden = li.dataset.name.indexOf(q) === -1; });
  });

  var asked = '';
  $('poPhone').addEventListener('input', function () {
    var digits = this.value.replace(/\D/g, '').slice(-10);
    if (digits.length < 10 || digits === asked) return;
    asked = digits;
    fetch('phone-order.php?lookup=' + digits).then(function (r) { return r.json(); }).then(function (d) {
      var note = $('poLast');
      note.hidden = !d.found;
      if (!d.found) return;
      note.textContent = 'Last order ' + d.last;
      if (!$('poName').value) $('poName').value = d.name;
      if (!$('poAddress').value) $('poAddress').value = d.address;
      if (!$('poArea').value) $('poArea').value = d.area;
    }).catch(function () { asked = ''; });
  });

  function send(url, body) {
    return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).then(function (r) { return r.json(); });
  }
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var missing = [['poPhone', 'the phone number'], ['poName', 'the name'], ['poArea', 'the area'], ['poAddress', 'the address']]
      .filter(function (f) { return !$(f[0]).value.trim(); })[0];
    if (missing) { adminToast('Fill in ' + missing[1] + '.', 'bad'); $(missing[0]).focus(); return; }
    var lines = picked();
    if (!lines.length) { adminToast('Add at least one vegetable.', 'bad'); return; }
    var btn = form.querySelector('.po-bar button'), confirmNow = $('poConfirm').checked;
    btn.disabled = true; btn.classList.add('is-busy');
    var again = function (text) { btn.disabled = false; btn.classList.remove('is-busy'); adminToast(text, 'bad'); };
    send('../api/place-order.php', {
      phone_order: true,
      items: lines.map(function (s) { return { id: Number(s.dataset.id), qty: Number(s.value) }; }),
      customer_name: $('poName').value, customer_phone: $('poPhone').value, delivery_address: $('poAddress').value,
      delivery_area: $('poArea').value, delivery_date: $('poDay').value, delivery_slot: $('poSlot').value,
      instructions: $('poNote').value, payment_method: 'cod'
    }).then(function (d) {
      if (!d.success) { again(d.message || 'The order was not placed.'); return; }
      var finish = function (confirmed) {
        form.hidden = true;
        $('poDoneTitle').textContent = 'Order ' + d.order_id + ' placed';
        $('poDoneText').textContent = money(Number(d.total)) + ' for ' + $('poName').value + (d.eta ? ', arriving about ' + d.eta : '')
          + (confirmed ? '. Confirmed.' : '. Waiting to be confirmed.');
        $('poOpen').href = 'orders.php?search=' + encodeURIComponent(d.order_id);
        $('poDone').hidden = false;
        window.scrollTo(0, 0);
      };
      if (!confirmNow) { finish(false); return; }
      send('../api/admin-orders.php?action=status', { order_id: d.order_id, status: 'confirmed' })
        .then(function (r) { finish(!!r.success); }, function () { finish(false); });
    }).catch(function () { again('Network problem. Check Orders before trying again.'); });
  });
  slots();
})();
</script>
</body></html>
