<?php
/**
 * FreshSupply Admin, ask for a password reset link.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once __DIR__ . '/auth-shell.php';

$sent = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    if ($username === '') {
        $error = 'Please enter your username.';
    } else {
        if (!fs_rate_limit('admin_forgot_ip', fs_client_ip(), 5, 3600)
            || !fs_rate_limit('admin_forgot_user', strtolower($username), 3, 3600)) {
            fs_too_many(3600);
        }
        try { fs_admin_request_reset($username); }
        catch (Throwable $e) { error_log('[FreshSupply] admin reset request error: ' . $e->getMessage()); }
        $sent = true; // the same answer whether or not the account exists
    }
}

adminAuthTop('Forgot password');
?>
      <?php if ($sent): ?>
        <div class="ok-msg" role="status">If that username belongs to an admin, a reset link has been emailed to its recovery address. It works for <?= FS_ADMIN_RESET_MINUTES ?> minutes. Check your spam folder too.</div>
      <?php else: ?>
        <?php if ($error): ?><div class="error-msg" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <p class="login-help">For admins: enter your username and we will email a reset link to your recovery address, or to the shop's email if you have not set one.</p>
        <p class="login-help">Staff: ask your admin to reset your password.</p>
        <form method="POST">
          <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" autofocus autocomplete="username">
          </div>
          <button type="submit" class="login-btn">Email me a reset link</button>
        </form>
      <?php endif; ?>
      <p class="login-back"><a href="login.php">Back to sign in</a></p>
<?php adminAuthBottom(); ?>
