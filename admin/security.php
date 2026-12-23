<?php
/**
 * FreshSupply - Admin account security: turn two-factor sign-in on or off.
 * Needs an authenticator app (Google Authenticator, Microsoft Authenticator, Authy, 1Password).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/totp.php';
require_once __DIR__ . '/chrome.php';
require_once __DIR__ . '/../includes/admin_recovery.php';
require_once __DIR__ . '/../includes/audit.php';
requireAdminLogin();

$admin = currentAdmin();
if ((int)$admin['id'] === 0) { // legacy password login has no row in the admins table
    http_response_code(403);
    exit('Two-factor needs a named admin account. Sign in with your username and password first.');
}
try { db()->exec('ALTER TABLE admins ADD COLUMN totp_secret VARCHAR(64) NULL'); } catch (Throwable $e) { /* already there */ }

$row = db()->prepare('SELECT totp_secret FROM admins WHERE id = ?');
$row->execute([$admin['id']]);
$enabled = (string)$row->fetchColumn() !== '';
fs_admin_auth_schema();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    if (!fs_rate_limit('admin_mfa_setup', fs_client_ip(), 10, 900)) { fs_too_many(900); }
    if ($act === 'password') {
        $q = db()->prepare('SELECT password_hash FROM admins WHERE id = ?'); $q->execute([$admin['id']]);
        $new = (string)($_POST['new_password'] ?? '');
        if (!password_verify((string)($_POST['password'] ?? ''), (string)$q->fetchColumn())) {
            $err = 'The current password is not right, so nothing was changed.';
        } elseif (strlen($new) < 10) {
            $err = 'The new password needs at least 10 characters.';
        } else {
            db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $admin['id']]);
            fs_admin_forget_all((int)$admin['id']);   // other remembered devices must sign in again
            session_regenerate_id(true);
            fs_audit('staff.password', (string)$admin['username'], 'Changed their own password.');
            $msg = 'Your new password is saved.';
        }
    } elseif ($act === 'email') {
        // The current password is needed, so an unlocked screen cannot redirect recovery.
        $new = trim((string)($_POST['email'] ?? ''));
        $q = db()->prepare('SELECT password_hash FROM admins WHERE id = ?'); $q->execute([$admin['id']]);
        if (!password_verify((string)($_POST['password'] ?? ''), (string)$q->fetchColumn())) {
            $err = 'That password is not right, so the recovery email was not changed.';
        } elseif ($new !== '' && !filter_var($new, FILTER_VALIDATE_EMAIL)) {
            $err = 'That does not look like an email address.';
        } else {
            db()->prepare('UPDATE admins SET email = ?, reset_hash = NULL, reset_expires = NULL WHERE id = ?')->execute([$new === '' ? null : $new, $admin['id']]);
            $msg = $new === '' ? 'Recovery email removed.' : 'Recovery email saved.';
        }
    } elseif ($act === 'start' && !$enabled) {
        $_SESSION['mfa_setup_secret'] = fs_totp_new_secret();
    } elseif ($act === 'confirm' && !$enabled && !empty($_SESSION['mfa_setup_secret'])) {
        if (fs_totp_verify($_SESSION['mfa_setup_secret'], (string)($_POST['code'] ?? ''))) {
            db()->prepare('UPDATE admins SET totp_secret = ? WHERE id = ?')->execute([$_SESSION['mfa_setup_secret'], $admin['id']]);
            unset($_SESSION['mfa_setup_secret']);
            fs_admin_forget_all((int)$admin['id']); // remembered devices must pass the new code
            $enabled = true; $msg = 'Two-factor sign-in is now on.';
        } else { $err = 'That code did not match. Check the time on your phone and try again.'; }
    } elseif ($act === 'disable' && $enabled) {
        $s = db()->prepare('SELECT totp_secret FROM admins WHERE id = ?'); $s->execute([$admin['id']]);
        if (fs_totp_verify((string)$s->fetchColumn(), (string)($_POST['code'] ?? ''))) {
            db()->prepare('UPDATE admins SET totp_secret = NULL WHERE id = ?')->execute([$admin['id']]);
            $enabled = false; $msg = 'Two-factor sign-in is now off.';
        } else { $err = 'That code did not match, so it stays on.'; }
    }
}
$setup = $_SESSION['mfa_setup_secret'] ?? null;
$q = db()->prepare('SELECT email FROM admins WHERE id = ?');
$q->execute([$admin['id']]);
$recovery = (string)$q->fetchColumn();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>FreshSupply Admin: My account</title>
  <?= fs_brand_icons() ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/admin-app.css">
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
<style>
.sec-card{max-width:560px}
.sec-card p{line-height:1.55;color:var(--fs-ink-2)}
.sec-card code{background:var(--fs-surface-2);color:var(--fs-ink);padding:2px 6px;border-radius:6px;word-break:break-all}
.sec-card input[type=text]{min-height:44px;padding:0 12px;font-size:16px;width:180px;max-width:100%}
.sec-card form{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.sec-card button{min-height:44px;padding:0 18px}
.sec-card .setup-key{font-size:18px;letter-spacing:1px}
.sec-card input[type=email],.sec-card input[type=password]{min-height:44px;padding:0 12px;font-size:16px;width:100%}
.sec-card + .sec-card{margin-top:14px}
</style></head><body>
<?php adminThemeInit(); ?>
<?php adminChrome('security', 'My account', $admin); ?>
<div class="app-content"><?php adminHelp('security'); ?>
<div class="card sec-card">
<h2>Two-step sign-in</h2>
<?php if ($msg): ?><div class="app-alert app-alert-success" role="status"><?= $h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="app-alert app-alert-error" role="alert"><?= $h($err) ?></div><?php endif; ?>
<?php if ($enabled): ?>
  <p>Two-factor sign-in is <strong>on</strong> for <?= $h($admin['username']) ?>. To turn it off, enter a current code.</p>
  <form method="post"><input type="hidden" name="act" value="disable"><input type="text" name="code" inputmode="numeric" maxlength="7" placeholder="6-digit code" aria-label="6-digit code" autocomplete="one-time-code"> <button class="btn-outline">Turn off</button></form>
<?php elseif ($setup): ?>
  <p>1. In your authenticator app choose <em>Add account</em> and <em>Enter a setup key</em>.<br>2. Account: <code><?= $h($admin['username']) ?></code>, key (time based):</p>
  <p><code class="setup-key"><?= $h(chunk_split($setup, 4, ' ')) ?></code></p>
  <p>3. Type the 6-digit code the app shows:</p>
  <form method="post"><input type="hidden" name="act" value="confirm"><input type="text" name="code" inputmode="numeric" maxlength="7" placeholder="6-digit code" aria-label="6-digit code" autocomplete="one-time-code"> <button class="btn-green">Turn on</button></form>
<?php else: ?>
  <p>Two-factor sign-in is <strong>off</strong>. When on, signing in needs your password and a 6-digit code from an app on your phone, so a stolen password alone is not enough.</p>
  <p>Keep a second way back in: ask whoever manages the database to clear <code>totp_secret</code> if you lose your phone.</p>
  <form method="post"><input type="hidden" name="act" value="start"><button class="btn-green">Set up two-factor</button></form>
<?php endif; ?>
</div>
<div class="card sec-card">
<h2>Change my password</h2>
<form method="post"><input type="hidden" name="act" value="password">
  <input type="password" name="password" placeholder="Current password" aria-label="Current password" autocomplete="current-password" required>
  <input type="password" name="new_password" placeholder="New password (10 or more characters)" aria-label="New password" autocomplete="new-password" minlength="10" required>
  <button class="btn-green">Change password</button></form>
</div>
<div class="card sec-card">
<h2>Password recovery email</h2>
<p><?= $recovery !== '' ? 'Reset links for ' . $h($admin['username']) . ' go to <strong>' . $h($recovery) . '</strong>.' : 'No address is set, so reset links go to the shop\'s own email.' ?></p>
<form method="post"><input type="hidden" name="act" value="email">
  <input type="email" name="email" value="<?= $h($recovery) ?>" placeholder="your@email.com" aria-label="Recovery email" autocomplete="email" maxlength="190">
  <input type="password" name="password" placeholder="Your current password" aria-label="Your current password" autocomplete="current-password" required>
  <button class="btn-green">Save email</button></form>
</div></div>
<?php adminThemeScript(); ?>
</body></html>
