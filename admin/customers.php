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
?><?php adminHead('Customers'); ?>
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
      <form method="post" action="customers.php<?= $h($keep()) ?>" data-confirm="<?= $h(($on ? 'Switch off ' : 'Switch on ') . $r['name'] . '?') ?>" data-confirm-text="<?= $on ? 'They will be signed out and cannot sign in until you switch them back on. Their orders are kept.' : 'They will be able to sign in again.' ?>" data-confirm-ok="<?= $on ? 'Switch off' : 'Switch on' ?>"<?= $on ? ' data-confirm-danger' : '' ?>>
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
