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
?><?php adminHead('Activity'); ?>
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
