<?php
/**
 * FreshSupply — login.php
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';

if (isAnyUserLoggedIn()) { header('Location: index.php'); exit; }

$error      = $_GET['error']    ?? '';
$reset      = $_GET['reset']    ?? '';
$defaultTab = $_GET['tab']      ?? 'public';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#065F46">
  <link rel="manifest" href="<?= htmlspecialchars(assetUrl('manifest.json', true)) ?>">
  <link rel="apple-touch-icon" href="<?= htmlspecialchars(assetUrl('assets/images/icons/apple-touch-icon.png', true)) ?>">
  <title>FreshSupply | Login</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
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

    /* ── Card ── */
    .auth-card {
      width: 100%;
      max-width: 440px;
      background: #fff;
      border-radius: 20px;
      padding: 32px 28px 28px;
      }

    /* ── Logo ── */
    .auth-logo {
      display: flex;
      align-items: center;
      gap: 10px;
      justify-content: center;
      margin-bottom: 24px;
    }
    .auth-logo-icon {
      width: 44px; height: 44px;
      background: var(--fs-leaf);
      border-radius: 12px;
      display: flex; align-items: center; justify-content: center;
    }
    .auth-logo-text { font-size: 22px; font-weight: 700; letter-spacing: -0.3px; }
    .auth-logo-text span { color: var(--fs-leaf); }

    /* ── Tabs ── */
    .auth-tabs {
      display: flex;
      background: var(--fs-surface-2);
      border-radius: 12px;
      padding: 4px;
      gap: 4px;
      margin-bottom: 24px;
    }
    .auth-tab {
      flex: 1; height: 38px;
      border: none; border-radius: 9px;
      font-family: var(--fs-font-body);
      font-size: 13px; font-weight: 600;
      cursor: pointer; transition: 0.2s;
      background: transparent; color: var(--fs-ink-3);
    }
    .auth-tab.active {
      background: var(--fs-surface); color: var(--fs-ink);
      }

    /* ── Tab panels ── */
    .tab-panel { display: none; }
    .tab-panel.active { display: block; }

    /* ── Input group ── */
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
    .auth-input.error { border-color: #A5281B; }
    .auth-input.error:focus { }
    .auth-input::placeholder { color: var(--fs-ink-3); font-weight: 400; }

    /* Password wrap */
    .auth-password-wrap { position: relative; }
    .auth-eye-btn {
      position: absolute; right: 12px; top: 50%;
      transform: translateY(-50%);
      background: none; border: none; cursor: pointer;
      color: var(--fs-ink-3); padding: 4px;
      display: flex; align-items: center;
    }
    .auth-eye-btn:hover { color: var(--fs-ink); }

    /* ── Error box ── */
    .auth-error {
      display: none;
      background: #FBEAE7; border: 1px solid #EBC4BE;
      color: #A5281B; font-size: 13px; font-weight: 500;
      padding: 10px 14px; border-radius: 10px;
      margin-bottom: 14px; align-items: center; gap: 8px;
    }
    .auth-error.show { display: flex; }

    /* ── Remember checkbox ── */
    .auth-remember {
      display: flex; align-items: center; gap: 10px;
      margin-top: 14px; cursor: pointer;
      font-size: 13px; color: var(--fs-ink-2); font-weight: 500;
      user-select: none;
    }
    .auth-remember input[type="checkbox"] { position: absolute; opacity: 0; width: 20px; height: 20px; margin: 0; }
    .auth-remember { position: relative; }
    .auth-remember input:focus-visible ~ .auth-remember-box { outline: 3px solid var(--fs-leaf-tint); outline-offset: 1px; border-color: var(--fs-leaf); }
    .auth-remember-box {
      width: 20px; height: 20px; border-radius: 6px;
      border: 2px solid #C4BBA6; background: #fff;
      flex-shrink: 0; display: flex; align-items: center; justify-content: center;
      transition: border-color 0.18s, background 0.18s;
    }
    .auth-remember input:checked ~ .auth-remember-box {
      background: var(--fs-leaf); border-color: var(--fs-leaf);
    }

    /* ── Main button ── */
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

    /* ── Guest button ── */
    .auth-guest-btn {
      display: flex; align-items: center; justify-content: center; gap: 8px;
      width: 100%; height: 46px; border-radius: 12px;
      border: 1.5px dashed #C4BBA6;
      background: transparent; color: var(--fs-ink-2);
      font-family: var(--fs-font-body); font-size: 14px; font-weight: 500;
      cursor: pointer; transition: 0.2s; margin-top: 10px;
    }
    .auth-guest-btn:hover {
      border-color: #4F7F5A; color: var(--fs-leaf); background: var(--fs-leaf-tint);
    }

    /* ── Divider ── */
    .auth-divider {
      display: flex; align-items: center; gap: 10px;
      font-size: 12px; color: var(--fs-ink-3); margin: 14px 0;
    }
    .auth-divider::before,
    .auth-divider::after { content: ''; flex: 1; height: 1px; background: var(--fs-line); }

    /* ── Forgot password link ── */
    .forgot-link {
      display: block;
      text-align: right;
      font-size: 12.5px;
      font-weight: 500;
      color: var(--fs-leaf);
      text-decoration: none;
      margin-top: 4px;
      cursor: pointer;
      transition: color 0.2s;
      background: none; border: 0; padding: 0; font-family: inherit;
    }
    .auth-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-top: 12px; }
    .auth-row .auth-remember, .auth-row .forgot-link { margin-top: 0; }
    .req { color: var(--fs-danger); font-weight: 700; }
    body.dark-mode .req, body.dark-mode .auth-field-error { color: #F2A59C; }
    .auth-hint { font-size: 11.5px; font-weight: 400; color: var(--fs-ink-3); margin-left: 4px; }
    .auth-field-error { font-size: 12px; font-weight: 500; color: var(--fs-danger); margin-top: 4px; }
    .auth-title { font-size: 16px; font-weight: 700; margin: 0 0 14px; color: var(--fs-ink); }
    .auth-consent { font-size: 11.5px; line-height: 1.45; text-align: center; color: var(--fs-ink-3); margin-top: 12px; }
    .auth-consent a { color: var(--fs-leaf); font-weight: 600; white-space: nowrap; }
    .forgot-link:hover { color: var(--fs-leaf-dark); text-decoration: underline; }

    /* ── Forgot password form ── */
    .forgot-back-link {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 13px;
      color: var(--fs-ink-2);
      cursor: pointer;
      margin-bottom: 18px;
      border: none;
      background: none;
      font-family: var(--fs-font-body);
      padding: 0;
      font-weight: 500;
      transition: color 0.2s;
    }
    .forgot-back-link:hover { color: var(--fs-ink); }

    .forgot-desc {
      font-size: 13px;
      color: var(--fs-ink-2);
      margin-bottom: 18px;
      line-height: 1.5;
    }

    /* ── Forgot success ── */
    .forgot-success {
      display: none;
      background: var(--fs-leaf-tint); border: 1px solid var(--fs-line);
      border-radius: 12px; padding: 20px;
      text-align: center;
    }
    .forgot-success.show { display: block; }
    .forgot-success h4 { font-size: 16px; font-weight: 700; color: var(--fs-leaf); margin-bottom: 8px; }
    .forgot-success p  { font-size: 13px; color: var(--fs-leaf); }

    /* ── Help text ── */
    .auth-help {
      text-align: center; font-size: 12.5px;
      color: var(--fs-ink-3); margin-top: 18px; line-height: 1.6;
    }
    /* ── Dialog styling (standalone page, no base.css loaded) ── */
    .fs-dialog-backdrop { position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:10000;opacity:0;pointer-events:none;transition:opacity 0.22s ease;backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px); }
    .fs-dialog-backdrop.visible { opacity:1;pointer-events:auto; }
    .fs-dialog { position:fixed;top:50%;left:50%;transform:translate(-50%,-48%) scale(0.94);z-index:10001;background:#fff;border-radius:20px;padding:28px 24px 22px;width:min(88vw,360px);text-align:center;opacity:0;pointer-events:none;transition:opacity 0.22s ease,transform 0.22s cubic-bezier(0.34,1.56,0.64,1); }
    .fs-dialog.visible { opacity:1;pointer-events:auto;transform:translate(-50%,-50%) scale(1); }
    .fs-dialog-icon { width:56px;height:56px;border-radius:50%;background:#FBEAE7;color:#A5281B;display:flex;align-items:center;justify-content:center;margin:0 auto 16px; }
    .fs-dialog-title { font-size:17px;font-weight:700;color:var(--fs-ink);margin:0 0 8px; }
    .fs-dialog-msg { font-size:13.5px;color:var(--fs-ink-2);line-height:1.55;margin:0 0 22px; }
    .fs-dialog-actions { display:flex;gap:10px; }
    .fs-dialog-btn { flex:1;height:46px;border-radius:12px;border:none;font-family:'Source Sans 3',sans-serif;font-size:14px;font-weight:600;cursor:pointer;transition:0.2s; }
    .fs-dialog-confirm { color:#fff; }
    .fs-dialog-confirm:hover { opacity:0.9; }

    .auth-link-btn {
      background: none; border: none; color: var(--fs-leaf);
      font-weight: 600; cursor: pointer; font-size: 13px;
      font-family: var(--fs-font-body); padding: 0;
    }
    .auth-link-btn:hover { text-decoration: underline; }

    /* ── Spinner ── */
    .spin {
      width: 18px; height: 18px;
      border: 2.5px solid rgba(255,255,255,0.4);
      border-top-color: #fff; border-radius: 50%;
      animation: spin 0.65s linear infinite; display: none;
    }
    .spin.on { display: block; }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* ── Verify notice ── */
    .verify-notice {
      background: var(--fs-leaf-tint); border: 1px solid #CFDCC7;
      border-radius: 12px; padding: 16px 18px;
      text-align: center; display: none; margin-top: 12px;
    }
    .verify-notice.show { display: block; }
    .verify-notice h4 { font-size: 15px; font-weight: 700; color: var(--fs-leaf); margin-bottom: 6px; }
    .verify-notice p  { font-size: 13px; color: var(--fs-leaf); }

    /* ── Register success ── */
    .reg-success {
      background: var(--fs-leaf-tint); border: 1px solid var(--fs-line);
      border-radius: 12px; padding: 20px;
      text-align: center; display: none;
    }
    .reg-success.show { display: block; }
    .reg-success h4 { font-size: 16px; font-weight: 700; color: var(--fs-leaf); margin-bottom: 8px; }
    .reg-success p  { font-size: 13px; color: var(--fs-leaf); }

    /* ── Error token notice ── */
    .token-error {
      background: #FBEAE7; border: 1px solid #EBC4BE;
      border-radius: 12px; padding: 14px;
      text-align: center; font-size: 13px; color: #A5281B;
      font-weight: 500; margin-bottom: 16px;
    }

    /* Demo credentials */
    .demo-creds {
      background: #EEF3E9; border: 1px solid var(--fs-line);
      border-radius: 12px; padding: 14px 16px;
      margin-bottom: 18px; font-size: 12.5px; color: var(--fs-leaf);
    }
    .demo-creds-title {
      font-weight: 700; font-size: 13px; margin-bottom: 8px;
      display: flex; align-items: center; gap: 6px;
    }
    .demo-creds-row {
      display: flex; align-items: center; justify-content: space-between;
      gap: 8px; padding: 6px 0; border-top: 1px solid var(--fs-leaf-tint);
    }
    .demo-creds-row:first-of-type { border-top: none; }
    .demo-creds-row span { line-height: 1.4; }
    .demo-fill-btn {
      flex-shrink: 0; background: #fff; border: 1px solid var(--fs-line);
      color: var(--fs-leaf); font-family: var(--fs-font-body);
      font-size: 11px; font-weight: 600; padding: 5px 10px;
      border-radius: 7px; cursor: pointer; transition: 0.15s;
    }
    .demo-fill-btn:hover { background: var(--fs-leaf-tint); }
  </style>
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-design.css', true)) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-premium.css', true)) ?>">
</head>
<body class="fs-auth">
  <script>try{if(localStorage.getItem('fs_dark_mode')==='1')document.body.classList.add('dark-mode');}catch(e){}</script>

<div class="auth-card">

  <!-- Logo -->
  <div class="auth-logo">
    <div class="auth-logo-icon">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
           stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M12 22V12"/>
        <path d="M12 12C12 12 6 9 4 3c4 0 8 3 8 9z"/>
        <path d="M12 12c0 0 6-3 8-9-4 0-8 3-8 9z"/>
      </svg>
    </div>
    <span class="auth-logo-text">Fresh<span>Supply</span></span>
  </div>

  <!-- Customer Login -->

  <?php if ($error === 'expired_token'): ?>
  <div class="token-error">Verification link expired. Please register again or request a new link.</div>
  <?php endif; ?>

  <?php if ($reset === '1'): ?>
  <div style="background:var(--fs-leaf-tint);border:1px solid var(--fs-line);border-radius:12px;padding:16px;text-align:center;margin-bottom:16px;">
    <h4 style="font-size:15px;font-weight:700;color:var(--fs-leaf);margin:0 0 4px;">Password Reset Successful</h4>
    <p style="font-size:13px;color:var(--fs-leaf);margin:0;">Your password has been updated. Please login with your new password.</p>
  </div>
  <?php endif; ?>



  <!-- ══ LOGIN FORM ══════════════════════════════════════════════ -->
  <div id="pub-login-form">

      <div class="auth-error" id="pubLoginError">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span id="pubLoginErrorMsg"></span>
      </div>

      <form id="pubLoginFormEl" onsubmit="pubLogin();return false;" novalidate>
      <div class="auth-input-group">
        <label class="auth-label" for="pubEmail">Email Address <span class="req" aria-hidden="true">*</span></label>
        <input type="email" class="auth-input" id="pubEmail" name="email"
               placeholder="your@email.com" autocomplete="email" inputmode="email"
               autocapitalize="none" spellcheck="false" aria-required="true">
      </div>

      <div class="auth-input-group">
        <label class="auth-label" for="pubPassword">Password <span class="req" aria-hidden="true">*</span></label>
        <div class="auth-password-wrap">
          <input type="password" class="auth-input" id="pubPassword" name="password"
                 placeholder="Your password" autocomplete="current-password" aria-required="true">
          <button class="auth-eye-btn" onclick="togglePwd('pubPassword')" type="button" aria-label="Toggle password visibility">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
      </div>

      <div class="auth-row">
      <label class="auth-remember">
        <input type="checkbox" id="pubRemember" name="remember" checked>
        <span class="auth-remember-box">
          <svg width="11" height="11" viewBox="0 0 12 12" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="2 6 5 9 10 3"/></svg>
        </span>
        Keep me logged in
      </label>
      <button type="button" class="forgot-link" onclick="showForgotPassword()">Forgot password?</button>
      </div>

      <button type="submit" class="auth-btn" id="pubLoginBtn">
        <span id="pubLoginTxt">Login</span>
        <div class="spin" id="pubLoginSpinner" aria-hidden="true"></div>
      </button>
      </form>

      <!-- Verify notice -->
      <div class="verify-notice" id="pubVerifyNotice">
        <h4>Verify your email</h4>
        <p>Check your inbox/spam and click the verification link.<br>
          <button onclick="resendVerify()" class="auth-link-btn" style="margin-top:6px;" aria-label="Resend verification email">
            Resend verification email
          </button>
        </p>
      </div>

      <div class="auth-divider">or</div>

      <!-- Guest button -->
      <button class="auth-guest-btn" onclick="guestMode()" aria-label="Continue without logging in">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        Continue as guest
      </button>

      <p style="text-align:center;font-size:13px;color:var(--fs-ink-3);margin-top:16px;">
        Don't have an account?
        <button onclick="showRegister()" class="auth-link-btn" aria-label="Create a new account">Sign Up</button>
      </p>

    </div><!-- /pub-login-form -->

    <!-- REGISTER FORM -->
    <div id="pub-register-form" style="display:none;">

      <h3 class="auth-title">Create Account</h3>

      <div class="auth-error" id="pubRegError">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span id="pubRegErrorMsg"></span>
      </div>

      <form id="pubRegFormEl" onsubmit="pubRegister();return false;" novalidate>
      <div class="auth-input-group">
        <label class="auth-label" for="regName">Full Name <span class="req" aria-hidden="true">*</span></label>
        <input type="text" class="auth-input" id="regName" name="name" placeholder="Your full name" autocomplete="name" aria-required="true">
      </div>
      <div class="auth-input-group">
        <label class="auth-label" for="regEmail">Email Address <span class="req" aria-hidden="true">*</span></label>
        <input type="email" class="auth-input" id="regEmail" name="email" placeholder="your@email.com" autocomplete="email" inputmode="email" autocapitalize="none" spellcheck="false" aria-required="true">
      </div>
      <div class="auth-input-group">
        <label class="auth-label" for="regPhone">Mobile Number <span class="req" aria-hidden="true">*</span></label>
        <input type="tel" class="auth-input" id="regPhone" name="phone" placeholder="10-digit mobile number" maxlength="10" inputmode="numeric" autocomplete="tel-national" aria-required="true">
      </div>
      <div class="auth-input-group">
        <label class="auth-label" for="regPassword">Password <span class="req" aria-hidden="true">*</span><span class="auth-hint">at least 8 characters</span></label>
        <div class="auth-password-wrap">
          <input type="password" class="auth-input" id="regPassword" name="password" placeholder="Choose a password" autocomplete="new-password" aria-required="true">
          <button class="auth-eye-btn" onclick="togglePwd('regPassword')" type="button" aria-label="Toggle password visibility">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
      </div>

      <!-- Register success -->
      <div class="reg-success" id="pubRegSuccess" data-email="">
        <h4>Check your email!</h4>
        <p>We've sent a verification link.<br>Click it to activate your account.</p>
        <button type="button" onclick="resendRegVerify()" class="auth-link-btn" style="margin-top:10px;" aria-label="Resend verification email">
          Resend verification email
        </button>
      </div>

      <p class="auth-consent" id="pubRegConsent">By creating an account you agree to our
        <a href="terms.php" target="_blank" rel="noopener">Terms</a> and
        <a href="privacy-policy.php" target="_blank" rel="noopener">Privacy Policy</a>.</p>

      <button type="submit" class="auth-btn" id="pubRegBtn">
        <span id="pubRegTxt">Create Account</span>
        <div class="spin" id="pubRegSpinner" aria-hidden="true"></div>
      </button>
      </form>

      <p style="text-align:center;font-size:13px;color:var(--fs-ink-3);margin-top:14px;">
        Already have an account?
        <button onclick="showLogin()" class="auth-link-btn" aria-label="Login to existing account">Login</button>
      </p>

    </div><!-- /pub-register-form -->

    <!-- FORGOT PASSWORD FORM -->
    <div id="pub-forgot-form" style="display:none;">

      <button class="forgot-back-link" onclick="showLoginFromForgot()" aria-label="Back to login">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
        Back to Login
      </button>

      <h3 style="font-size:16px;font-weight:700;margin:0 0 6px;color:var(--fs-ink);">Forgot Password?</h3>
      <p class="forgot-desc">Enter your email address and we'll send you a link to reset your password.</p>

      <div class="auth-error" id="pubForgotError">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span id="pubForgotErrorMsg"></span>
      </div>

      <div class="forgot-success" id="pubForgotSuccess" data-email="">
        <h4>Check your email!</h4>
        <p>If that email is registered, we've sent a password reset link. Please check your inbox and spam folder.</p>
        <button onclick="resendForgotReset()" class="auth-link-btn" style="margin-top:10px;" aria-label="Resend password reset link">
          Resend reset link
        </button>
      </div>

      <form id="pubForgotFormEl" onsubmit="sendForgotPassword();return false;" novalidate>
      <div class="auth-input-group">
        <label class="auth-label" for="forgotEmail">Email Address <span class="req" aria-hidden="true">*</span></label>
        <input type="email" class="auth-input" id="forgotEmail" name="email"
               placeholder="your@email.com" autocomplete="email" inputmode="email"
               autocapitalize="none" spellcheck="false" aria-required="true">
      </div>

      <button type="submit" class="auth-btn" id="pubForgotBtn">
        <span id="pubForgotTxt">Send Reset Link</span>
        <div class="spin" id="pubForgotSpinner" aria-hidden="true"></div>
      </button>
      </form>

      <p style="text-align:center;font-size:13px;color:var(--fs-ink-3);margin-top:14px;">
        Remember your password?
        <button onclick="showLoginFromForgot()" class="auth-link-btn" aria-label="Back to login">Login</button>
      </p>

    </div><!-- /pub-forgot-form -->

</div><!-- /auth-card -->
<p class="auth-tagline">Fresh vegetables, delivered tomorrow</p>

<script>
// ── Global dialog (replaces alert()) ───────────────────────────
function showFsDialog(title, message, callback, type) {
  // Create dialog elements
  let backdrop = document.getElementById('fsLoginDialogBackdrop');
  let dialog = document.getElementById('fsLoginDialog');
  
  if (!backdrop) {
    backdrop = document.createElement('div');
    backdrop.id = 'fsLoginDialogBackdrop';
    backdrop.className = 'fs-dialog-backdrop';
    backdrop.onclick = function() { closeFsLoginDialog(); };
    document.body.appendChild(backdrop);
    
    dialog = document.createElement('div');
    dialog.id = 'fsLoginDialog';
    dialog.className = 'fs-dialog';
    dialog.innerHTML = `
      <div class="fs-dialog-icon" id="fsLoginDialogIcon">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/>
          <line x1="12" y1="16" x2="12.01" y2="16"/>
        </svg>
      </div>
      <h3 class="fs-dialog-title" id="fsLoginDialogTitle">Notice</h3>
      <p class="fs-dialog-msg" id="fsLoginDialogMsg"></p>
      <div class="fs-dialog-actions">
        <button class="fs-dialog-btn fs-dialog-confirm" id="fsLoginDialogOk" style="background:var(--green-primary);">OK</button>
      </div>`;
    document.body.appendChild(dialog);
    
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') closeFsLoginDialog();
    });
  }
  
  document.getElementById('fsLoginDialogTitle').textContent = title || 'Notice';
  document.getElementById('fsLoginDialogMsg').textContent = message || '';
  
  const okBtn = document.getElementById('fsLoginDialogOk');
  okBtn.onclick = function() { closeFsLoginDialog(); if (callback) callback(); };
  
  backdrop.classList.add('visible');
  dialog.classList.add('visible');
}

