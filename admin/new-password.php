<?php
/**
 * FreshSupply Admin: set your own password.
 * Shown at the first sign-in with a password an admin made, and after an admin reset it. Nothing else opens until
 * this is done.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/audit.php';
require_once __DIR__ . '/auth-shell.php';

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isAdminLoggedIn()) { header('Location: login.php'); exit; }
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }
if (!fs_admin_must_change()) { header('Location: index.php'); exit; }

$admin = currentAdmin();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!fs_rate_limit('admin_new_password', fs_client_ip(), 20, 900)) fs_too_many(900);
    $new = (string)($_POST['password'] ?? '');
    $q = db()->prepare('SELECT password_hash FROM admins WHERE id = ?'); $q->execute([$admin['id']]);
    if (strlen($new) < FS_ADMIN_MIN_PASSWORD) $error = 'The password needs at least ' . FS_ADMIN_MIN_PASSWORD . ' characters.';
    elseif ($new !== (string)($_POST['confirm'] ?? '')) $error = 'The two passwords are not the same.';
    elseif (password_verify($new, (string)$q->fetchColumn())) $error = 'Choose a password different from the one you were given.';
    else {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        db()->prepare('UPDATE admins SET password_hash = ?, must_change = 0 WHERE id = ?')->execute([$hash, $admin['id']]);
        $remembered = !empty($_COOKIE[FS_ADMIN_REMEMBER_COOKIE]);
        fs_admin_forget_all((int)$admin['id']);
        session_regenerate_id(true);
        $_SESSION['admin_pwmark'] = fs_admin_password_mark($hash);
        $_SESSION['admin_must_change'] = false;
        if ($remembered) fs_admin_remember((int)$admin['id']);
        fs_audit('staff.password', (string)$admin['username'], 'Set their own password.');
        header('Location: index.php');
        exit;
    }
}

adminAuthTop('Set your password');
?>
      <?php if ($error): ?><div class="error-msg" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
      <p class="login-help">Hello <?= htmlspecialchars((string)$admin['username']) ?>. Choose your own password to carry on.</p>
      <form method="POST">
        <div class="form-group">
          <label for="password">New password (<?= FS_ADMIN_MIN_PASSWORD ?> or more characters)</label>
          <input type="password" id="password" name="password" required minlength="<?= FS_ADMIN_MIN_PASSWORD ?>" autocomplete="new-password" autofocus>
        </div>
        <div class="form-group">
          <label for="confirm">Type it again</label>
          <input type="password" id="confirm" name="confirm" required minlength="<?= FS_ADMIN_MIN_PASSWORD ?>" autocomplete="new-password">
        </div>
        <button type="submit" class="login-btn">Save and continue</button>
      </form>
      <p class="login-back"><a href="new-password.php?logout=1">Sign out</a></p>
<?php adminAuthBottom(); ?>
