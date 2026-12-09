<?php
/**
 * FreshSupply — Admin Login (MD3 Redesign)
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
        if (!adminMfaPending()) { if (!adminMfaPending()) { $error = 'Invalid username or password.'; } }
    } else {
        $error = 'Please enter both username and password.';
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>FreshSupply — Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: 'Poppins', sans-serif;
      background: linear-gradient(145deg, #F4F6F4 0%, #E8F5E9 100%);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
      -webkit-font-smoothing: antialiased;
    }
    .login-wrap {
      width: 100%;
      max-width: 400px;
      animation: fadeSlideUp 0.5s cubic-bezier(0.4, 0, 0.2, 1);
    }
    @keyframes fadeSlideUp {
      from { opacity: 0; transform: translateY(30px); }
      to { opacity: 1; transform: translateY(0); }
    }
    .login-card {
      background: #fff;
      border-radius: 24px;
      padding: 40px 28px 32px;
      box-shadow: 0 8px 32px rgba(0,0,0,0.08);
    }
    .login-brand {
      text-align: center;
      margin-bottom: 32px;
    }
    .login-brand-icon {
      width: 56px; height: 56px;
      background: linear-gradient(135deg, #2E7D32 0%, #4CAF50 100%);
      border-radius: 16px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 14px;
      box-shadow: 0 4px 12px rgba(46,125,50,0.3);
    }
    .login-brand h1 {
      font-size: 22px;
      font-weight: 700;
      color: #1F2937;
    }
    .login-brand p {
      font-size: 13px;
      color: #6B7280;
      margin-top: 4px;
    }
    .error-msg {
      background: #FEF2F2;
      color: #E53935;
      padding: 12px 16px;
      border-radius: 12px;
      font-size: 13px;
      font-weight: 500;
      margin-bottom: 20px;
      display: flex;
      align-items: center;
      gap: 8px;
      animation: shake 0.4s ease;
    }
    @keyframes shake {
      0%, 100% { transform: translateX(0); }
      25% { transform: translateX(-6px); }
      75% { transform: translateX(6px); }
    }
    .form-group {
      margin-bottom: 18px;
    }
    .form-group label {
      display: block;
      font-size: 12px;
      font-weight: 600;
      color: #6B7280;
      margin-bottom: 6px;
      letter-spacing: 0.3px;
      text-transform: uppercase;
    }
    .form-group input {
      width: 100%;
      height: 50px;
      padding: 0 16px;
      border: 2px solid #E5E7EB;
      border-radius: 12px;
      font-family: 'Poppins', sans-serif;
      font-size: 15px;
      outline: none;
      transition: all 0.2s ease;
      background: #FAFAFA;
      color: #1F2937;
    }
    .form-group input:focus {
      border-color: #2E7D32;
      background: #fff;
      box-shadow: 0 0 0 4px rgba(46,125,50,0.1);
    }
    .form-group input::placeholder { color: #9CA3AF; }
    .login-btn {
      width: 100%;
      height: 50px;
      background: linear-gradient(135deg, #2E7D32 0%, #388E3C 100%);
      color: #fff;
      border: none;
      border-radius: 12px;
      font-family: 'Poppins', sans-serif;
      font-size: 15px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s ease;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      box-shadow: 0 4px 12px rgba(46,125,50,0.3);
    }
    .login-btn:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(46,125,50,0.4); }
    .login-btn:active { transform: scale(0.98); }
    .login-hint {
      text-align: center;
      margin-top: 20px;
      font-size: 12px;
      color: #9CA3AF;
    }
    .login-hint strong {
      color: #6B7280;
      font-weight: 600;
    }
    .login-footer {
      text-align: center;
      margin-top: 24px;
    }
    .login-footer a {
      color: #9CA3AF;
      font-size: 13px;
      text-decoration: none;
      transition: color 0.2s;
    }
    .login-footer a:hover { color: #2E7D32; }
    @media (max-width: 480px) {
      .login-card { padding: 32px 20px 24px; border-radius: 20px; }
      .login-brand-icon { width: 48px; height: 48px; border-radius: 14px; }
      .login-brand h1 { font-size: 20px; }
      .form-group input { height: 46px; font-size: 14px; }
      .login-btn { height: 46px; font-size: 14px; }
    }
  </style>
</head>
<body>
  <div class="login-wrap">
    <div class="login-card">
      <div class="login-brand">
        <div class="login-brand-icon">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 22V12"/><path d="M12 12C12 12 6 9 4 3c4 0 8 3 8 9z"/>
            <path d="M12 12c0 0 6-3 8-9-4 0-8 3-8 9z"/>
          </svg>
        </div>
        <h1>FreshSupply</h1>
        <p>Sign in to your admin panel</p>
      </div>

      <?php if ($error): ?>
        <div class="error-msg">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#E53935" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>
          </svg>
          <?= htmlspecialchars($error) ?>
        </div>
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
          <input type="text" id="username" name="username" placeholder="Enter your username" autofocus autocomplete="username">
        </div>
        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" placeholder="Enter your password" autocomplete="current-password">
        </div>
        <button type="submit" class="login-btn">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/>
          </svg>
          Sign In
        </button>
      </form>
      <?php endif; ?>
</div>
    <div class="login-footer">
      <a href="../index.php">← Back to Store</a>
    </div>
  </div>
</body>
</html>