function closeFsLoginDialog() {
  const b = document.getElementById('fsLoginDialogBackdrop');
  const d = document.getElementById('fsLoginDialog');
  if (b) b.classList.remove('visible');
  if (d) d.classList.remove('visible');
}

// ── Show/hide register form ───────────────────────────────────
function showRegister() {
  document.getElementById('pub-login-form').style.display    = 'none';
  document.getElementById('pub-register-form').style.display = 'block';
}
function showLogin() {
  document.getElementById('pub-register-form').style.display = 'none';
  document.getElementById('pub-login-form').style.display    = 'block';
}

// ── Password visibility toggle ────────────────────────────────
function togglePwd(inputId) {
  const input = document.getElementById(inputId);
  input.type  = input.type === 'password' ? 'text' : 'password';
  const eye = input.parentElement.querySelector('.auth-eye-btn');
  if (eye) eye.setAttribute('aria-pressed', input.type === 'text' ? 'true' : 'false');
}

// ── Sign-up checks (the server still checks everything again) ──
const REG_RULES = {
  regName:     v => v.trim().length >= 2 ? '' : 'Enter your full name.',
  regEmail:    v => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()) ? '' : 'Enter a valid email, like name@gmail.com.',
  regPhone:    v => /^\d{10}$/.test(v) ? '' : 'Enter your 10-digit mobile number.',
  regPassword: v => v.length >= 8 ? '' : 'Use at least 8 characters.'
};
function setFieldError(input, msg) {
  const group = input.closest('.auth-input-group');
  let note = group.querySelector('.auth-field-error');
  if (!note) {
    note = document.createElement('p');
    note.className = 'auth-field-error';
    note.id = input.id + '-err';
    group.appendChild(note);
    input.setAttribute('aria-describedby', note.id);
  }
  note.textContent = msg;
  note.hidden = !msg;
  input.classList.toggle('error', !!msg);
  input.setAttribute('aria-invalid', msg ? 'true' : 'false');
}
function checkRegField(id) {
  const input = document.getElementById(id);
  const msg = REG_RULES[id](input.value);
  setFieldError(input, msg);
  return !msg;
}
Object.keys(REG_RULES).forEach(id => {
  const input = document.getElementById(id);
  input.addEventListener('blur', () => { if (input.value !== '') checkRegField(id); });
  input.addEventListener('input', () => {
    if (id === 'regPhone') input.value = input.value.replace(/\D/g, '').slice(0, 10);
    if (input.classList.contains('error')) checkRegField(id);
  });
});

