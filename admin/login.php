<?php
/**
 * FreshSupply Admin Login
 * Authenticates against the `admins` table with password_hash().
 * Falls back to legacy ADMIN_PASSWORD for migration.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/auth-shell.php';
require_once BASEPATH . '/includes/audit.php';

if (session_status() === PHP_SESSION_NONE) session_start();

if (isAdminLoggedIn()) {
    header('Location: index.php');
    exit;
}

/** Signed in: remember this device if asked, then go to the dashboard. */
function fs_admin_signed_in(bool $remember): void {
    fs_audit('admin.login', (string)($_SESSION['admin_username'] ?? ''), 'Signed in.');
    fs_admin_forget(); // never leave another account's cookie behind
    if ($remember) fs_admin_remember((int)$_SESSION['admin_id']);
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = !empty($_POST['remember']);

    if (!fs_rate_limit('admin_login', fs_client_ip(), 10, 900)) {
        fs_too_many(900);
    }

    if (isset($_POST['totp_code'])) {
        $remember = !empty($_SESSION['mfa_pending']['remember']);
        if (completeAdminMfa((string)$_POST['totp_code'])) {
            fs_admin_signed_in($remember);
        }
        $error = adminMfaPending() ? 'That code is not right. Try the newest code in your authenticator app.' : 'Your sign-in timed out. Please start again.';
    } elseif ($username && $password) {
        if (loginAdmin($username, $password)) {
            fs_admin_signed_in($remember);
        }
        if ($username === 'admin' && loginAdminLegacy($password)) {
            fs_admin_signed_in(false);
        }
        if (adminMfaPending()) {
            $_SESSION['mfa_pending']['remember'] = $remember;
        } else {
            $error = 'Invalid username or password.';
            fs_audit('admin.login_failed', mb_substr(preg_replace('/[^\w.\-@ ]/u', '', $username), 0, 50), 'Wrong username or password.', 'unknown');
        }
    } else {
        $error = 'Please enter both username and password.';
    }
}

adminAuthTop('Admin sign in');
?>
      <?php if (isset($_GET['reset'])): ?>
        <div class="ok-msg" role="status">Your password is changed. Sign in with the new one.</div>
      <?php endif; ?>
      <?php if ($error): ?>
        <div class="error-msg" role="alert"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <?php if (adminMfaPending()): ?>
      <form method="POST" autocomplete="off">
        <div class="form-group">
          <label for="totp_code">Authenticator code</label>
          <input type="text" id="totp_code" name="totp_code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" placeholder="6-digit code" autofocus autocomplete="one-time-code">
        </div>
        <button type="submit" class="login-btn">Verify and sign in</button>
      </form>
      <?php else: ?>
      <form method="POST">
        <div class="form-group">
          <label for="username">Username</label>
          <input type="text" id="username" name="username" autofocus autocomplete="username">
        </div>
        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" autocomplete="current-password">
        </div>
        <div class="login-row">
          <label class="login-remember"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
          <a href="forgot.php">Forgot password?</a>
        </div>
        <button type="submit" class="login-btn">Sign in</button>
      </form>
      <?php endif; ?>
<?php adminAuthBottom(); ?>
