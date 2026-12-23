<?php
/**
 * FreshSupply Admin: Offers.
 * Add a line such as "Sweet corn ₹12/pc". Live offers slide across a small strip above the
 * vegetables on the shop page. Switch one off to hide it, or delete it. An offer can also stop
 * by itself after a last day. The security token is checked for every POST in bootstrap.php.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/offers.php';
require_once BASEPATH . '/includes/audit.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('offers');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

$flash = function (string $kind, string $msg): void { $_SESSION['offer_flash'] = [$kind, $msg]; };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string)($_POST['do'] ?? '');
    try {
        fs_ensure_offers_table();
        if ($do === 'add') {
            $title = trim((string)preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? '')));
            $priceRaw = trim((string)($_POST['price'] ?? ''));
            $unit = (string)($_POST['unit'] ?? '');
            $ends = trim((string)($_POST['ends_on'] ?? ''));
            $wasRaw = trim((string)($_POST['was_price'] ?? ''));
            $price = null; $was = null;
            if ($priceRaw !== '') {
                if (!is_numeric($priceRaw) || (float)$priceRaw <= 0 || (float)$priceRaw > 100000) throw new InvalidArgumentException('Price must be a number above 0, or left empty.');
                $price = round((float)$priceRaw, 2);
            }
            if ($wasRaw !== '') {
                if ($price === null) throw new InvalidArgumentException('Add the offer price too, or leave the old price empty.');
                if (!is_numeric($wasRaw) || (float)$wasRaw <= $price || (float)$wasRaw > 100000) throw new InvalidArgumentException('The old price must be more than the offer price.');
                $was = round((float)$wasRaw, 2);
            }
            if (mb_strlen($title) < 2 || mb_strlen($title) > 80) throw new InvalidArgumentException('Write the offer, for example "Sweet corn" (2 to 80 letters).');
            $vegId = trim((string)($_POST['veg_id'] ?? ''));
            if ($vegId !== '') {
                $chk = db()->prepare('SELECT name, price, unit FROM vegetables WHERE veg_id = ?'); $chk->execute([$vegId]);
                $linked = $chk->fetch();
                if (!$linked) throw new InvalidArgumentException('Pick a vegetable from the list, or leave it empty.');
            } else { $vegId = null; $linked = null; }
            if (!in_array($unit, FS_OFFER_UNITS, true)) $unit = '';
            if ($price === null) $unit = '';
            if ($linked && $price !== null) {
                // The cart charges this price for the vegetable, so it must make sense for it
                $fit = fs_offer_unit_for_veg_unit((string)$linked['unit']);
                if ($unit === '' && $fit !== '') $unit = $fit;
                $problem = fs_offer_price_problem($price, $unit, $linked);
                if ($problem !== '') throw new InvalidArgumentException('The cart would charge this price for ' . $linked['name'] . ', but ' . $problem . '.');
            }
            $endsOn = null;
            if ($ends !== '') {
                $d = DateTime::createFromFormat('Y-m-d', $ends);
                if (!$d || $d->format('Y-m-d') !== $ends) throw new InvalidArgumentException('The last day is not a valid date.');
                if ($ends < date('Y-m-d')) throw new InvalidArgumentException('The last day is already past.');
                $endsOn = $ends;
            }
            db()->prepare('INSERT INTO offers (title, price, was_price, unit, veg_id, ends_on) VALUES (?, ?, ?, ?, ?, ?)')->execute([$title, $price, $was, $unit, $vegId, $endsOn]);
            fs_audit('offer.add', $title, ($price !== null ? 'At ' . fs_offer_price_text($price) . ($unit !== '' ? '/' . $unit : '') : 'No price') . ($endsOn ? ', until ' . $endsOn : '') . '.');
            $flash('ok', 'Offer added. It shows on the shop page now.');
        } elseif ($do === 'toggle' || $do === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id < 1) throw new InvalidArgumentException('Unknown offer.');
            $tt = db()->prepare('SELECT title FROM offers WHERE id = ?'); $tt->execute([$id]); $offTitle = (string)$tt->fetchColumn();
            if ($do === 'toggle') {
                db()->prepare('UPDATE offers SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
                fs_audit('offer.toggle', $offTitle, 'Switched on or off.');
                $flash('ok', 'Offer updated.');
            } else {
                db()->prepare('DELETE FROM offers WHERE id = ?')->execute([$id]);
                fs_audit('offer.delete', $offTitle, 'Deleted.');
                $flash('ok', 'Offer deleted.');
            }
        }
    } catch (InvalidArgumentException $e) {
        $flash('err', $e->getMessage());
    } catch (Throwable $e) {
        error_log('[FreshSupply] offers failed: ' . $e->getMessage());
        $flash('err', 'That did not work. Please try again.');
    }
    header('Location: offers.php');
    exit;
}
$note = $_SESSION['offer_flash'] ?? null; unset($_SESSION['offer_flash']);

$rows = []; $vegs = []; $dbError = false;
try {
    fs_ensure_offers_table();
    $rows = db()->query('SELECT id, title, price, was_price, unit, veg_id, ends_on, is_active FROM offers ORDER BY id DESC LIMIT 100')->fetchAll();
    $vegs = db()->query('SELECT veg_id, name, price, unit FROM vegetables WHERE is_available = 1 ORDER BY sort_order, name')->fetchAll();
    $vegById = [];
    foreach (db()->query('SELECT veg_id, name, price FROM vegetables')->fetchAll() as $v) $vegById[$v['veg_id']] = $v;
    $vegFull = [];
    foreach (db()->query('SELECT veg_id, name, price, unit FROM vegetables')->fetchAll() as $v) $vegFull[$v['veg_id']] = $v;
    foreach ($rows as &$r) { $v = $vegById[$r['veg_id'] ?? ''] ?? null; $r['veg_name'] = $v['name'] ?? null; $r['veg_price'] = $v['price'] ?? null; $r['problem'] = fs_offer_price_problem($r['price'], (string)$r['unit'], $vegFull[$r['veg_id'] ?? ''] ?? null); }
    unset($r);
} catch (Throwable $e) {
    error_log('[FreshSupply] offers list failed: ' . $e->getMessage());
    $dbError = true;
}
$today = date('Y-m-d');
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>FreshSupply Admin: Offers</title>
  <?= fs_brand_icons() ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/admin-app.css">
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
<style>
.app-content{max-width:760px;margin:0 auto}
.off-help{margin:0 0 14px;color:var(--fs-ink-2);font-size:14px;line-height:1.5}
.off-form{display:grid;gap:12px;grid-template-columns:1fr 1fr}
.off-form .full{grid-column:1/-1}
.off-form label{display:block;font-size:13px;font-weight:700;color:var(--fs-ink-2);margin-bottom:4px}
.off-form input,.off-form select{width:100%;min-height:44px;padding:0 12px;font-size:16px;border:1px solid var(--fs-line-strong);border-radius:var(--fs-r-ctl);background:var(--fs-surface);color:var(--fs-ink)}
.off-form .hint{font-size:12px;color:var(--fs-ink-3);margin-top:4px}
.off-form button{min-height:46px;font-weight:800}
.off-prev{margin:14px 0 0;padding:12px 14px;border-radius:var(--fs-r-card);background:var(--fs-surface-2);color:var(--fs-ink);font-size:14px}
.off-prev b{color:var(--fs-leaf)}
.off-list{list-style:none;margin:14px 0 0;padding:0;display:grid;gap:10px}
.off{display:flex;align-items:center;gap:12px;padding:12px 14px;background:var(--fs-surface);border:1px solid var(--fs-line);border-radius:var(--fs-r-card)}
.off.is-off{background:var(--fs-surface-2);opacity:.85}
.off-main{flex:1;min-width:0;line-height:1.35}
.off-title{font-weight:800;color:var(--fs-ink);overflow-wrap:anywhere}
.off-title span{color:var(--fs-leaf);margin-left:6px}
.off-meta{font-size:12px;color:var(--fs-ink-3);margin-top:2px}
.pill{display:inline-block;padding:2px 9px;border-radius:var(--fs-r-pill);font-size:11px;font-weight:800;border:1px solid currentColor;white-space:nowrap;margin-left:6px}
.pill.ok{color:var(--st-confirmed-fg);background:var(--st-confirmed-bg)}
.pill.off{color:var(--st-failed-fg);background:var(--st-failed-bg)}
.pill.wait{color:var(--st-pending-fg);background:var(--st-pending-bg)}
.off-acts{display:flex;gap:8px;flex:0 0 auto}
.off-acts form{margin:0}
.off-acts button{min-height:40px;padding:0 14px;font-size:14px;font-weight:700}
.off-empty{margin-top:14px;text-align:center;color:var(--fs-ink-3);padding:24px 16px}
@media (max-width:560px){
  .off-form{grid-template-columns:1fr}
  .off{flex-wrap:wrap}
  .off-acts{width:100%}
  .off-acts form{flex:1}
  .off-acts button{width:100%}
}
</style></head><body>
<?php adminThemeInit(); ?>
<?php adminChrome('offers', 'Offers', $admin, null); ?>
<div class="app-content">
  <?php adminHelp('offers'); ?>
<div class="card">
  <h2>Add an offer</h2>
  <p class="off-help">Customers see live offers in a small strip above the vegetables. Several offers slide across one after another, and a customer can close the strip with the cross.</p>
  <?php if ($note): ?><div class="app-alert app-alert-<?= $note[0] === 'ok' ? 'success' : 'error' ?>" role="<?= $note[0] === 'ok' ? 'status' : 'alert' ?>"><?= $h($note[1]) ?></div><?php endif; ?>
  <?php if ($dbError): ?><div class="app-alert app-alert-error" role="alert">Offers could not be loaded. Please try again.</div><?php endif; ?>
  <form class="off-form" method="post" action="offers.php" autocomplete="off">
    <input type="hidden" name="do" value="add">
    <div class="full">
      <label for="offVeg">Vegetable, optional</label>
      <select id="offVeg" name="veg_id" onchange="offPickVeg(this)">
        <option value="">None (just show the offer)</option>
        <?php foreach ($vegs as $v): ?><option value="<?= $h($v['veg_id']) ?>" data-name="<?= $h($v['name']) ?>" data-price="<?= $h(rtrim(rtrim(number_format((float)$v['price'], 2, '.', ''), '0'), '.')) ?>" data-unit="<?= $h(['kg'=>'kg','piece'=>'pc','bunch'=>'bunch','dozen'=>'dozen'][strtolower($v['unit'])] ?? '') ?>"><?= $h($v['name']) ?> (&#8377;<?= $h(rtrim(rtrim(number_format((float)$v['price'], 2, '.', ''), '0'), '.')) ?>/<?= $h(strtolower($v['unit'])) ?>)</option><?php endforeach; ?>
      </select>
      <div class="hint" id="offVegHint">Pick one and customers get a small + button on the offer that adds it to their cart. If you also give an offer price, the cart and the order charge that price for this vegetable until the last day (it must be below the vegetable's usual price, which stays on the Vegetables page). With no vegetable picked, the offer is only a notice.</div>
    </div>
    <div class="full">
      <label for="offTitle">Offer</label>
      <input id="offTitle" name="title" type="text" maxlength="80" required placeholder="Sweet corn" oninput="offPreview()">
    </div>
    <div>
      <label for="offPrice">Price (&#8377;), optional</label>
      <input id="offPrice" name="price" type="number" inputmode="decimal" min="0.01" max="100000" step="0.01" placeholder="12" oninput="offPreview()">
    </div>
    <div class="full">
      <label for="offWas">Old price (&#8377;), optional</label>
      <input id="offWas" name="was_price" type="number" inputmode="decimal" min="0.01" max="100000" step="0.01" placeholder="15" oninput="offPreview()">
      <div class="hint">Shown struck through with a "Save %" tag, so customers see the saving. Must be more than the offer price.</div>
    </div>
    <div>
      <label for="offUnit">Per</label>
      <select id="offUnit" name="unit" onchange="offPreview()">
        <?php foreach (FS_OFFER_UNITS as $u): ?><option value="<?= $h($u) ?>"><?= $h($u) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="full">
      <label for="offEnds">Last day, optional</label>
      <input id="offEnds" name="ends_on" type="date" min="<?= $h($today) ?>">
      <div class="hint">Leave empty to keep it until you switch it off.</div>
    </div>
    <div class="full off-prev" aria-live="polite">Customers will see: <b id="offPrev">&hellip;</b></div>
    <div class="full"><button class="btn-green" type="submit">Add offer</button></div>
  </form>
</div>

<div class="card" style="margin-top:14px">
  <h2>Your offers <span style="font-weight:600;color:var(--fs-ink-3);font-size:14px;">(<?= count($rows) ?>)</span></h2>
  <?php if (!$rows && !$dbError): ?>
    <div class="off-empty">No offers yet. Add one above and it appears on the shop page.</div>
  <?php else: ?>
  <ul class="off-list">
    <?php foreach ($rows as $r):
        $on = (int)$r['is_active'] === 1;
        $past = $r['ends_on'] && $r['ends_on'] < $today;
        $price = fs_offer_price_text($r['price']);
    ?>
    <li class="off<?= ($on && !$past) ? '' : ' is-off' ?>">
      <div class="off-main">
        <div class="off-title"><?= $h($r['title']) ?><?php if ($price !== ''): ?><span><?= $h($price) ?><?= $r['unit'] !== '' ? '/' . $h($r['unit']) : '' ?></span><?php endif; ?><?php if ($r['was_price'] !== null && fs_offer_save_percent($r['was_price'], $r['price']) > 0): ?><span class="pill ok">Save <?= (int)fs_offer_save_percent($r['was_price'], $r['price']) ?>%</span><?php endif; ?>
          <?php if ($past): ?><span class="pill wait">Ended</span><?php elseif ($on): ?><span class="pill ok">Live</span><?php else: ?><span class="pill off">Off</span><?php endif; ?>
        </div>
        <div class="off-meta"><?php if ($r['veg_id'] && $r['veg_name']): ?>+ button adds <?= $h($r['veg_name']) ?><?php
            if ($r['price'] !== null && $on && !$past): ?> <?php if ($r['problem'] === ''): ?><span class="pill ok">Cart charges &#8377;<?= $h(rtrim(rtrim(number_format((float)$r['price'], 2, '.', ''), '0'), '.')) ?> now</span><?php else: ?><span class="pill wait">Cart charges the usual price: <?= $h($r['problem']) ?></span><?php endif; ?><?php endif; ?> &middot; <?php endif; ?><?= $r['ends_on'] ? 'Last day ' . $h(date('j M Y', strtotime($r['ends_on']))) : 'No end date' ?></div>
      </div>
      <div class="off-acts">
        <form method="post" action="offers.php">
          <input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <button type="submit" class="<?= $on ? 'btn-outline' : 'btn-green' ?>"><?= $on ? 'Switch off' : 'Switch on' ?></button>
        </form>
        <form method="post" action="offers.php" data-msg="<?= $h('Delete the offer "' . $r['title'] . '"? This cannot be undone.') ?>" onsubmit="return confirm(this.dataset.msg)">
          <input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <button type="submit" class="btn-outline">Delete</button>
        </form>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>
</div>
<script>
function offPreview(){
  var t=document.getElementById('offTitle').value.trim(), p=document.getElementById('offPrice').value.trim(), u=document.getElementById('offUnit').value;
  var out=t||'…';
  if(p!==''&&!isNaN(p)&&Number(p)>0){ out+=' ₹'+String(Number(p)); if(u) out+='/'+u;
    var w=document.getElementById('offWas').value.trim();
    if(w!==''&&Number(w)>Number(p)){ out+=' (was ₹'+String(Number(w))+', save '+Math.floor((Number(w)-Number(p))/Number(w)*100)+'%)'; } }
  document.getElementById('offPrev').textContent=out;
}
function offPickVeg(sel){
  var o=sel.options[sel.selectedIndex];
  if(!o||!o.value) return;
  var t=document.getElementById('offTitle'), p=document.getElementById('offPrice'), u=document.getElementById('offUnit');
  if(!t.value.trim()) t.value=o.dataset.name;
  p.value=o.dataset.price;
  if(o.dataset.unit) u.value=o.dataset.unit;
  offPreview();
}
offPreview();
</script>
<?php adminThemeScript(); ?>
</body></html>