// ── Guest mode ────────────────────────────────────────────────
function guestMode() {
  window.location.href = 'index.php';
}

// ── Public login ──────────────────────────────────────────────
async function pubLogin() {
  const email    = document.getElementById('pubEmail').value.trim();
  const password = document.getElementById('pubPassword').value;
  const remember = document.getElementById('pubRemember').checked;

  clearError('pubLoginError');
  if (!email || !password) { showError('pubLoginError','pubLoginErrorMsg','Please enter your email and password.'); return; }

  setBtnLoading('pubLoginBtn','pubLoginTxt','pubLoginSpinner','Logging in…');

  const form = new FormData();
  form.append('action','public_login');
  form.append('email', email);
  form.append('password', password);
  if (remember) form.append('remember_me','1');

  try {
    const res  = await fetch('api/public-auth.php', { method:'POST', body:form });
    const data = await res.json();
    if (data.success) {
      window.location.href = 'index.php';
    } else {
      if (data.needs_verify) {
        document.getElementById('pubVerifyNotice').classList.add('show');
        document.getElementById('pubVerifyNotice').dataset.email = email;
      }
      showError('pubLoginError','pubLoginErrorMsg', data.message);
      resetBtn('pubLoginBtn','pubLoginTxt','pubLoginSpinner','Login');
    }
  } catch(e) {
    showError('pubLoginError','pubLoginErrorMsg','Network error. Please try again.');
    resetBtn('pubLoginBtn','pubLoginTxt','pubLoginSpinner','Login');
  }
}

