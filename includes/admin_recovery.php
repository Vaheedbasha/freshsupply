<?php
/**
 * FreshSupply, admin "keep me signed in" and forgotten-password reset.
 * The columns and the table are added on first use, so no manual migration is needed.
 */
const FS_ADMIN_REMEMBER_COOKIE = 'fs_admin_remember';
const FS_ADMIN_REMEMBER_DAYS   = 14;
const FS_ADMIN_RESET_MINUTES   = 30;
const FS_ADMIN_MIN_PASSWORD    = 10;

function fs_admin_auth_schema(): void {
    static $ready = false;
    if ($ready) return;
    require_once __DIR__ . '/db.php';
    foreach (['email VARCHAR(190) NULL', 'reset_hash CHAR(64) NULL', 'reset_expires INT UNSIGNED NULL'] as $column) {
        try { db()->exec("ALTER TABLE admins ADD COLUMN $column"); } catch (Throwable $e) { /* already there */ }
    }
    db()->exec('CREATE TABLE IF NOT EXISTS admin_remember (
        selector CHAR(24) NOT NULL PRIMARY KEY,
        token_hash CHAR(64) NOT NULL,
        admin_id INT NOT NULL,
        expires_at INT UNSIGNED NOT NULL,
        INDEX idx_admin (admin_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $ready = true;
}

/* ── Keep me signed in ──
 * The cookie holds a random selector and token; the database keeps only a hash of
 * the token, so logging out or changing the password switches the cookie off.
 */
function fs_admin_cookie(string $value, int $expires): void {
    setcookie(FS_ADMIN_REMEMBER_COOKIE, $value, [
        'expires' => $expires, 'path' => '/', 'secure' => fs_is_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function fs_admin_remember(int $adminId): void {
    if ($adminId <= 0) return; // the legacy password login has no account to remember
    try {
        fs_admin_auth_schema();
        $selector = bin2hex(random_bytes(12));
        $token    = bin2hex(random_bytes(32));
        $expires  = time() + FS_ADMIN_REMEMBER_DAYS * 86400;
        db()->prepare('DELETE FROM admin_remember WHERE expires_at < ?')->execute([time()]);
        db()->prepare('INSERT INTO admin_remember (selector, token_hash, admin_id, expires_at) VALUES (?,?,?,?)')
            ->execute([$selector, hash('sha256', $token), $adminId, $expires]);
        fs_admin_cookie($selector . ':' . $token, $expires);
    } catch (Throwable $e) {
        error_log('[FreshSupply] admin remember error: ' . $e->getMessage());
    }
}

/** Sign an admin back in from the cookie. Role and active state are read fresh. */
function fs_admin_restore(): bool {
    if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', (string)($_COOKIE[FS_ADMIN_REMEMBER_COOKIE] ?? ''), $m)) return false;
    try {
        fs_admin_auth_schema();
        $q = db()->prepare('SELECT r.token_hash, a.id, a.username, a.role FROM admin_remember r
            JOIN admins a ON a.id = r.admin_id WHERE r.selector = ? AND r.expires_at > ? AND a.is_active = 1');
        $q->execute([$m[1], time()]);
        $row = $q->fetch();
        if (!$row || !hash_equals($row['token_hash'], hash('sha256', $m[2]))) return false;
        if (!headers_sent()) session_regenerate_id(true);
        fs_admin_start_session($row);
        return true;
    } catch (Throwable $e) {
        error_log('[FreshSupply] admin restore error: ' . $e->getMessage());
        return false;
    }
}

/** Forget this device. */
function fs_admin_forget(): void {
    $raw = (string)($_COOKIE[FS_ADMIN_REMEMBER_COOKIE] ?? '');
    if ($raw === '') return;
    try {
        fs_admin_auth_schema();
        db()->prepare('DELETE FROM admin_remember WHERE selector = ?')->execute([substr($raw, 0, 24)]);
    } catch (Throwable $e) {
        error_log('[FreshSupply] admin forget error: ' . $e->getMessage());
    }
    unset($_COOKIE[FS_ADMIN_REMEMBER_COOKIE]);
    if (!headers_sent()) fs_admin_cookie('', time() - 86400);
}

/** Forget every device of one admin. */
function fs_admin_forget_all(int $adminId): void {
    fs_admin_auth_schema();
    db()->prepare('DELETE FROM admin_remember WHERE admin_id = ?')->execute([$adminId]);
}

/* ── Forgotten password ── */

/** The admin's recovery email, or else the shop's own mailbox. Never an address typed by the visitor. */
function fs_admin_reset_recipient(array $admin): string {
    $candidates = [(string)($admin['email'] ?? '')];
    foreach (['ADMIN_RESET_EMAIL', 'SMTP_FROM', 'SMTP_USER'] as $name) {
        if (defined($name)) $candidates[] = (string)constant($name);
    }
    foreach ($candidates as $email) {
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) return $email;
    }
    return '';
}

/** Store a new one-time token for an admin and return it (only its hash is stored). */
function fs_admin_new_reset_token(int $adminId): string {
    fs_admin_auth_schema();
    $token = bin2hex(random_bytes(32));
    db()->prepare('UPDATE admins SET reset_hash = ?, reset_expires = ? WHERE id = ?')
        ->execute([hash('sha256', $token), time() + FS_ADMIN_RESET_MINUTES * 60, $adminId]);
    return $token;
}

/**
 * Email a reset link to an Admin. Staff passwords are reset by an Admin on the Team page, not by email.
 * The caller says the same thing either way.
 */
function fs_admin_request_reset(string $username): void {
    fs_admin_auth_schema();
    $q = db()->prepare("SELECT id, username, email FROM admins WHERE username = ? AND is_active = 1 AND role = 'full_admin' LIMIT 1");
    $q->execute([$username]);
    $admin = $q->fetch();
    if (!$admin) return;
    $to = fs_admin_reset_recipient($admin);
    if ($to === '') { error_log('[FreshSupply] admin reset: no recovery email or store email is set'); return; }

    $token = fs_admin_new_reset_token((int)$admin['id']);
    $url   = fs_site_url() . '/admin/reset.php?id=' . (int)$admin['id'] . '&token=' . $token;
    require_once __DIR__ . '/mailer.php';
    $plain = "A password reset was asked for the FreshSupply admin \"{$admin['username']}\".\r\n\r\n"
           . "Set a new password here (the link works once, for " . FS_ADMIN_RESET_MINUTES . " minutes):\r\n\r\n"
           . $url . "\r\n\r\n"
           . "If you did not ask for this, ignore this email.\r\n";
    $html = buildEmailHtml('admin_reset', htmlspecialchars($admin['username']), htmlspecialchars($url));
    sendSmtpMail($to, 'Reset your FreshSupply admin password', $plain, $html);
}

/** The admin a reset link belongs to, or null if it is wrong, used or expired. */
function fs_admin_reset_lookup(int $adminId, string $token): ?array {
    if ($adminId <= 0 || !preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    fs_admin_auth_schema();
    $q = db()->prepare("SELECT id, username, reset_hash FROM admins WHERE id = ? AND is_active = 1 AND role = 'full_admin' AND reset_expires > ?");
    $q->execute([$adminId, time()]);
    $admin = $q->fetch();
    if (!$admin || !hash_equals((string)$admin['reset_hash'], hash('sha256', $token))) return null;
    return $admin;
}

/** Set the new password. Two-factor, if on, stays on. */
function fs_admin_reset_password(int $adminId, string $token, string $password): bool {
    if (!fs_admin_reset_lookup($adminId, $token)) return false;
    $u = db()->prepare('UPDATE admins SET password_hash = ?, reset_hash = NULL, reset_expires = NULL WHERE id = ? AND reset_hash = ?');
    $u->execute([password_hash($password, PASSWORD_BCRYPT), $adminId, hash('sha256', $token)]);
    if ($u->rowCount() !== 1) return false;
    fs_admin_forget_all($adminId);
    return true;
}
