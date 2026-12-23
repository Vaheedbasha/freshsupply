<?php
/**
 * FreshSupply Admin: Customers.
 * Find a customer and switch their account off or back on. A switched-off customer is signed out on
 * their next request and cannot sign in. Their orders stay. Nothing is deleted here on purpose.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/audit.php';
require_once BASEPATH . '/includes/customer_notes.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('customers');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

$q      = trim((string)($_GET['q'] ?? ''));
$filter = in_array($_GET['show'] ?? '', ['active', 'off', 'unverified'], true) ? (string)$_GET['show'] : 'all';
$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 30;

$keep = function (array $extra = []) use ($q, $filter, $page) {
    $p = array_filter(['q' => $q, 'show' => $filter === 'all' ? '' : $filter, 'page' => $page > 1 ? $page : ''] + [], 'strlen');
    foreach ($extra as $k => $v) { if ($v === null) unset($p[$k]); else $p[$k] = $v; }
    return $p ? '?' . http_build_query($p) : '';
};

// Switch a customer off or on. The security token is checked for every POST in bootstrap.php.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $to = ($_POST['to'] ?? '') === 'on' ? 1 : (($_POST['to'] ?? '') === 'off' ? 0 : null);
    if ($id > 0 && $to !== null) {
        try {
            $u = db()->prepare('UPDATE public_users SET is_active = ? WHERE id = ?');
            $u->execute([$to, $id]);
            $r = db()->prepare('SELECT name FROM public_users WHERE id = ?'); $r->execute([$id]);
            fs_audit($to ? 'customer.on' : 'customer.off', (string)($r->fetchColumn() ?: 'Customer #' . $id), $to ? 'Switched on.' : 'Switched off.');
            $r->execute([$id]);
            $_SESSION['cust_flash'] = ['ok', ($r->fetchColumn() ?: 'Customer') . ($to ? ' is switched on again.' : ' is switched off. They are signed out and cannot sign in.')];
        } catch (Throwable $e) {
            error_log('[FreshSupply] customer switch failed: ' . $e->getMessage());
            $_SESSION['cust_flash'] = ['err', 'That did not work. Please try again.'];
        }
    }
    header('Location: customers.php' . $keep());
    exit;
}
$flash = $_SESSION['cust_flash'] ?? null; unset($_SESSION['cust_flash']);

$where = []; $args = [];
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $where[] = '(name LIKE ? OR email LIKE ? OR phone LIKE ?)';
    array_push($args, $like, $like, $like);
}
if ($filter === 'active')     $where[] = 'is_active = 1 AND email_verified = 1';
if ($filter === 'off')        $where[] = 'is_active = 0';
if ($filter === 'unverified') $where[] = 'is_active = 1 AND email_verified = 0';
$w = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$rows = []; $total = 0; $counts = ['all' => 0, 'off' => 0]; $orders = []; $dbError = false;
try {
    $c = db()->prepare('SELECT COUNT(*) FROM public_users' . $w); $c->execute($args); $total = (int)$c->fetchColumn();
    $k = db()->query('SELECT COUNT(*) AS n, COALESCE(SUM(is_active = 0), 0) AS off FROM public_users')->fetch();
    $counts = ['all' => (int)$k['n'], 'off' => (int)$k['off']];
    $s = db()->prepare('SELECT id, name, email, phone, is_active, email_verified, created_at FROM public_users' . $w . ' ORDER BY created_at DESC, id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
    $s->execute($args);
    $rows = $s->fetchAll();
    if ($rows) {
        $ids = array_map(fn($r) => 'PUB' . (int)$r['id'], $rows);
        $o = db()->prepare('SELECT hotel_id, COUNT(*) AS n FROM orders WHERE hotel_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') GROUP BY hotel_id');
        $o->execute($ids);
        foreach ($o->fetchAll() as $r) $orders[$r['hotel_id']] = (int)$r['n'];
    }
} catch (Throwable $e) {
    error_log('[FreshSupply] customers list failed: ' . $e->getMessage());
    $dbError = true;
}
$pages = max(1, (int)ceil($total / $per));
$tabs  = ['all' => 'All', 'active' => 'Active', 'unverified' => 'Not verified', 'off' => 'Switched off'];
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>FreshSupply Admin: Customers</title>
  <?= fs_brand_icons() ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/admin-app.css">
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
<style>
.app-content{max-width:960px;margin:0 auto}
.cust-tools{display:flex;flex-direction:column;gap:10px}
.cust-search{display:flex;gap:8px}
.cust-search input[type=search]{flex:1;min-width:0;min-height:44px;padding:0 14px;font-size:16px;border:1px solid var(--fs-line-strong);border-radius:var(--fs-r-pill);background:var(--fs-surface);color:var(--fs-ink)}
.cust-search button{min-height:44px;padding:0 18px}
.cust-tabs{display:flex;gap:6px;overflow-x:auto;scrollbar-width:none;margin:0 -2px;padding:2px}
.cust-tabs::-webkit-scrollbar{display:none}
.cust-tabs a{flex:0 0 auto;display:inline-flex;align-items:center;gap:6px;min-height:36px;padding:0 14px;border-radius:var(--fs-r-pill);border:1px solid var(--fs-line-strong);color:var(--fs-ink-2);font-weight:700;font-size:13px;text-decoration:none;background:var(--fs-surface)}
.cust-tabs a.on{background:var(--fs-leaf);border-color:var(--fs-leaf);color:var(--fs-on-leaf)}
.cust-tabs a b{font-weight:800;opacity:.85}
.cust-list{list-style:none;margin:14px 0 0;padding:0;display:grid;gap:10px}
.cust{display:flex;align-items:center;gap:12px;padding:12px 14px;background:var(--fs-surface);border:1px solid var(--fs-line);border-radius:var(--fs-r-card);box-shadow:var(--fs-shadow-1)}
.cust.is-off{background:var(--fs-surface-2)}
.cust-av{flex:0 0 40px;width:40px;height:40px;border-radius:50%;display:grid;place-items:center;font-weight:800;background:var(--fs-leaf-tint);color:var(--fs-leaf)}
.cust.is-off .cust-av{background:var(--fs-danger-bg);color:var(--fs-danger)}
.cust-main{flex:1;min-width:0;line-height:1.35}
.cust-name{display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-weight:800;color:var(--fs-ink)}
.cust-name .nm{overflow-wrap:anywhere}
.cust-link{color:var(--fs-ink);text-decoration:none}
.cust-link:hover{color:var(--fs-leaf);text-decoration:underline}
.cust-sub{font-size:13px;color:var(--fs-ink-2);overflow-wrap:anywhere}
.cust-meta{font-size:12px;color:var(--fs-ink-3);margin-top:2px}
.pill{display:inline-block;padding:2px 9px;border-radius:var(--fs-r-pill);font-size:11px;font-weight:800;border:1px solid currentColor;white-space:nowrap}
.pill.ok{color:var(--st-confirmed-fg);background:var(--st-confirmed-bg)}
.pill.off{color:var(--st-failed-fg);background:var(--st-failed-bg)}
.pill.wait{color:var(--st-pending-fg);background:var(--st-pending-bg)}
.cust form{margin:0;flex:0 0 auto}
.cust form button{min-height:40px;padding:0 16px;font-size:14px;font-weight:700}
.cust-empty{margin-top:14px;text-align:center;color:var(--fs-ink-3);padding:28px 16px}
.cust-pager{display:flex;justify-content:center;align-items:center;gap:14px;margin:16px 0 4px;color:var(--fs-ink-2);font-size:14px}
.cust-pager a{font-weight:700;color:var(--fs-leaf);text-decoration:none;padding:8px 12px}
@media (max-width:560px){
  .cust{flex-wrap:wrap}
  .cust-main{flex-basis:calc(100% - 52px)}
  .cust form{margin-left:52px;flex:1 1 100%}
  .cust form button{width:100%}
}
</style></head><body>
<?php adminThemeInit(); ?>
<?php adminChrome('customers', 'Customers', $admin, null); ?>
<div class="app-content">
  <?php adminHelp('customers'); ?>
<div class="card">
  <h2>Customers <span style="font-weight:600;color:var(--fs-ink-3);font-size:14px;">(<?= (int)$counts['all'] ?><?= $counts['off'] ? ', ' . (int)$counts['off'] . ' switched off' : '' ?>)</span></h2>
  <?php if ($flash): ?><div class="app-alert app-alert-<?= $flash[0] === 'ok' ? 'success' : 'error' ?>" role="<?= $flash[0] === 'ok' ? 'status' : 'alert' ?>"><?= $h($flash[1]) ?></div><?php endif; ?>
  <?php if ($dbError): ?><div class="app-alert app-alert-error" role="alert">The customer list could not be loaded. Please try again.</div><?php endif; ?>
  <div class="cust-tools">
    <form class="cust-search" method="get" role="search">
      <?php if ($filter !== 'all'): ?><input type="hidden" name="show" value="<?= $h($filter) ?>"><?php endif; ?>
      <input type="search" name="q" value="<?= $h($q) ?>" placeholder="Search name, email or phone" aria-label="Search customers" maxlength="100" autocomplete="off">
      <button class="btn-green" type="submit">Search</button>
    </form>
    <nav class="cust-tabs" aria-label="Filter customers">
      <?php foreach ($tabs as $key => $label): ?>
      <a href="customers.php<?= $h($key === 'all' ? ($q !== '' ? '?q=' . rawurlencode($q) : '') : '?' . http_build_query(array_filter(['q' => $q, 'show' => $key], 'strlen'))) ?>" class="<?= $filter === $key ? 'on' : '' ?>"<?= $filter === $key ? ' aria-current="true"' : '' ?>><?= $h($label) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
  <?php $noteCounts = fs_customer_note_counts(array_column($rows, 'id')); ?>
  <?php if (!$rows && !$dbError): ?>
    <div class="cust-empty"><?= ($q !== '' || $filter !== 'all') ? 'No customers match that.' : 'No customers have signed up yet.' ?></div>
  <?php else: ?>
  <ul class="cust-list">
    <?php foreach ($rows as $r):
        $on = (int)$r['is_active'] === 1; $ver = (int)$r['email_verified'] === 1;
        $n = $orders['PUB' . (int)$r['id']] ?? 0;
        $ini = mb_strtoupper(mb_substr(trim((string)$r['name']) ?: '?', 0, 1));
        $joined = $r['created_at'] ? date('j M Y', strtotime($r['created_at'])) : '';
    ?>
    <li class="cust<?= $on ? '' : ' is-off' ?>">
      <div class="cust-av" aria-hidden="true"><?= $h($ini) ?></div>
      <div class="cust-main">
        <div class="cust-name"><a class="nm cust-link" href="customer.php?id=<?= (int)$r['id'] ?>"><?= $h($r['name']) ?></a>
          <?php if (!$on): ?><span class="pill off">Switched off</span><?php elseif (!$ver): ?><span class="pill wait">Not verified</span><?php else: ?><span class="pill ok">Active</span><?php endif; ?>
          <?php if (!empty($noteCounts[(int)$r['id']])): ?><a class="pill wait" href="customer.php?id=<?= (int)$r['id'] ?>#notes" style="text-decoration:none">Note</a><?php endif; ?>
        </div>
        <div class="cust-sub"><?= $h($r['email']) ?><?= $r['phone'] !== '' ? ' &middot; ' . $h($r['phone']) : '' ?></div>
        <div class="cust-meta">Joined <?= $h($joined) ?> &middot; <?= $n ?> order<?= $n === 1 ? '' : 's' ?> &middot; <a class="cust-link" style="color:var(--fs-leaf);font-weight:700" href="customer.php?id=<?= (int)$r['id'] ?>">View details</a></div>
      </div>
      <form method="post" action="customers.php<?= $h($keep()) ?>" data-msg="<?= $h($on
          ? 'Switch off ' . $r['name'] . '? They will be signed out and cannot sign in until you switch them back on. Their orders are kept.'
          : 'Switch ' . $r['name'] . ' back on? They will be able to sign in again.') ?>" onsubmit="return confirm(this.dataset.msg)">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <input type="hidden" name="to" value="<?= $on ? 'off' : 'on' ?>">
        <button type="submit" class="<?= $on ? 'btn-outline' : 'btn-green' ?>"><?= $on ? 'Switch off' : 'Switch on' ?></button>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($pages > 1): ?>
  <div class="cust-pager">
    <?php if ($page > 1): ?><a href="customers.php<?= $h($keep(['page' => $page - 1 > 1 ? $page - 1 : null])) ?>">&larr; Newer</a><?php endif; ?>
    <span>Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a href="customers.php<?= $h($keep(['page' => $page + 1])) ?>">Older &rarr;</a><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
</div>
<?php adminThemeScript(); ?>
</body></html>