// ── Public register ───────────────────────────────────────────
async function pubRegister() {
  const name     = document.getElementById('regName').value.trim();
  const email    = document.getElementById('regEmail').value.trim();
  const phone    = document.getElementById('regPhone').value.trim();
  const password = document.getElementById('regPassword').value;

  clearError('pubRegError');
  const firstBad = Object.keys(REG_RULES).filter(id => !checkRegField(id))[0];
  if (firstBad) { document.getElementById(firstBad).focus(); return; }
  setBtnLoading('pubRegBtn','pubRegTxt','pubRegSpinner','Creating account…');

  const form = new FormData();
  form.append('action','register');
  form.append('name', name); form.append('email', email);
  form.append('phone', phone); form.append('password', password);
  form.append('confirm', password); // one password box: the server's match check is satisfied

  try {
    const res  = await fetch('api/public-auth.php', { method:'POST', body:form });
    const data = await res.json();
    if (data.success) {
      document.getElementById('pubRegSuccess').classList.add('show');
      document.getElementById('pubRegSuccess').dataset.email = email;
      document.getElementById('pubRegBtn').style.display = 'none';
      document.getElementById('pubRegConsent').style.display = 'none';
      document.querySelectorAll('#pubRegFormEl .auth-input-group').forEach(g => { g.style.display = 'none'; });
    } else {
      showError('pubRegError','pubRegErrorMsg', data.message);
      resetBtn('pubRegBtn','pubRegTxt','pubRegSpinner','Create Account');
    }
  } catch(e) {
    showError('pubRegError','pubRegErrorMsg','Network error. Please try again.');
    resetBtn('pubRegBtn','pubRegTxt','pubRegSpinner','Create Account');
  }
}

