<?php
/**
 * FreshSupply Admin Login
 * Authenticates against the `admins` table with password_hash().
 * Falls back to legacy ADMIN_PASSWORD for migration.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

if (session_status() === PHP_SESSION_NONE) session_start();

if (isAdminLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!fs_rate_limit('admin_login', fs_client_ip(), 10, 900)) {
        fs_too_many(900);
    }

    if (isset($_POST['totp_code'])) {
        if (completeAdminMfa((string)$_POST['totp_code'])) {
            header('Location: index.php');
            exit;
        }
        $error = adminMfaPending() ? 'That code is not right. Try the newest code in your authenticator app.' : 'Your sign-in timed out. Please start again.';
    } elseif ($username && $password) {
        if (loginAdmin($username, $password)) {
            header('Location: index.php');
            exit;
        }
        if ($username === 'admin' && loginAdminLegacy($password)) {
            header('Location: index.php');
            exit;
        }
        if (!adminMfaPending()) { $error = 'Invalid username or password.'; }
    } else {
        $error = 'Please enter both username and password.';
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="robots" content="noindex, nofollow">
  <title>FreshSupply Admin</title>
  <meta name="theme-color" content="#065F46">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-design.css', true)) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
</head>
<body class="admin-login">
  <script>try{if(localStorage.getItem('fs_dark_mode')==='1')document.body.classList.add('dark-mode');}catch(e){}</script>
  <main class="login-wrap">
    <div class="login-card">
      <div class="login-brand">
        <div class="login-mark" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 22V12"/><path d="M12 12C12 12 6 9 4 3c4 0 8 3 8 9z"/>
            <path d="M12 12c0 0 6-3 8-9-4 0-8 3-8 9z"/>
          </svg>
        </div>
        <div>
          <h1>FreshSupply</h1>
          <p>Admin sign in</p>
        </div>
      </div>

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
      <form method="POST" autocomplete="off">
        <div class="form-group">
          <label for="username">Username</label>
          <input type="text" id="username" name="username" autofocus autocomplete="username">
        </div>
        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" autocomplete="current-password">
        </div>
        <button type="submit" class="login-btn">Sign in</button>
      </form>
      <?php endif; ?>
    </div>
    <div class="login-footer">
      <a href="../index.php">Back to store</a>
    </div>
  </main>
</body>
</html>
