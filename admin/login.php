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
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600&family=Source+Sans+3:wght@400;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-design.css', true)) ?>">
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body.admin-login {
      margin: 0; min-height: 100vh; padding: 20px;
      display: flex; flex-direction: column; align-items: center; justify-content: center;
      background: var(--fs-page); color: var(--fs-ink);
      font-family: 'Source Sans 3', system-ui, sans-serif; font-size: 16px; line-height: 1.5;
    }
    .login-wrap { width: 100%; max-width: 380px; }
    .login-card {
      background: var(--fs-surface); border: 1px solid var(--fs-line);
      border-radius: 10px; padding: 28px 24px 24px;
    }
    .login-brand { display: flex; align-items: center; gap: 12px; margin-bottom: 22px; }
    .login-mark {
      width: 40px; height: 40px; border-radius: 6px; background: var(--fs-leaf);
      display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
    }
    .login-brand h1 { margin: 0; font-family: 'Fraunces', serif; font-size: 22px; font-weight: 600; line-height: 1.2; color: var(--fs-ink); }
    .login-brand p { margin: 2px 0 0; font-size: 14px; color: var(--fs-ink-2); }
    .error-msg {
      background: var(--fs-danger-bg); color: var(--fs-danger);
      border: 1px solid var(--fs-danger); border-radius: 6px;
      padding: 10px 12px; font-size: 14px; font-weight: 600; margin-bottom: 16px;
    }
    .form-group { margin-bottom: 16px; }
    .form-group label { display: block; font-size: 14px; font-weight: 600; color: var(--fs-ink-2); margin-bottom: 6px; }
    .form-group input {
      width: 100%; height: 44px; padding: 0 12px;
      border: 1px solid var(--fs-line-strong); border-radius: 6px;
      background: var(--fs-surface); color: var(--fs-ink);
      font-family: inherit; font-size: 16px;
    }
    .form-group input::placeholder { color: var(--fs-ink-3); }
    .form-group input:focus { outline: 2px solid var(--fs-leaf); outline-offset: 1px; border-color: var(--fs-leaf); }
    .login-btn {
      width: 100%; height: 44px; border: 0; border-radius: 6px; cursor: pointer;
      background: var(--fs-leaf); color: #fff;
      font-family: inherit; font-size: 16px; font-weight: 700;
    }
    .login-btn:hover { background: var(--fs-leaf-dark); }
    .login-btn:focus-visible { outline: 2px solid var(--fs-ink); outline-offset: 2px; }
    body.dark-mode .login-btn { color: #14201A; }
    .login-footer { text-align: center; margin-top: 18px; }
    .login-footer a { color: var(--fs-ink-2); font-size: 14px; text-decoration: underline; text-underline-offset: 3px; }
    .login-footer a:hover { color: var(--fs-leaf); }
    @media (max-width: 480px) {
      body.admin-login { padding: 14px; justify-content: flex-start; padding-top: 12vh; }
      .login-card { padding: 22px 18px 18px; }
    }
  </style>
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
