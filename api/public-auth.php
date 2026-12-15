<?php
/**
 * FreshSupply — api/public-auth.php
 */
header('Content-Type: application/json');
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/mailer.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ── Rate limits: slow down guessing, email bombing and fake sign-ups ──
if ($method === 'POST') {
    $ip    = fs_client_ip();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $limited = false;
    if ($action === 'public_login') {
        $limited = !fs_rate_limit('login_ip', $ip, 20, 900) || !fs_rate_limit('login_acct', $ip . '|' . $email, 8, 900);
    } elseif ($action === 'register') {
        $limited = !fs_rate_limit('register', $ip, 6, 3600);
    } elseif ($action === 'forgot_password' || $action === 'resend_verify') {
        $limited = !fs_rate_limit('mail_ip', $ip, 8, 3600) || !fs_rate_limit('mail_acct', $email, 4, 3600);
    } elseif ($action === 'reset_password') {
        $limited = !fs_rate_limit('reset', $ip, 10, 3600);
    }
    if ($limited) {
        fs_too_many(900);
    }
}

// ── Site URL — built from config, never from appBaseUrl() ──────
// appBaseUrl() returns the web path prefix (e.g. '' or '/subdir')
// We build the full URL once here so every redirect is correct
$siteUrl = fs_site_url(); // from APP_URL; never built from the Host header

