<?php
/**
 * FreshSupply Admin: Inbox.
 * Messages sent through the Customer support form, newest unanswered first. Call, WhatsApp or email the person,
 * then tap Done. Both order_manager and full_admin can open this page.
 * The security token is checked for every POST in bootstrap.php.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('orders');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

$pendingCount = 0;
try { $pendingCount = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status='pending'")->fetchColumn(); } catch (Throwable $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $to = ($_POST['do'] ?? '') === 'reopen' ? 'new' : 'replied';
    try { db()->prepare('UPDATE feedback SET status = ? WHERE id = ?')->execute([$to, $id]); }
    catch (Throwable $e) { error_log('[FreshSupply] inbox update failed: ' . $e->getMessage()); }
    header('Location: inbox.php');
    exit;
}

$rows = []; $dbError = false;
try {
    // the table is made by the first visit to the support page: none yet means no messages yet
    if (db()->query("SHOW TABLES LIKE 'feedback'")->fetch()) {
        $rows = db()->query("SELECT id, name, email, phone, subject, message, status, created_at FROM feedback
                             ORDER BY (status = 'replied'), created_at DESC, id DESC LIMIT 100")->fetchAll();
    }
} catch (Throwable $e) {
    error_log('[FreshSupply] inbox failed: ' . $e->getMessage());
    $dbError = true;
}
$open = count(array_filter($rows, fn($r) => $r['status'] !== 'replied'));
?><?php adminHead('Inbox'); ?>
<?php adminThemeInit(); ?>
<?php adminChrome('inbox', 'Inbox', $admin, $pendingCount); ?>
<div class="app-content">
  <?php adminHelp('inbox'); ?>
<div class="card">
  <h2>Customer messages<?= $open ? ' (' . $open . ' to answer)' : '' ?></h2>
  <?php if ($dbError): ?><div class="app-alert app-alert-error" role="alert">Messages could not be loaded. Please try again.</div>
  <?php elseif (!$rows): ?><div class="cart-empty">No messages yet.</div>
  <?php else: ?>
  <ul class="cart-list">
    <?php foreach ($rows as $r):
        $done  = $r['status'] === 'replied';
        $digit = preg_replace('/\D/', '', (string)$r['phone']);
        $mail  = filter_var($r['email'], FILTER_VALIDATE_EMAIL);
    ?>
    <li class="cart-item inbox-item<?= $done ? ' done' : '' ?>">
      <div class="cart-main">
        <div class="cart-who"><?= $h($r['name']) ?><small><?= $h($r['phone'] ?: $r['email']) ?></small></div>
        <?php if ((string)$r['subject'] !== ''): ?><div class="inbox-subject"><?= $h($r['subject']) ?></div><?php endif; ?>
        <div class="cart-things inbox-text"><?= nl2br($h($r['message'])) ?></div>
        <div class="cart-meta"><?= $h(date('d M, g:i a', strtotime((string)$r['created_at']))) ?><?= $done ? ' &middot; Done' : '' ?></div>
      </div>
      <div class="cart-acts">
        <?php if (strlen($digit) >= 10): ?>
        <a class="btn-outline" href="tel:<?= $h($digit) ?>">Call</a>
        <a class="btn-outline" href="https://wa.me/<?= $h(fs_phone_e164($digit)) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a>
        <?php endif; ?>
        <?php if ($mail): ?><a class="btn-outline" href="mailto:<?= $h($r['email']) ?>?subject=<?= $h(rawurlencode('Re: ' . ($r['subject'] ?: 'Your message to ' . APP_NAME))) ?>">Email</a><?php endif; ?>
        <form method="post" action="inbox.php"><input type="hidden" name="do" value="<?= $done ? 'reopen' : 'done' ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button type="submit" class="btn-outline"><?= $done ? 'Reopen' : 'Done' ?></button></form>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>
</div>
<?php adminThemeScript(); ?></body></html>
