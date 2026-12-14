<?php
/**
 * FreshSupply Admin, choose a new password from an emailed link.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once __DIR__ . '/auth-shell.php';

$id    = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$error = '';

if (!fs_rate_limit('admin_reset', fs_client_ip(), 20, 3600)) {
    fs_too_many(3600);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string)($_POST['password'] ?? '');
    if (strlen($password) < FS_ADMIN_MIN_PASSWORD) {
        $error = 'Use at least ' . FS_ADMIN_MIN_PASSWORD . ' characters.';
    } elseif ($password !== (string)($_POST['confirm'] ?? '')) {
        $error = 'The two passwords do not match.';
    } elseif (fs_admin_reset_password($id, $token, $password)) {
        header('Location: login.php?reset=1');
        exit;
    }
}

$admin = fs_admin_reset_lookup($id, $token);

adminAuthTop('New password');
?>
      <?php if (!$admin): ?>
        <div class="error-msg" role="alert">This link has expired or has already been used.</div>
        <p class="login-back"><a href="forgot.php">Ask for a new link</a></p>
      <?php else: ?>
        <?php if ($error): ?><div class="error-msg" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="POST" action="reset.php">
          <input type="hidden" name="id" value="<?= $id ?>">
          <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
          <input type="text" name="username" value="<?= htmlspecialchars($admin['username']) ?>" autocomplete="username" hidden>
          <div class="form-group">
            <label for="password">New password for <?= htmlspecialchars($admin['username']) ?></label>
            <input type="password" id="password" name="password" minlength="<?= FS_ADMIN_MIN_PASSWORD ?>" required autofocus autocomplete="new-password">
          </div>
          <div class="form-group">
            <label for="confirm">Type it again</label>
            <input type="password" id="confirm" name="confirm" minlength="<?= FS_ADMIN_MIN_PASSWORD ?>" required autocomplete="new-password">
          </div>
          <button type="submit" class="login-btn">Save new password</button>
        </form>
      <?php endif; ?>
<?php adminAuthBottom(); ?>