// ── REGISTER ──────────────────────────────────────────────────
if ($action === 'register' && $method === 'POST') {
    $name     = trim($_POST['name']     ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = preg_replace('/\D/', '', $_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm']  ?? '';

    if (!$name || !$email || !$phone || !$password)
        exit(json_encode(['success' => false, 'message' => 'All fields are required.']));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))
        exit(json_encode(['success' => false, 'message' => 'Invalid email address.']));
    if (strlen($phone) < 10)
        exit(json_encode(['success' => false, 'message' => 'Enter a valid 10-digit phone number.']));
    if (strlen($password) < 8)
        exit(json_encode(['success' => false, 'message' => 'Password must be at least 8 characters.']));
    if ($password !== $confirm)
        exit(json_encode(['success' => false, 'message' => 'Passwords do not match.']));

    try {
        // Check duplicate
        $stmt = db()->prepare('SELECT id FROM public_users WHERE email = ? OR phone = ? LIMIT 1');
        $stmt->execute([$email, $phone]);
        if ($stmt->fetch())
            exit(json_encode(['success' => false, 'message' => 'Email or phone already registered. Please login.']));

        // Generate token
        $token   = bin2hex(random_bytes(32));
        $expires = (new DateTime('+24 hours', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
        $hash    = password_hash($password, PASSWORD_BCRYPT);

        db()->prepare(
            'INSERT INTO public_users (name,email,phone,password,email_verified,verify_token,token_expires)
             VALUES (?,?,?,?,0,?,?)'
        )->execute([$name, $email, $phone, $hash, hash('sha256', $token), $expires]);

        // Build verify URL
        $verifyUrl = $siteUrl . '/api/public-auth.php?action=verify&token=' . urlencode($token);

        // Send verification email via SMTP
        $subject  = 'Verify your FreshSupply account';
        $plainBody = "Hi {$name},\r\n\r\n"
                   . "Thank you for signing up with FreshSupply!\r\n\r\n"
                   . "Click the link below to verify your email address:\r\n\r\n"
                   . $verifyUrl . "\r\n\r\n"
                   . "This link expires in 24 hours.\r\n\r\n"
                   . "If you did not sign up, please ignore this email.\r\n\r\n"
                   . "— FreshSupply Team\r\n"
                   . SUPPLIER_PHONE;
        $htmlBody = buildEmailHtml('verify', $name, $verifyUrl);

        $result = sendSmtpMail($email, $subject, $plainBody, $htmlBody);

        // Always log result + URL for manual fallback
        file_put_contents(
            BASEPATH . '/mail-log.txt',
            date('Y-m-d H:i:s')
            . " | TO: {$email}"
            . " | SMTP: " . ($result['success'] ? 'YES' : 'NO')
            . (defined('MAIL_LOG_LINKS') && MAIL_LOG_LINKS ? " | VERIFY_URL: {$verifyUrl}" : '')
            . "\n",
            FILE_APPEND
        );

        echo json_encode([
            'success' => true,
            'message' => 'Account created! Check your email to verify. If no email, check spam.',
        ]);

    } catch (Exception $e) {
        file_put_contents(BASEPATH . '/mail-log.txt',
            date('Y-m-d H:i:s') . " | EXCEPTION: " . $e->getMessage() . "\n", FILE_APPEND);
        echo json_encode(['success' => false, 'message' => 'Registration failed. Please try again.']);
    }
    exit;
}

// ── VERIFY EMAIL ──────────────────────────────────────────────
if ($action === 'verify' && $method === 'GET') {
    // Switch away from JSON for redirect responses
    header_remove('Content-Type');
    header('Content-Type: text/html; charset=utf-8');

    $token = trim($_GET['token'] ?? '');
    if (!$token) {
        header('Location: ' . $siteUrl . '/login.php?error=invalid_token');
        exit;
    }

    try {
        $now  = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
        $stmt = db()->prepare(
            'SELECT * FROM public_users
             WHERE verify_token = ? AND token_expires > ? AND email_verified = 0 LIMIT 1'
        );
        $stmt->execute([hash('sha256', $token), $now]);
        $user = $stmt->fetch();

        if (!$user) {
            header('Location: ' . $siteUrl . '/login.php?error=expired_token');
            exit;
        }

        // Mark verified
        db()->prepare(
            'UPDATE public_users SET email_verified=1, verify_token=NULL, token_expires=NULL WHERE id=?'
        )->execute([$user['id']]);

        // Auto-login
        loginPublicUser($user);

        header('Location: ' . $siteUrl . '/index.php?verified=1');

    } catch (Exception $e) {
        file_put_contents(BASEPATH . '/mail-log.txt',
            date('Y-m-d H:i:s') . " | VERIFY EXCEPTION: " . $e->getMessage() . "\n", FILE_APPEND);
        header('Location: ' . $siteUrl . '/login.php?error=verify_failed');
    }
    exit;
}

// ── LOGIN ─────────────────────────────────────────────────────
if ($action === 'public_login' && $method === 'POST') {
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $remember = !empty($_POST['remember_me']);

    if (!$email || !$password)
        exit(json_encode(['success' => false, 'message' => 'Email and password are required.']));

    try {
        $stmt = db()->prepare('SELECT * FROM public_users WHERE email=? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password']))
            exit(json_encode(['success' => false, 'message' => 'Invalid email or password.']));

        // Said only after the right password, so it cannot be used to find out who has an account.
        if (!(int)$user['is_active'])
            exit(json_encode(['success' => false, 'message' => 'This account is switched off. Please contact us for help.']));

        if (!$user['email_verified'])
            exit(json_encode([
                'success'      => false,
                'message'      => 'Please verify your email first. Check your inbox.',
                'needs_verify' => true,
            ]));

        loginPublicUser($user, $remember);
        echo json_encode(['success' => true, 'name' => $user['name'], 'email' => $user['email']]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Login failed. Please try again.']);
    }
    exit;
}

// ── RESEND VERIFICATION ───────────────────────────────────────
if ($action === 'resend_verify' && $method === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    if (!$email)
        exit(json_encode(['success' => false, 'message' => 'Email required.']));

    try {
        $stmt = db()->prepare('SELECT * FROM public_users WHERE email=? AND email_verified=0 LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user)
            exit(json_encode(['success' => false, 'message' => 'Not found or already verified.']));

        $token   = bin2hex(random_bytes(32));
        $expires = (new DateTime('+24 hours', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
        db()->prepare('UPDATE public_users SET verify_token=?,token_expires=? WHERE id=?')
            ->execute([hash('sha256', $token), $expires, $user['id']]);

        $verifyUrl = $siteUrl . '/api/public-auth.php?action=verify&token=' . urlencode($token);

        // Resend verification via SMTP
        $subject  = 'Verify your FreshSupply account';
        $plainBody = "Hi {$user['name']},\r\n\r\nNew verification link:\r\n\r\n{$verifyUrl}\r\n\r\nExpires in 24 hours.\r\n\r\n— FreshSupply";
        $htmlBody = buildEmailHtml('resend', $user['name'], $verifyUrl);

        sendSmtpMail($email, $subject, $plainBody, $htmlBody);

        file_put_contents(BASEPATH . '/mail-log.txt',
            date('Y-m-d H:i:s') . " | RESEND TO: {$email} | URL: {$verifyUrl}\n", FILE_APPEND);

        echo json_encode(['success' => true, 'message' => 'Verification email resent!']);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to resend.']);
    }
    exit;
}

// ── FORGOT PASSWORD — request reset link ───────────────────
if ($action === 'forgot_password' && $method === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL))
        exit(json_encode(['success' => false, 'message' => 'Please enter a valid email address.']));

    try {
        $stmt = db()->prepare('SELECT * FROM public_users WHERE email=? AND is_active=1 LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Always return success to avoid leaking whether email exists
        if ($user) {
            $token   = bin2hex(random_bytes(32));
            $expires = (new DateTime('+1 hour', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
            db()->prepare('UPDATE public_users SET reset_token=?, reset_token_expires=? WHERE id=?')
                ->execute([hash('sha256', $token), $expires, $user['id']]);

            $resetUrl  = $siteUrl . '/reset-password.php?token=' . urlencode($token) . '&email=' . urlencode($email);

            // Send password reset via SMTP
            $subject  = 'Reset your FreshSupply password';
            $plainBody = "Hi {$user['name']},\r\n\r\n"
                       . "We received a request to reset your FreshSupply password.\r\n\r\n"
                       . "Click the link below to set a new password:\r\n\r\n"
                       . $resetUrl . "\r\n\r\n"
                       . "This link expires in 1 hour.\r\n\r\n"
                       . "If you did not request a password reset, please ignore this email.\r\n\r\n"
                       . "— FreshSupply Team\r\n"
                       . SUPPLIER_PHONE;
            $htmlBody = buildEmailHtml('reset', $user['name'], $resetUrl);

            $result = sendSmtpMail($email, $subject, $plainBody, $htmlBody);

            file_put_contents(
                BASEPATH . '/mail-log.txt',
                date('Y-m-d H:i:s')
                . " | FORGOT_PW TO: {$email}"
                . " | SMTP: " . ($result['success'] ? 'YES' : 'NO')
                . (defined('MAIL_LOG_LINKS') && MAIL_LOG_LINKS ? " | RESET_URL: {$resetUrl}" : '')
                . "\n",
                FILE_APPEND
            );
        } else {
            file_put_contents(
                BASEPATH . '/mail-log.txt',
                date('Y-m-d H:i:s') . " | FORGOT_PW TO: {$email} | NOT FOUND (email not registered)\n",
                FILE_APPEND
            );
        }

        echo json_encode(['success' => true, 'message' => 'If that email is registered, we\'ve sent a password reset link.']);

    } catch (Exception $e) {
        file_put_contents(BASEPATH . '/mail-log.txt',
            date('Y-m-d H:i:s') . " | FORGOT_PW EXCEPTION: " . $e->getMessage() . "\n", FILE_APPEND);
        echo json_encode(['success' => false, 'message' => 'Something went wrong. Please try again.']);
    }
    exit;
}

// ── RESET PASSWORD — set new password ────────────────────────
if ($action === 'reset_password' && $method === 'POST') {
    $token    = trim($_POST['token'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';

    if (!$token || !$email || !$password || !$confirm)
        exit(json_encode(['success' => false, 'message' => 'All fields are required.']));
    if (strlen($password) < 8)
        exit(json_encode(['success' => false, 'message' => 'Password must be at least 8 characters.']));
    if ($password !== $confirm)
        exit(json_encode(['success' => false, 'message' => 'Passwords do not match.']));

    try {
        $now  = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
        $stmt = db()->prepare(
            'SELECT id FROM public_users
             WHERE email=? AND reset_token=? AND reset_token_expires > ? AND is_active=1 LIMIT 1'
        );
        $stmt->execute([$email, hash('sha256', $token), $now]);
        $user = $stmt->fetch();

        if (!$user) {
            exit(json_encode(['success' => false, 'message' => 'This reset link has expired or is invalid.']));
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        db()->prepare(
            'UPDATE public_users SET password=?, reset_token=NULL, reset_token_expires=NULL WHERE id=?'
        )->execute([$hash, $user['id']]);

        echo json_encode(['success' => true, 'message' => 'Password reset successful! You can now login with your new password.']);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Password reset failed. Please try again.']);
    }
    exit;
}

// ── LOGOUT ────────────────────────────────────────────────────
if ($action === 'logout') {
    header_remove('Content-Type');
    logoutPublicUser();
    session_destroy();
    header('Location: ' . $siteUrl . '/login.php');
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action.']);