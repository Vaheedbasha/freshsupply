<?php
/**
 * FreshSupply Admin: Route list.
 * What is left to deliver, grouped by PIN code so one trip covers one area. Made for a phone in the van:
 * call, WhatsApp, open the map, start the delivery, and confirm it with Cash or UPI.
 * Open to delivery people, order managers and full admins. A delivery person sees nothing else.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/geo.php';
require_once BASEPATH . '/includes/format.php';
require_once BASEPATH . '/includes/order_events.php';
require_once BASEPATH . '/includes/delivery.php';
require_once BASEPATH . '/includes/areas.php';
require_once __DIR__ . '/../includes/upi.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('delivery');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

fs_ensure_delivery_columns();
$admin  = currentAdmin();
$isFull = isFullAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

$ist  = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
$day  = ($_GET['day'] ?? 'today') === 'tomorrow' ? 'tomorrow' : 'today';
$date = ($day === 'tomorrow' ? (clone $ist)->modify('+1 day') : $ist)->format('Y-m-d');

$stops = []; $dbError = false; $doneToday = 0; $counts = ['today' => 0, 'tomorrow' => 0];
try {
    $tomorrow = (clone $ist)->modify('+1 day')->format('Y-m-d');
    $c = db()->prepare("SELECT COUNT(*) FROM orders WHERE delivery_date = ? AND status IN ('pending','confirmed','processing','out_for_delivery')");
    $c->execute([$ist->format('Y-m-d')]);   $counts['today'] = (int)$c->fetchColumn();
    $c->execute([$tomorrow]);               $counts['tomorrow'] = (int)$c->fetchColumn();
    // Today also shows anything from earlier days that never got delivered
    $where = $day === 'today' ? 'delivery_date <= ?' : 'delivery_date = ?';
    fs_ensure_order_area_columns(); fs_ensure_order_upi_columns();
    $q = db()->prepare("SELECT order_id, hotel_name, contact, delivery_address, delivery_date, delivery_area, delivery_slot, eta_at, items, total, instructions, status, geo_lat, geo_lng, pay_mode, upi_claimed_at, upi_claim_ref
                        FROM orders WHERE $where AND status IN ('pending','confirmed','processing','out_for_delivery')
                        ORDER BY delivery_date ASC, COALESCE(TIME(eta_at), LEFT(delivery_slot, 5), '99') ASC, created_at ASC");
    $q->execute([$date]);
    $stops = $q->fetchAll();
    $d = db()->prepare("SELECT COUNT(*) FROM orders WHERE delivery_date = ? AND status = 'delivered'");
    $d->execute([$ist->format('Y-m-d')]);
    $doneToday = (int)$d->fetchColumn();
} catch (Throwable $e) {
    error_log('[FreshSupply] route list failed: ' . $e->getMessage());
    $dbError = true;
}

// Orders left over from earlier days are kept apart, so today's round is not buried under them
$late = []; $current = [];
foreach ($stops as $s) { if ($s['delivery_date'] < $date) $late[] = $s; else $current[] = $s; }

// Group by the chosen area, or else by PIN code (the first 6-digit number in the address); the biggest groups first
$byPin = function (array $list): array {
    $groups = [];
    foreach ($list as $s) {
        $area = trim((string)($s['delivery_area'] ?? ''));
        $pin = preg_match('/\b([1-9]\d{5})\b/', (string)$s['delivery_address'], $m) ? $m[1] : '';
        $groups[$area !== '' ? $area : $pin][] = $s;
    }
    uksort($groups, function ($a, $b) use ($groups) {
        if ($a === '' xor $b === '') return $a === '' ? 1 : -1;
        return count($groups[$b]) <=> count($groups[$a]) ?: strcmp((string)$a, (string)$b);
    });
    return $groups;
};
$due = fn(array $list) => array_sum(array_map(fn($s) => (float)$s['total'], $list));
$totalDue = $due($current);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>FreshSupply Admin: Route list</title>
  <?= fs_brand_icons() ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/admin-app.css">
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
<style>
.app-content{max-width:760px;margin:0 auto}
.rt-top{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px}
.rt-tabs{display:flex;gap:6px}
.rt-tabs a{display:inline-flex;align-items:center;gap:6px;min-height:40px;padding:0 16px;border-radius:var(--fs-r-pill);border:1px solid var(--fs-line-strong);color:var(--fs-ink-2);font-weight:700;font-size:14px;text-decoration:none;background:var(--fs-surface)}
.rt-tabs a.on{background:var(--fs-leaf);border-color:var(--fs-leaf);color:var(--fs-on-leaf)}
.rt-sum{margin-left:auto;font-size:13px;color:var(--fs-ink-3);font-weight:600}
.rt-pin{display:flex;align-items:center;justify-content:space-between;margin:18px 2px 8px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:.4px;color:var(--fs-ink-3)}
.rt-list{list-style:none;margin:0;padding:0;display:grid;gap:12px}
.rt-stop{padding:14px;border:1px solid var(--fs-line);border-radius:var(--fs-r-card);background:var(--fs-surface)}
.rt-stop.is-out{border-color:var(--st-out-fg)}
.rt-stop.is-done{opacity:.6}
.rt-row1{display:flex;justify-content:space-between;gap:8px;align-items:flex-start}
.rt-name{font-size:16px;font-weight:800;color:var(--fs-ink);overflow-wrap:anywhere}
.rt-id{font-size:12px;color:var(--fs-ink-3);font-weight:600}
.rt-st{flex:none;padding:2px 10px;border-radius:var(--fs-r-pill);font-size:11.5px;font-weight:800}
.rt-addr{margin:8px 0 0;font-size:14px;line-height:1.45;color:var(--fs-ink-2);overflow-wrap:anywhere}
.rt-items{margin:6px 0 0;font-size:13px;line-height:1.45;color:var(--fs-ink-3);overflow-wrap:anywhere}
.rt-note{margin:6px 0 0;padding:6px 10px;border-radius:10px;background:var(--st-pending-bg);color:var(--st-pending-fg);font-size:13px;font-weight:600;overflow-wrap:anywhere}
.rt-due{margin-top:8px;font-size:15px;font-weight:800;color:var(--fs-ink)}
.rt-due small{font-weight:600;color:var(--fs-ink-3);font-size:12.5px}
.rt-slot{display:inline-block;margin:6px 0 0;padding:3px 10px;border-radius:999px;background:var(--fs-leaf-tint);color:var(--fs-leaf);font-size:13px;font-weight:800}
.rt-links{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:10px}
.rt-links a,.rt-btn{display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:0 10px;border-radius:12px;border:1.5px solid var(--fs-line-strong);background:var(--fs-surface);color:var(--fs-ink);font:inherit;font-size:14px;font-weight:700;text-decoration:none;cursor:pointer}
.rt-acts{display:grid;gap:8px;margin-top:8px}
.rt-btn.go{background:var(--fs-leaf);border-color:var(--fs-leaf);color:var(--fs-on-leaf);min-height:50px;font-size:15px}
.rt-btn[disabled]{opacity:.55}
.rt-pay{display:none;margin-top:10px;padding:12px;border-radius:12px;background:var(--fs-surface-2)}
.rt-pay.open{display:block}
.rt-pay label.opt{display:flex;align-items:center;gap:10px;min-height:46px;padding:0 12px;margin:0 0 8px;border:1.5px solid var(--fs-line-strong);border-radius:12px;background:var(--fs-surface);font-weight:700;font-size:15px}
.rt-pay input[type=radio]{width:20px;height:20px}
.rt-pay input[type=text]{width:100%;min-height:46px;padding:0 12px;border:1.5px solid var(--fs-line-strong);border-radius:12px;font:inherit;font-size:16px;margin-bottom:8px;background:var(--fs-surface);color:var(--fs-ink)}
.rt-pay input[type=file]{width:100%;margin-bottom:8px;font-size:14px}
.rt-upi{display:none}
.rt-msg{margin-top:8px;font-size:13px;font-weight:700;min-height:18px}
.rt-empty{padding:30px 10px;text-align:center;color:var(--fs-ink-3);font-size:15px}
.rt-late{margin-top:22px;border-top:1px solid var(--fs-line)}
.rt-late>summary{cursor:pointer;min-height:48px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:10px 2px;font-size:15px;font-weight:800;color:var(--fs-ink)}
.rt-late>summary small{font-weight:600;color:var(--fs-ink-3);font-size:13px}
</style></head><body>
<?php adminThemeInit(); ?>
<?php adminChrome('delivery', 'Route list', $admin, null); ?>
<div class="app-content">
  <?php adminHelp('delivery'); ?>
  <div class="rt-top">
    <nav class="rt-tabs" aria-label="Day">
      <a href="delivery.php" class="<?= $day === 'today' ? 'on' : '' ?>"<?= $day === 'today' ? ' aria-current="page"' : '' ?>>Today (<?= (int)$counts['today'] ?>)</a>
      <a href="delivery.php?day=tomorrow" class="<?= $day === 'tomorrow' ? 'on' : '' ?>"<?= $day === 'tomorrow' ? ' aria-current="page"' : '' ?>>Tomorrow (<?= (int)$counts['tomorrow'] ?>)</a>
    </nav>
    <span class="rt-sum"><?= count($current) ?> to go<?= $day === 'today' ? ' &middot; ' . $doneToday . ' done' : '' ?> &middot; &#8377;<?= $h(fs_money($totalDue)) ?> to collect</span>
  </div>

  <?php if ($dbError): ?><div class="app-alert app-alert-error" role="alert">The route list could not be loaded. Please try again.</div>
  <?php elseif (!$current): ?><div class="rt-empty"><?= $day === 'today' ? 'Nothing left to deliver. Good work.' : 'No deliveries are planned for tomorrow yet.' ?></div>
  <?php endif; ?>

  <?php foreach (['current' => $current, 'late' => $late] as $section => $sectionStops): if (!$sectionStops) continue; ?>
  <?php if ($section === 'late'): ?>
  <details class="rt-late"<?= $current ? '' : ' open' ?>>
    <summary>Earlier days, not delivered (<?= count($late) ?>) <small>&#8377;<?= $h(fs_money($due($late))) ?> to collect</small></summary>
  <?php endif; ?>
  <?php foreach ($byPin($sectionStops) as $pin => $list): ?>
  <div class="rt-pin"><span><?= (string)$pin === '' ? 'No area or PIN in the address' : (preg_match('/^\d{6}$/', (string)$pin) ? 'PIN ' . $h($pin) : $h($pin)) ?></span><span><?= count($list) ?> stop<?= count($list) === 1 ? '' : 's' ?></span></div>
  <ul class="rt-list">
    <?php foreach ($list as $s):
        $st = (string)$s['status'];
        $out = $st === 'out_for_delivery';
        $phone = trim((string)$s['contact']);
        $wa = fs_phone_e164($phone);
        $lines = [];
        foreach ((json_decode((string)$s['items'], true) ?: []) as $it) $lines[] = trim(($it['name'] ?? '') . ' ' . fsQtyText($it['qty'] ?? 0, (string)($it['unit'] ?? '')));
        $map = ($s['geo_lat'] !== null && $s['geo_lng'] !== null)
            ? fs_maps_url((float)$s['geo_lat'], (float)$s['geo_lng'])
            : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode((string)$s['delivery_address']);
        $isLate = $s['delivery_date'] < $ist->format('Y-m-d');
        $note = trim(preg_replace('/\[Payment:[^\]]*\]/', '', (string)$s['instructions']));
    ?>
    <li class="rt-stop<?= $out ? ' is-out' : '' ?>" data-order="<?= $h($s['order_id']) ?>" data-status="<?= $h($st) ?>">
      <div class="rt-row1">
        <div><div class="rt-name"><?= $h($s['hotel_name']) ?></div><div class="rt-id"><?= $h($s['order_id']) ?><?= $isLate ? ' &middot; was for ' . $h(date('j M', strtotime($s['delivery_date']))) : '' ?></div></div>
        <span class="rt-st" style="background:<?= $out ? 'var(--st-out-bg)' : 'var(--st-confirmed-bg)' ?>;color:<?= $out ? 'var(--st-out-fg)' : 'var(--st-confirmed-fg)' ?>"><?= $out ? 'On the way' : ($st === 'pending' ? 'Not confirmed' : 'Ready') ?></span>
      </div>
      <?php if (fs_slot_label($s['delivery_slot'] ?? '') !== ''): ?><p class="rt-slot"><?= $h(fs_slot_label($s['delivery_slot'])) ?></p><?php endif; ?>
      <?php if (fs_eta_label($s['eta_at'] ?? null) !== ''): ?><p class="rt-slot">Arrive by <?= $h(fs_eta_label($s['eta_at'])) ?></p><?php endif; ?>
      <p class="rt-addr"><?= nl2br($h($s['delivery_address'])) ?></p>
      <p class="rt-items"><?= $h(implode(', ', $lines)) ?></p>
      <?php if ($note !== ''): ?><p class="rt-note"><?= $h($note) ?></p><?php endif; ?>
      <?php if (!empty($s['upi_claimed_at'])): ?>
      <div class="rt-due">&#8377;<?= $h(fs_money($s['total'])) ?> paid by UPI, the customer says <small>Check your UPI app before handing over<?= !empty($s['upi_claim_ref']) ? '. ID ' . $h($s['upi_claim_ref']) : '' ?></small></div>
      <?php else: ?>
      <div class="rt-due">Collect &#8377;<?= $h(fs_money($s['total'])) ?> <small>(cash or UPI)</small></div>
      <?php endif; ?>
      <div class="rt-links">
        <?php if ($phone !== '' && $phone !== '-'): ?><a href="tel:<?= $h($phone) ?>">Call</a><?php else: ?><span></span><?php endif; ?>
        <?php if ($wa !== ''): ?><a href="https://wa.me/<?= $h($wa) ?>" target="_blank" rel="noopener">WhatsApp</a><?php else: ?><span></span><?php endif; ?>
        <a href="<?= $h($map) ?>" target="_blank" rel="noopener">Map</a>
      </div>
      <div class="rt-acts">
        <?php if (!$out): ?><button type="button" class="rt-btn go" data-start>Start delivery</button><?php endif; ?>
        <button type="button" class="rt-btn<?= $out ? ' go' : '' ?>" data-open-pay>Delivered</button>
      </div>
      <div class="rt-pay">
        <label class="opt"><input type="radio" name="pm-<?= $h($s['order_id']) ?>" value="cash"> Paid in cash</label>
        <label class="opt"><input type="radio" name="pm-<?= $h($s['order_id']) ?>" value="upi"> Paid by UPI</label>
        <div class="rt-upi">
          <input type="text" maxlength="40" placeholder="UPI transaction ID" value="<?= $h($s['upi_claim_ref'] ?? '') ?>" data-ref autocomplete="off" autocapitalize="characters">
          <input type="file" accept="image/*" data-proof aria-label="Photo of the payment screen">
        </div>
        <button type="button" class="rt-btn go" data-confirm style="width:100%">Confirm delivery</button>
      </div>
      <div class="rt-msg" role="status"></div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endforeach; ?>
  <?php if ($section === 'late'): ?></details><?php endif; ?>
  <?php endforeach; ?>
</div>
<script>
(function () {
  function msg(li, text, bad) { var m = li.querySelector('.rt-msg'); m.textContent = text; m.style.color = bad ? 'var(--fs-danger)' : 'var(--fs-leaf)'; }
  async function post(body) {
    var r = await fetch('../api/admin-orders.php?action=status', body instanceof FormData ? { method: 'POST', body: body } : { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    return r.json();
  }
  document.addEventListener('click', async function (e) {
    var li = e.target.closest('.rt-stop'); if (!li) return;
    var id = li.dataset.order;
    if (e.target.matches('[data-start]')) {
      e.target.disabled = true; msg(li, 'Starting...', false);
      try {
        var d = await post({ order_id: id, status: 'out_for_delivery' });
        if (d.success) { li.classList.add('is-out'); li.dataset.status = 'out_for_delivery'; e.target.remove(); var st = li.querySelector('.rt-st'); st.textContent = 'On the way'; st.style.background = 'var(--st-out-bg)'; st.style.color = 'var(--st-out-fg)'; msg(li, 'Customer is told it is on the way.', false); }
        else { msg(li, d.message || 'Could not start.', true); e.target.disabled = false; }
      } catch (x) { msg(li, 'Network problem. Try again.', true); e.target.disabled = false; }
    } else if (e.target.matches('[data-open-pay]')) {
      li.querySelector('.rt-pay').classList.toggle('open');
    } else if (e.target.matches('[data-confirm]')) {
      var mode = li.querySelector('input[type=radio]:checked');
      var ref = li.querySelector('[data-ref]').value.trim(), file = li.querySelector('[data-proof]').files[0];
      if (!mode) { msg(li, 'Choose Cash or UPI.', true); return; }
      if (mode.value === 'upi' && !ref && !file) { msg(li, 'For UPI, add the transaction ID or a photo.', true); return; }
      if (file && file.size > 8 * 1024 * 1024) { msg(li, 'That photo is too large (8 MB at most).', true); return; }
      var fd = new FormData(); fd.append('order_id', id); fd.append('status', 'delivered'); fd.append('pay_mode', mode.value);
      if (mode.value === 'upi') { fd.append('pay_ref', ref); if (file) fd.append('proof', file); }
      e.target.disabled = true; msg(li, 'Saving...', false);
      try {
        var d2 = await post(fd);
        if (d2.success) { li.classList.add('is-done'); li.querySelector('.rt-pay').classList.remove('open'); li.querySelector('.rt-acts').remove(); var st2 = li.querySelector('.rt-st'); st2.textContent = 'Delivered'; msg(li, 'Delivered. Thank you.', false); }
        else { msg(li, d2.message || 'Could not save.', true); e.target.disabled = false; }
      } catch (x) { msg(li, 'Network problem. Try again.', true); e.target.disabled = false; }
    }
  });
  document.addEventListener('change', function (e) {
    if (!e.target.matches('.rt-pay input[type=radio]')) return;
    e.target.closest('.rt-pay').querySelector('.rt-upi').style.display = e.target.value === 'upi' ? 'block' : 'none';
  });
})();
</script>
<?php adminThemeScript(); ?>
</body></html>
