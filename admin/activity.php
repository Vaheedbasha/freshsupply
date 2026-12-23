<?php
/**
 * FreshSupply Admin: Activity.
 * Who changed what, and when. Orders, prices, stock, offers, settings, refunds, team and sign-ins.
 * Full admin only. Nothing here can be edited or deleted.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/audit.php';
require_once BASEPATH . '/includes/order_events.php';
require_once BASEPATH . '/includes/delivery.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('owner');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$groups = ['order' => 'Orders', 'veg' => 'Vegetables', 'stock' => 'Stock', 'offer' => 'Offers', 'customer' => 'Customers', 'settings' => 'Settings',
           'refund' => 'Refunds', 'staff' => 'Team', 'admin' => 'Sign-ins', 'broadcast' => 'Messages', 'push' => 'Notifications'];
$g    = array_key_exists($_GET['g'] ?? '', $groups) ? (string)$_GET['g'] : '';
$who  = trim((string)($_GET['who'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$per  = 40;

$rows = []; $total = 0; $actors = []; $dbError = false;
try {
    fs_ensure_audit();
    $where = []; $args = [];
    if ($g !== '') { $where[] = 'action LIKE ?'; $args[] = $g . '.%'; }
    if ($who !== '') { $where[] = 'actor = ?'; $args[] = $who; }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $c = db()->prepare("SELECT COUNT(*) FROM audit_log $w"); $c->execute($args);
    $total = (int)$c->fetchColumn();
    $q = db()->prepare("SELECT actor, action, target, detail, ip, created_at FROM audit_log $w ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
    $q->execute($args);
    $rows = $q->fetchAll();
    $actors = db()->query('SELECT DISTINCT actor FROM audit_log ORDER BY actor LIMIT 50')->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    error_log('[FreshSupply] activity failed: ' . $e->getMessage());
    $dbError = true;
}
$pages = max(1, (int)ceil($total / $per));
$link = fn(array $x) => 'activity.php' . (($p = array_filter(array_merge(['g' => $g, 'who' => $who, 'page' => $page > 1 ? $page : ''], $x), 'strlen')) ? '?' . http_build_query($p) : '');
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>FreshSupply Admin: Activity</title>
  <?= fs_brand_icons() ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/admin-app.css">
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
<style>
.app-content{max-width:860px;margin:0 auto}
.ac-filter{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px}
.ac-chips{display:flex;gap:6px;overflow-x:auto;padding-bottom:6px;margin-bottom:8px;-webkit-overflow-scrolling:touch}
.ac-chips a{flex:0 0 auto;display:inline-flex;align-items:center;min-height:36px;padding:0 14px;border-radius:var(--fs-r-pill);border:1px solid var(--fs-line-strong);color:var(--fs-ink-2);font-weight:700;font-size:13px;text-decoration:none;background:var(--fs-surface)}
.ac-chips a.on{background:var(--fs-leaf);border-color:var(--fs-leaf);color:var(--fs-on-leaf)}
.ac-filter select{min-height:44px;padding:0 12px;border:1.5px solid var(--fs-line-strong);border-radius:12px;font:inherit;font-size:15px;background:var(--fs-surface);color:var(--fs-ink);max-width:100%}
.ac-list{list-style:none;margin:0;padding:0}
.ac-i{padding:11px 2px;border-top:1px solid var(--fs-line)}
.ac-i:first-child{border-top:0}
.ac-line{display:flex;flex-wrap:wrap;gap:6px 10px;align-items:baseline}
.ac-who{font-weight:800;font-size:14px;color:var(--fs-ink)}
.ac-tag{padding:1px 9px;border-radius:var(--fs-r-pill);font-size:11px;font-weight:800;background:var(--fs-leaf-tint);color:var(--fs-leaf)}
.ac-target{font-weight:700;font-size:14px;color:var(--fs-ink-2);overflow-wrap:anywhere}
.ac-detail{margin-top:2px;font-size:13.5px;line-height:1.45;color:var(--fs-ink-2);overflow-wrap:anywhere}
.ac-when{margin-top:2px;font-size:12px;color:var(--fs-ink-3)}
.ac-pager{display:flex;justify-content:center;align-items:center;gap:14px;margin:14px 0 2px;font-size:14px;color:var(--fs-ink-2)}
.ac-pager a{font-weight:700;color:var(--fs-leaf);text-decoration:none;padding:8px 12px}
.ac-empty{padding:24px 4px;color:var(--fs-ink-3);font-size:14px}
</style></head><body>
<?php adminThemeInit(); ?>
<?php adminChrome('activity', 'Activity', $admin, null); ?>
<div class="app-content">
  <?php adminHelp('activity'); ?>
  <div class="card">
    <h2>Who changed what <span style="font-weight:600;color:var(--fs-ink-3);font-size:14px;">(<?= (int)$total ?>)</span></h2>
    <nav class="ac-chips" aria-label="Kind of change">
      <a href="<?= $h($link(['g' => '', 'page' => ''])) ?>" class="<?= $g === '' ? 'on' : '' ?>">All</a>
      <?php foreach ($groups as $k => $label): ?><a href="<?= $h($link(['g' => $k, 'page' => ''])) ?>" class="<?= $g === $k ? 'on' : '' ?>"><?= $h($label) ?></a><?php endforeach; ?>
    </nav>
    <?php if ($actors): ?>
    <form class="ac-filter" method="get">
      <?php if ($g !== ''): ?><input type="hidden" name="g" value="<?= $h($g) ?>"><?php endif; ?>
      <select name="who" aria-label="Person" onchange="this.form.submit()">
        <option value="">Everyone</option>
        <?php foreach ($actors as $a): ?><option value="<?= $h($a) ?>"<?= $who === $a ? ' selected' : '' ?>><?= $h($a) ?></option><?php endforeach; ?>
      </select>
    </form>
    <?php endif; ?>

    <?php if ($dbError): ?><div class="ac-empty">The activity could not be loaded. Please try again.</div>
    <?php elseif (!$rows): ?><div class="ac-empty">Nothing has been recorded yet. Changes made from now on appear here.</div>
    <?php else: ?>
    <ul class="ac-list">
      <?php foreach ($rows as $r): ?>
      <li class="ac-i">
        <div class="ac-line"><span class="ac-who"><?= $h($r['actor']) ?></span><span class="ac-tag"><?= $h(fs_audit_group($r['action'])) ?></span><?php if ($r['target'] !== ''): ?><span class="ac-target"><?= $h($r['target']) ?></span><?php endif; ?></div>
        <?php if ($r['detail'] !== ''): ?><div class="ac-detail"><?= $h($r['detail']) ?></div><?php endif; ?>
        <div class="ac-when"><?= $h(date('j M Y, g:i A', strtotime(fs_local_time((string)$r['created_at'])))) ?><?= $r['ip'] !== '' ? ' &middot; ' . $h($r['ip']) : '' ?></div>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($pages > 1): ?>
    <div class="ac-pager">
      <?php if ($page > 1): ?><a href="<?= $h($link(['page' => $page - 1 > 1 ? $page - 1 : ''])) ?>">&larr; Newer</a><?php endif; ?>
      <span>Page <?= $page ?> of <?= $pages ?></span>
      <?php if ($page < $pages): ?><a href="<?= $h($link(['page' => $page + 1])) ?>">Older &rarr;</a><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?php adminThemeScript(); ?>
</body></html>