// ── Resend verify (from login form) ───────────────────────────
async function resendVerify() {
  const email = document.getElementById('pubEmail').value.trim()
             || document.getElementById('pubVerifyNotice').dataset.email || '';
  if (!email) { showFsDialog('Missing Email', 'Please enter your email address first.'); return; }
  const form = new FormData();
  form.append('action','resend_verify'); form.append('email', email);
  const res  = await fetch('api/public-auth.php', { method:'POST', body:form });
  const data = await res.json();
  showFsDialog('Email Status', data.message);
}

// ── Resend verify (from registration success) ─────────────────
async function resendRegVerify() {
  const email = document.getElementById('pubRegSuccess').dataset.email || '';
  if (!email) { showFsDialog('Missing Email', 'No email to resend. Please register again.'); return; }
  const form = new FormData();
  form.append('action','resend_verify'); form.append('email', email);
  const res  = await fetch('api/public-auth.php', { method:'POST', body:form });
  const data = await res.json();
  showFsDialog('Email Status', data.message);
}

// ── Helpers ───────────────────────────────────────────────────
function showError(boxId, msgId, msg) {
  document.getElementById(msgId).textContent = msg;
  document.getElementById(boxId).classList.add('show');
}
function clearError(boxId) {
  document.getElementById(boxId).classList.remove('show');
}
function setBtnLoading(btnId, txtId, spinnerId, msg) {
  document.getElementById(btnId).disabled    = true;
  document.getElementById(txtId).textContent = msg;
  document.getElementById(spinnerId).classList.add('on');
}
function resetBtn(btnId, txtId, spinnerId, msg) {
  document.getElementById(btnId).disabled    = false;
  document.getElementById(txtId).textContent = msg;
  document.getElementById(spinnerId).classList.remove('on');
}

