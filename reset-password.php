<?php
/**
 * FreshSupply — reset-password.php
 * Users land here from the password reset email link.
 * Validates the token and shows a form to set a new password.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/db.php';

// If already logged in, go home
if (isAnyUserLoggedIn()) { header('Location: index.php'); exit; }

$token = trim($_GET['token'] ?? '');
$email = strtolower(trim($_GET['email'] ?? ''));
$valid = false;

if ($token && $email) {
    try {
        $now  = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
        $stmt = db()->prepare(
            'SELECT id FROM public_users
             WHERE email=? AND reset_token=? AND reset_token_expires > ? AND is_active=1 LIMIT 1'
        );
        $stmt->execute([$email, $token, $now]);
        $valid = (bool)$stmt->fetch();
    } catch (Exception $e) {
        $valid = false;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#065F46">
  <link rel="manifest" href="<?= htmlspecialchars(assetUrl('manifest.json', true)) ?>">
  <link rel="apple-touch-icon" href="<?= htmlspecialchars(assetUrl('assets/images/icons/apple-touch-icon.png', true)) ?>">
  <title>FreshSupply | Reset Password</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: var(--fs-font-body);
      background: var(--fs-surface-2);
      min-height: 100vh;
      min-height: 100dvh;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 24px 16px;
      color: var(--fs-ink);
    }
    .reset-card {
      width: 100%;
      max-width: 440px;
      background: #fff;
      border-radius: 20px;
      padding: 32px 28px 28px;
      }
    .reset-logo {
      display: flex;
      align-items: center;
      gap: 10px;
      justify-content: center;
      margin-bottom: 24px;
    }
    .reset-logo-icon {
      width: 44px; height: 44px;
      background: var(--fs-leaf);
      border-radius: 12px;
      display: flex; align-items: center; justify-content: center;
    }
    .reset-logo-text { font-size: 22px; font-weight: 700; letter-spacing: -0.3px; }
    .reset-logo-text span { color: var(--fs-leaf); }

    h2 {
      font-size: 18px;
      font-weight: 700;
      text-align: center;
      margin-bottom: 6px;
      color: var(--fs-ink);
    }
    .reset-subtitle {
      text-align: center;
      font-size: 13px;
      color: var(--fs-ink-2);
      margin-bottom: 22px;
    }

    .auth-input-group { margin-bottom: 14px; }
    .auth-label {
      display: block; font-size: 13px; font-weight: 500;
      color: var(--fs-ink-2); margin-bottom: 6px;
    }
    .auth-input {
      width: 100%; height: 46px; padding: 0 14px;
      border: 1.5px solid #C4BBA6; border-radius: 12px;
      font-family: var(--fs-font-body); font-size: 15px; font-weight: 500;
      color: var(--fs-ink); background: var(--fs-surface-2); outline: none;
      transition: border-color 0.2s;
    }
    .auth-input:focus {
      border-color: #4F7F5A; background: #fff;
      }
    .auth-input::placeholder { color: var(--fs-ink-3); font-weight: 400; }

    .auth-password-wrap { position: relative; }
    .auth-eye-btn {
      position: absolute; right: 12px; top: 50%;
      transform: translateY(-50%);
      background: none; border: none; cursor: pointer;
      color: var(--fs-ink-3); padding: 4px;
      display: flex; align-items: center;
    }
    .auth-eye-btn:hover { color: var(--fs-ink); }

    .auth-error {
      display: none;
      background: #FBEAE7; border: 1px solid #EBC4BE;
      color: #A5281B; font-size: 13px; font-weight: 500;
      padding: 10px 14px; border-radius: 10px;
      margin-bottom: 14px; align-items: center; gap: 8px;
    }
    .auth-error.show { display: flex; }

    .auth-success {
      display: none;
      background: var(--fs-leaf-tint); border: 1px solid var(--fs-line);
      color: var(--fs-leaf); font-size: 13px; font-weight: 500;
      padding: 16px 18px; border-radius: 12px;
      margin-bottom: 14px; text-align: center;
    }
    .auth-success.show { display: block; }

    .auth-btn {
      width: 100%; height: 50px;
      background: var(--fs-leaf); color: #fff;
      border: none; border-radius: 12px;
      font-family: var(--fs-font-body); font-size: 15px; font-weight: 600;
      cursor: pointer; transition: 0.2s;
      display: flex; align-items: center; justify-content: center; gap: 10px;
      margin-top: 16px;
    }
    .auth-btn:hover { background: #3D6B47; }
    .auth-btn:active { transform: scale(0.98); }
    .auth-btn:disabled { opacity: 0.55; cursor: not-allowed; }

    .spin {
      width: 18px; height: 18px;
      border: 2.5px solid rgba(255,255,255,0.4);
      border-top-color: #fff; border-radius: 50%;
      animation: spin 0.65s linear infinite; display: none;
    }
    .spin.on { display: block; }
    @keyframes spin { to { transform: rotate(360deg); } }

    .auth-help {
      text-align: center; font-size: 13px;
      color: var(--fs-ink-3); margin-top: 18px;
    }
    .auth-help a { color: var(--fs-leaf); font-weight: 600; text-decoration: none; }
    .auth-help a:hover { text-decoration: underline; }

    /* ── Expired/Invalid state ── */
    .invalid-state {
      text-align: center;
    }
    .invalid-state .icon {
      width: 56px; height: 56px;
      background: #FBEAE7;
      border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      margin: 0 auto 16px;
    }
    .invalid-state h3 { font-size: 16px; font-weight: 700; color: #A5281B; margin-bottom: 8px; }
    .invalid-state p { font-size: 13px; color: var(--fs-ink-2); margin-bottom: 16px; }
  </style>
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-design.css', true)) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-premium.css', true)) ?>">
</head>
<body class="fs-auth">
  <script>try{if(localStorage.getItem('fs_dark_mode')==='1')document.body.classList.add('dark-mode');}catch(e){}</script>

