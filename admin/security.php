<?php
/**
 * FreshSupply - Admin account security: turn two-factor sign-in on or off.
 * Needs an authenticator app (Google Authenticator, Microsoft Authenticator, Authy, 1Password).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/totp.php';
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
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    if (!fs_rate_limit('admin_mfa_setup', fs_client_ip(), 10, 900)) { fs_too_many(900); }
    if ($act === 'start' && !$enabled) {
        $_SESSION['mfa_setup_secret'] = fs_totp_new_secret();
    } elseif ($act === 'confirm' && !$enabled && !empty($_SESSION['mfa_setup_secret'])) {
        if (fs_totp_verify($_SESSION['mfa_setup_secret'], (string)($_POST['code'] ?? ''))) {
            db()->prepare('UPDATE admins SET totp_secret = ? WHERE id = ?')->execute([$_SESSION['mfa_setup_secret'], $admin['id']]);
            unset($_SESSION['mfa_setup_secret']);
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
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>FreshSupply Admin: Security</title>
<style>
body{font-family:system-ui,Segoe UI,Roboto,sans-serif;background:#F4F6F4;color:#1F2937;margin:0;padding:24px}
.card{max-width:520px;margin:0 auto;background:#fff;border:1px solid #E5E7EB;border-radius:12px;padding:24px}
h1{font-size:20px;margin:0 0 12px} p{line-height:1.5;color:#4B5563} code{background:#F3F4F6;padding:2px 6px;border-radius:6px;word-break:break-all}
input[type=text]{padding:10px 12px;border:1px solid #D1D5DB;border-radius:8px;font-size:16px;width:160px}
button{padding:10px 16px;border:0;border-radius:8px;background:#2E7D32;color:#fff;font-size:15px;cursor:pointer}
.ok{color:#166534;font-weight:600}.bad{color:#B91C1C;font-weight:600}a{color:#2E7D32}
</style></head><body><div class="card">
<h1>Two-factor sign-in</h1>
<?php if ($msg): ?><p class="ok"><?= $h($msg) ?></p><?php endif; ?>
<?php if ($err): ?><p class="bad"><?= $h($err) ?></p><?php endif; ?>
<?php if ($enabled): ?>
  <p>Two-factor sign-in is <strong>on</strong> for <?= $h($admin['username']) ?>. To turn it off, enter a current code.</p>
  <form method="post"><input type="hidden" name="act" value="disable"><input type="text" name="code" inputmode="numeric" maxlength="7" placeholder="6-digit code" autocomplete="one-time-code"> <button>Turn off</button></form>
<?php elseif ($setup): ?>
  <p>1. In your authenticator app choose <em>Add account</em> and <em>Enter a setup key</em>.<br>2. Account: <code><?= $h($admin['username']) ?></code>, key (time based):</p>
  <p><code><?= $h(chunk_split($setup, 4, ' ')) ?></code></p>
  <p>3. Type the 6-digit code the app shows:</p>
  <form method="post"><input type="hidden" name="act" value="confirm"><input type="text" name="code" inputmode="numeric" maxlength="7" placeholder="6-digit code" autocomplete="one-time-code"> <button>Turn on</button></form>
<?php else: ?>
  <p>Two-factor sign-in is <strong>off</strong>. When on, signing in needs your password and a 6-digit code from an app on your phone, so a stolen password alone is not enough.</p>
  <p>Keep a second way back in: ask whoever manages the database to clear <code>totp_secret</code> if you lose your phone.</p>
  <form method="post"><input type="hidden" name="act" value="start"><button>Set up two-factor</button></form>
<?php endif; ?>
<p><a href="index.php">Back to dashboard</a></p>
</div></body></html>