// ── Resend forgot password reset link ─────────────────────────
async function resendForgotReset() {
  const email = document.getElementById('pubForgotSuccess').dataset.email || '';
  if (!email) { showFsDialog('Missing Email', 'No email to resend. Please try again.'); return; }
  const form = new FormData();
  form.append('action','forgot_password'); form.append('email', email);
  const res  = await fetch('api/public-auth.php', { method:'POST', body:form });
  const data = await res.json();
  showFsDialog('Email Status', data.message);
}

// ── Forgot password ───────────────────────────────────────────
function showForgotPassword() {
  document.getElementById('pub-login-form').style.display    = 'none';
  document.getElementById('pub-register-form').style.display = 'none';
  document.getElementById('pub-forgot-form').style.display   = 'block';
  document.getElementById('pubForgotError').classList.remove('show');
  document.getElementById('pubForgotSuccess').classList.remove('show');
}
function showLoginFromForgot() {
  document.getElementById('pub-forgot-form').style.display   = 'none';
  document.getElementById('pub-login-form').style.display    = 'block';
}

async function sendForgotPassword() {
  const email = document.getElementById('forgotEmail').value.trim();

  document.getElementById('pubForgotError').classList.remove('show');

  if (!email) {
    document.getElementById('pubForgotErrorMsg').textContent = 'Please enter your email address.';
    document.getElementById('pubForgotError').classList.add('show');
    return;
  }
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    document.getElementById('pubForgotErrorMsg').textContent = 'Please enter a valid email address.';
    document.getElementById('pubForgotError').classList.add('show');
    return;
  }

  setBtnLoading('pubForgotBtn','pubForgotTxt','pubForgotSpinner','Sending…');

  const form = new FormData();
  form.append('action','forgot_password');
  form.append('email', email);

  try {
    const res  = await fetch('api/public-auth.php', { method:'POST', body:form });
    const data = await res.json();
    if (data.success) {
      document.getElementById('pubForgotSuccess').classList.add('show');
      document.getElementById('pubForgotSuccess').dataset.email = email;
      document.getElementById('pubForgotBtn').style.display = 'none';
    } else {
      showError('pubForgotError','pubForgotErrorMsg', data.message);
      resetBtn('pubForgotBtn','pubForgotTxt','pubForgotSpinner','Send Reset Link');
    }
  } catch(e) {
    showError('pubForgotError','pubForgotErrorMsg','Network error. Please try again.');
    resetBtn('pubForgotBtn','pubForgotTxt','pubForgotSpinner','Send Reset Link');
  }
}

// login.php?signup=1 opens the Create Account form (used by the 'Create a free account' links)
if (/[?&]signup=1\b/.test(location.search)) showRegister();
</script>

</body>
</html>