<div class="reset-card">

  <!-- Logo -->
  <div class="reset-logo">
    <div class="reset-logo-icon">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
           stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M12 22V12"/>
        <path d="M12 12C12 12 6 9 4 3c4 0 8 3 8 9z"/>
        <path d="M12 12c0 0 6-3 8-9-4 0-8 3-8 9z"/>
      </svg>
    </div>
    <span class="reset-logo-text">Fresh<span>Supply</span></span>
  </div>

  <?php if ($valid): ?>
    <!-- Valid token — show reset form -->
    <h2>Set New Password</h2>
    <p class="reset-subtitle">Enter a new password for <strong><?= htmlspecialchars($email) ?></strong></p>

    <div class="auth-error" id="resetError">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <span id="resetErrorMsg"></span>
    </div>

    <div class="auth-success" id="resetSuccess">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:4px;"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
      <span id="resetSuccessMsg">Password reset successful!</span>
    </div>

    <input type="hidden" id="resetToken" value="<?= htmlspecialchars($token) ?>">
    <input type="hidden" id="resetEmail" value="<?= htmlspecialchars($email) ?>">

    <div class="auth-input-group">
      <label class="auth-label" for="newPassword">New Password</label>
      <div class="auth-password-wrap">
        <input type="password" class="auth-input" id="newPassword" placeholder="Min. 8 characters">
        <button class="auth-eye-btn" onclick="togglePwd('newPassword')" type="button" aria-label="Toggle password visibility">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
        </button>
      </div>
    </div>

    <div class="auth-input-group">
      <label class="auth-label" for="confirmPassword">Confirm Password</label>
      <div class="auth-password-wrap">
        <input type="password" class="auth-input" id="confirmPassword" placeholder="Repeat password" onkeydown="if(event.key==='Enter') submitReset()">
        <button class="auth-eye-btn" onclick="togglePwd('confirmPassword')" type="button" aria-label="Toggle password visibility">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
        </button>
      </div>
    </div>

    <button class="auth-btn" onclick="submitReset()" id="resetBtn">
      <span id="resetTxt">Reset Password</span>
      <div class="spin" id="resetSpinner" aria-hidden="true"></div>
    </button>

    <p class="auth-help"><a href="login.php">Back to Login</a></p>

  <?php else: ?>
    <!-- Invalid/expired token -->
    <div class="invalid-state">
      <div class="icon">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#A5281B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
        </svg>
      </div>
      <h3>Invalid or Expired Link</h3>
      <p>This password reset link has expired or is invalid. Please request a new one.</p>
      <a href="login.php" class="auth-btn" style="text-decoration:none;display:inline-flex;width:auto;padding:0 24px;height:44px;margin-top:0;">Go to Login</a>
    </div>
  <?php endif; ?>

</div>

<script>
function togglePwd(inputId) {
  const input = document.getElementById(inputId);
  input.type  = input.type === 'password' ? 'text' : 'password';
}

async function submitReset() {
  const token    = document.getElementById('resetToken').value;
  const email    = document.getElementById('resetEmail').value;
  const password = document.getElementById('newPassword').value;
  const confirm  = document.getElementById('confirmPassword').value;

  document.getElementById('resetError').classList.remove('show');

  if (!password || !confirm) {
    document.getElementById('resetErrorMsg').textContent = 'Please enter and confirm your new password.';
    document.getElementById('resetError').classList.add('show');
    return;
  }
  if (password.length < 8) {
    document.getElementById('resetErrorMsg').textContent = 'Password must be at least 8 characters.';
    document.getElementById('resetError').classList.add('show');
    return;
  }
  if (password !== confirm) {
    document.getElementById('resetErrorMsg').textContent = 'Passwords do not match.';
    document.getElementById('resetError').classList.add('show');
    return;
  }

  const btn = document.getElementById('resetBtn');
  const txt = document.getElementById('resetTxt');
  const spin = document.getElementById('resetSpinner');
  btn.disabled = true;
  txt.textContent = 'Resetting…';
  spin.classList.add('on');

  const form = new FormData();
  form.append('action', 'reset_password');
  form.append('token', token);
  form.append('email', email);
  form.append('password', password);
  form.append('confirm', confirm);

  try {
    const res = await fetch('api/public-auth.php', { method: 'POST', body: form });
    const data = await res.json();
    if (data.success) {
      document.getElementById('resetSuccess').classList.add('show');
      document.getElementById('resetSuccessMsg').textContent = data.message;
      btn.style.display = 'none';
      // Redirect to login after 3 seconds
      setTimeout(() => { window.location.href = 'login.php?reset=1'; }, 3000);
    } else {
      document.getElementById('resetErrorMsg').textContent = data.message;
      document.getElementById('resetError').classList.add('show');
      btn.disabled = false;
      txt.textContent = 'Reset Password';
      spin.classList.remove('on');
    }
  } catch(e) {
    document.getElementById('resetErrorMsg').textContent = 'Network error. Please try again.';
    document.getElementById('resetError').classList.add('show');
    btn.disabled = false;
    txt.textContent = 'Reset Password';
    spin.classList.remove('on');
  }
}
</script>

</body>
</html>
