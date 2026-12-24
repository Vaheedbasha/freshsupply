<?php
/**
 * FreshSupply — auth.php
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/admin_recovery.php';

// ── PUBLIC USER ───────────────────────────────────────────────
function isPublicLoggedIn(): bool {
    if (isset($_SESSION['pub_user_id'],$_SESSION['pub_user_name']) && ($_SESSION['user_type']??'')==='public') {
        // A session is only as good as the account behind it: deleted, disabled or unverified accounts are signed out.
        if (_publicAccountOk((int)$_SESSION['pub_user_id'])) return true;
        logoutPublicUser();
        return false;
    }
    return (bool)_resolvePublicCookie();
}
/**
 * Does this customer account still exist and may it sign in? Looked up once per request and,
 * while it passes, the name, email and phone in the session are refreshed from the database.
 * If the database cannot be reached the person stays signed in rather than everyone being logged out.
 */
function _publicAccountOk(int $id, bool $forget = false): bool {
    static $seen = [];
    if ($forget) { unset($seen[$id]); return false; }
    if (isset($seen[$id])) return $seen[$id];
    try {
        require_once BASEPATH.'/includes/db.php';
        $q = db()->prepare('SELECT name, email, phone, password FROM public_users WHERE id=? AND is_active=1 AND email_verified=1 LIMIT 1');
        $q->execute([$id]);
        $row = $q->fetch();
        if (!$row) return $seen[$id] = false;
        // A login is tied to the password it was made with: changing or resetting the password signs
        // out every other device. Logins made before this existed have no mark yet, so they get one.
        $mark = _pubPasswordMark((string)$row['password']);
        if (isset($_SESSION['pub_pwmark']) && !hash_equals((string)$_SESSION['pub_pwmark'], $mark)) return $seen[$id] = false;
        $_SESSION['pub_pwmark'] = $mark;
        $_SESSION['pub_user_name']  = $row['name'];
        $_SESSION['pub_user_email'] = $row['email'];
        $_SESSION['pub_user_phone'] = $row['phone'];
        return $seen[$id] = true;
    } catch (Throwable $e) {
        error_log('[FreshSupply] account check failed: ' . $e->getMessage());
        return true;
    }
}
function _pubPasswordMark(string $passwordHash): string {
    return substr(hash_hmac('sha256', $passwordHash, 'fs-session-mark'), 0, 24);
}
function currentPublicUser(): ?array {
    if (!isPublicLoggedIn()) return null;
    return ['id'=>$_SESSION['pub_user_id'],'name'=>$_SESSION['pub_user_name'],
            'email'=>$_SESSION['pub_user_email']??'','phone'=>$_SESSION['pub_user_phone']??'','type'=>'public'];
}
function loginPublicUser(array $user, bool $remember=false): void {
    session_regenerate_id(true);
    unset($_SESSION['hotel_id'],$_SESSION['hotel_name'],$_SESSION['phone'],$_SESSION['contact']);
    $_SESSION['pub_user_id']=$user['id']; $_SESSION['pub_user_name']=$user['name'];
    $_SESSION['pub_user_email']=$user['email']; $_SESSION['pub_user_phone']=$user['phone'];
    $_SESSION['user_type']='public';
    if (isset($user['password'])) $_SESSION['pub_pwmark'] = _pubPasswordMark((string)$user['password']); else unset($_SESSION['pub_pwmark']);
    _publicAccountOk((int)$user['id'], true); // check this account afresh on the next request
    if ($remember && isset($user['password'])) {
        $hash='pub:'.$user['id'].':'.hash_hmac('sha256',$user['email'].$user['id'],$user['password']);
        setcookie(REMEMBER_COOKIE,$hash,['expires'=>time()+(REMEMBER_DAYS*86400),'path'=>'/','httponly'=>true,'samesite'=>'Lax']);
    }
}
function _resolvePublicCookie(): ?array {
    if (empty($_COOKIE[REMEMBER_COOKIE])) return null;
    $token=$_COOKIE[REMEMBER_COOKIE];
    if (strpos($token,'pub:')!==0) return null;
    $parts=explode(':',$token,3); if (count($parts)!==3) return null;
    [,$userId,$hash]=$parts;
    try {
        require_once BASEPATH.'/includes/db.php';
        $stmt=db()->prepare('SELECT * FROM public_users WHERE id=? AND is_active=1 AND email_verified=1 LIMIT 1');
        $stmt->execute([(int)$userId]); $user=$stmt->fetch(); if (!$user) return null;
        $expected=hash_hmac('sha256',$user['email'].$user['id'],$user['password']);
        if (!hash_equals($expected,$hash)) return null;
        loginPublicUser($user); return $user;
    } catch (Exception $e) { return null; }
}
function logoutPublicUser(): void {
    if (isset($_SESSION['pub_user_id'])) _publicAccountOk((int)$_SESSION['pub_user_id'], true);
    unset($_SESSION['pub_pwmark'],$_SESSION['pub_user_id'],$_SESSION['pub_user_name'],$_SESSION['pub_user_email'],$_SESSION['pub_user_phone'],$_SESSION['user_type']);
    // Headers are already gone when a page notices mid-way that the account is deleted; the cookie is harmless then
    // because it can only restore an account that still exists.
    if (!headers_sent()) setcookie(REMEMBER_COOKIE,'',['expires'=>time()-86400,'path'=>'/','httponly'=>true,'samesite'=>'Lax']);
}

/**
 * The customer's "Log out": everything about the customer goes, but someone signed in to the admin in the same
 * browser stays signed in there (the two share one session).
 */
function fs_end_customer_session(): void {
    logoutPublicUser();
    $_SESSION = array_intersect_key($_SESSION, array_flip(['admin_auth', 'admin_id', 'admin_username', 'admin_role', 'admin_access', 'admin_must_change', 'admin_pwmark']));
    session_regenerate_id(true);
}

// ── SHARED ────────────────────────────────────────────────────
function isAnyUserLoggedIn(): bool { return isPublicLoggedIn(); }
function requirePublicLogin(): void {
    if (!isPublicLoggedIn()) { header('Location: login.php'); exit; }
}
/** Order owner key stored in orders.hotel_id (public users use PUB{id}) */
function publicOrderKey(int $userId): string { return 'PUB' . $userId; }
function orderOwnerKey(): ?string {
    if (isPublicLoggedIn()) return publicOrderKey((int)currentPublicUser()['id']);
    return null;
}
function orderOwnerProfile(): ?array {
    if (isPublicLoggedIn()) {
        $u = currentPublicUser();
        return ['hotel_id' => publicOrderKey((int)$u['id']), 'hotel_name' => $u['name'], 'contact' => $u['phone']];
    }
    return null;
}
function isOrderEditable(string $createdAt): bool {
    $utc=new DateTimeZone('UTC'); $ist=new DateTimeZone('Asia/Kolkata');
    $orderDt=(new DateTime($createdAt,$utc))->setTimezone($ist);
    $now=new DateTime('now',$ist);
    $cutoff=new DateTime($now->format('Y-m-d').' '.ORDER_EDIT_CUTOFF,$ist);
    return ($orderDt->format('Y-m-d')===$now->format('Y-m-d'))&&($now<$cutoff);
}

/**
 * Check if an order can be cancelled (within 30 minutes of placing).
 */
function isOrderCancellable(string $createdAt): bool {
    $utc = new DateTimeZone('UTC');
    $ist = new DateTimeZone('Asia/Kolkata');
    $orderDt = (new DateTime($createdAt, $utc))->setTimezone($ist);
    $now = new DateTime('now', $ist);
    $diff = $orderDt->diff($now);
    $minutes = $diff->days * 1440 + $diff->h * 60 + $diff->i;
    return $minutes <= 30 && $orderDt->format('Y-m-d') === $now->format('Y-m-d');
}

// ══════════════════════════════════════════════════════════════
// ADMIN AUTH — Role-Based Access (admins table)
// ══════════════════════════════════════════════════════════════

/** Check if an admin is logged in, signing a remembered device back in if needed. */
function isAdminLoggedIn(): bool {
    if (!empty($_SESSION['admin_auth']) && isset($_SESSION['admin_id']) && !empty($_SESSION['admin_role'])) {
        // Same rule as customers: an admin who was removed or switched off loses access straight away,
        // and a changed role takes effect on the next page.
        $state = _adminAccountState((int)$_SESSION['admin_id']);
        if ($state === 'ok') return true;
        if ($state === 'gone') logoutAdmin();
        return false;
    }
    return !empty($_COOKIE[FS_ADMIN_REMEMBER_COOKIE]) && fs_admin_restore();
}
/** 'ok' (active, session refreshed), 'gone' (missing or switched off) or 'error' (database unreachable: refuse this request only). */
function _adminAccountState(int $id): string {
    // The old password-only login (id 0) has no row in the admins table. It stays valid for as long as
    // ALLOW_LEGACY_ADMIN is on in config.php, and ends the moment it is switched off.
    if ($id === 0) return (defined('ALLOW_LEGACY_ADMIN') && ALLOW_LEGACY_ADMIN === true) ? 'ok' : 'gone';
    static $seen = [];
    if (isset($seen[$id])) return $seen[$id];
    try {
        require_once BASEPATH.'/includes/db.php';
        $q = db()->prepare('SELECT * FROM admins WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$id]);
        $row = $q->fetch();
        if (!$row) return $seen[$id] = 'gone';
        // A sign-in is tied to the password it was made with: a new or reset password ends every other one.
        $mark = fs_admin_password_mark((string)$row['password_hash']);
        if (isset($_SESSION['admin_pwmark']) && !hash_equals((string)$_SESSION['admin_pwmark'], $mark)) return $seen[$id] = 'gone';
        $_SESSION['admin_pwmark'] = $mark;
        $_SESSION['admin_must_change'] = !empty($row['must_change']);   // still on the password an admin gave them
        $_SESSION['admin_username'] = $row['username'];
        $_SESSION['admin_role']     = $row['role'];
        $_SESSION['admin_access']   = $row['access'] ?? null;
        return $seen[$id] = 'ok';
    } catch (Throwable $e) {
        error_log('[FreshSupply] admin account check failed: ' . $e->getMessage());
        return 'error';
    }
}

/** A short mark of a stored password, kept in the session to notice when the password changes. */
function fs_admin_password_mark(string $passwordHash): string {
    return substr(hash_hmac('sha256', $passwordHash, 'fs-admin-session'), 0, 24);
}

/** True while this person still has to replace the password an admin gave them. */
function fs_admin_must_change(): bool { return !empty($_SESSION['admin_must_change']); }

/** Get current admin user data, or null if not logged in. */
function currentAdmin(): ?array {
    if (!isAdminLoggedIn()) return null;
    return [
        'id'       => $_SESSION['admin_id'],
        'username' => $_SESSION['admin_username'] ?? '',
        'role'     => $_SESSION['admin_role'],
    ];
}

/** Get the current admin's role string. */
function adminRole(): string {
    return $_SESSION['admin_role'] ?? '';
}

/** Check if the current admin has full_admin role (and has set their own password). */
function isFullAdmin(): bool {
    return adminRole() === 'full_admin' && !fs_admin_must_change();
}

/**
 * What a person can be allowed to do in the admin: label and what it means.
 * An Admin (full_admin) can do everything; only an Admin manages the team and reads the activity log.
 * The Team page shows 'stock' and 'prices' as one tick, "Vegetables", since they are one screen.
 */
const FS_ACCESS = [
    'orders'    => ['Orders', 'See orders, move them along, change them, WhatsApp and invoices'],
    'delivery'  => ['Deliveries', 'Route list: call, map, start and confirm deliveries'],
    'refunds'   => ['Refunds', 'Give money back on a delivered order'],
    'stock'     => ['Stock', 'Switch vegetables on or off and limit quantities'],
    'prices'    => ['Vegetables and prices', 'Change prices, add, hide or remove vegetables'],
    'customers' => ['Customers', 'See customer details and switch accounts off'],
    'offers'    => ['Offers and messages', 'Banners and messages to customers'],
    'reports'   => ['Sales and money', 'Reports, revenue and totals'],
    'settings'  => ['Shop settings', 'Fees, delivery times, areas, UPI, open or closed'],
];
/** The three roles: name, one line about it, and what it may do unless ticked otherwise. */
const FS_ROLES = [
    'full_admin'    => ['Admin', 'Everything, including the team', []],
    'order_manager' => ['Order manager', 'Orders, phone orders and deliveries', ['orders', 'delivery']],
    'delivery'      => ['Delivery person', 'Only their route list', ['delivery']],
];

/** What an account may do, read from its row in the admins table. */
function fs_admin_row_access(array $row): array {
    if (!empty($row['must_change'])) return [];   // nothing until they set their own password
    if (($row['role'] ?? '') === 'full_admin') return array_keys(FS_ACCESS);
    if (($row['access'] ?? null) === null) return FS_ROLES[$row['role'] ?? ''][2] ?? [];
    return array_values(array_intersect(array_keys(FS_ACCESS), explode(',', (string)$row['access'])));
}

/** The areas the signed-in person may use. Nothing ticked by hand means the usual set for their role. */
function adminAccess(): array {
    if (empty($_SESSION['admin_auth'])) return [];
    _adminAccountState((int)($_SESSION['admin_id'] ?? 0));   // picks up a change made since the last page
    return fs_admin_row_access(['role' => adminRole(), 'access' => $_SESSION['admin_access'] ?? null, 'must_change' => fs_admin_must_change()]);
}

/** May the signed-in person use this area? */
function adminCan(string $area): bool {
    return in_array($area, adminAccess(), true);
}

/** What to call someone's job: their role, while they can still do the main part of it. */
function fs_access_name(array $access, string $role): string {
    if ($role === 'full_admin') return FS_ROLES['full_admin'][0];
    $core = ['order_manager' => 'orders', 'delivery' => 'delivery'][$role] ?? '';
    return $core !== '' && in_array($core, $access, true) ? FS_ROLES[$role][0] : 'Custom access';
}

/** Whether the signed-in person passes a page's need: '', 'owner', 'vegetables' (prices or stock) or a key of FS_ACCESS. */
function fs_admin_allowed(string $need): bool {
    if ($need === '') return true;
    if ($need === 'owner') return isFullAdmin();
    if ($need === 'vegetables') return adminCan('prices') || adminCan('stock');
    return adminCan($need);
}

/** A friendly "not yours" page, so nobody is left looking at a blank error. */
function fs_admin_no_access(): void {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    exit('<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>No access</title>'
        . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;padding:20px;font:16px/1.5 system-ui,sans-serif;background:#F5F2EA;color:#1F3A2A;text-align:center}'
        . 'a{display:inline-block;margin:6px;padding:12px 20px;border-radius:999px;background:#3E6B4B;color:#fff;text-decoration:none;font-weight:700}</style></head>'
        . '<body><main><h1>Not available to you</h1><p>Your sign-in does not include this page.<br>Ask the shop owner to add it.</p>'
        . '<a href="index.php">Go to my home page</a><a href="index.php?logout=1">Sign out</a></main></body></html>');
}

/** Make sure the admins table knows the 'delivery' role and per-person access (older databases have neither). */
function fs_ensure_admin_roles(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        require_once BASEPATH . '/includes/db.php';
        $c = db()->query("SHOW COLUMNS FROM admins LIKE 'role'")->fetch();
        if ($c && strpos((string)$c['Type'], "'delivery'") === false) {
            db()->exec("ALTER TABLE admins MODIFY role ENUM('order_manager','full_admin','delivery') NOT NULL DEFAULT 'order_manager'");
        }
        if (!db()->query("SHOW COLUMNS FROM admins LIKE 'access'")->fetch()) db()->exec('ALTER TABLE admins ADD COLUMN access VARCHAR(255) NULL');
        if (!db()->query("SHOW COLUMNS FROM admins LIKE 'must_change'")->fetch()) db()->exec('ALTER TABLE admins ADD COLUMN must_change TINYINT(1) NOT NULL DEFAULT 0');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('[FreshSupply] admin roles update failed: ' . $e->getMessage());
        return $ok = false;
    }
}

/**
 * Authenticate admin by username and password against the `admins` table.
 * Returns true on success, false on failure. Sets session on success.
 */
function loginAdmin(string $username, string $password): bool {
    try {
        require_once BASEPATH . '/includes/db.php';
        $stmt = db()->prepare('SELECT * FROM admins WHERE username = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();
        if (!$admin || !password_verify($password, $admin['password_hash'])) {
            return false;
        }
        session_regenerate_id(true);
        if (!empty($admin['totp_secret'])) {
            // Password is right, but this admin has two-factor on: wait for the 6-digit code.
            $_SESSION['mfa_pending'] = ['id' => (int)$admin['id'], 'username' => $admin['username'], 'role' => $admin['role'], 'exp' => time() + 300];
            return false;
        }
        fs_admin_start_session($admin);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/** Mark the session as a signed-in admin. */
function fs_admin_start_session(array $admin): void {
    unset($_SESSION['mfa_pending']);
    $_SESSION['admin_auth']     = true;
    $_SESSION['admin_id']       = (int)$admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['admin_role']     = $admin['role'];
    unset($_SESSION['admin_access'], $_SESSION['admin_must_change'], $_SESSION['admin_pwmark']);   // read fresh from the account on first use
    if (isset($admin['password_hash'])) $_SESSION['admin_pwmark'] = fs_admin_password_mark((string)$admin['password_hash']);
}

/** True while an admin has passed the password step and still owes a 2FA code. */
function adminMfaPending(): bool {
    return !empty($_SESSION['mfa_pending']) && ($_SESSION['mfa_pending']['exp'] ?? 0) > time();
}

/** Second step of sign-in: check the authenticator code. */
function completeAdminMfa(string $code): bool {
    if (!adminMfaPending()) return false;
    require_once BASEPATH . '/includes/db.php';
    require_once BASEPATH . '/includes/totp.php';
    $p = $_SESSION['mfa_pending'];
    $stmt = db()->prepare('SELECT totp_secret FROM admins WHERE id = ? AND is_active = 1');
    $stmt->execute([$p['id']]);
    $secret = (string)$stmt->fetchColumn();
    if ($secret === '' || !fs_totp_verify($secret, $code)) return false;
    session_regenerate_id(true);
    fs_admin_start_session($p);
    return true;
}

/** Log out the current admin. */
function logoutAdmin(): void {
    fs_admin_forget();
    unset($_SESSION['admin_auth'], $_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_role'], $_SESSION['admin_access'], $_SESSION['admin_must_change'], $_SESSION['admin_pwmark'], $_SESSION['mfa_pending']);
}

/**
 * Require a signed-in admin who may use this page.
 * @param string $need '' (anyone signed in), 'owner', 'vegetables', or a key of FS_ACCESS
 */
function requireAdminLogin(string $need = ''): void {
    if (!isAdminLoggedIn()) {
        header('Location: login.php');
        exit;
    }
    if (fs_admin_must_change()) { header('Location: new-password.php'); exit; }
    if (fs_admin_allowed($need)) return;
    if ($need === 'orders' && adminAccess() === ['delivery']) { header('Location: delivery.php'); exit; }   // delivering is their only job
    fs_admin_no_access();
}

/**
 * Legacy fallback: authenticate against hardcoded ADMIN_PASSWORD.
 * Used only for backward compatibility while migrating to admins table.
 */
function loginAdminLegacy(string $password): bool {
    // Off by default: a password that lives in config.php is a weak spot. To keep it for a
    // while, add define('ALLOW_LEGACY_ADMIN', true); to includes/config.php.
    if (!defined('ALLOW_LEGACY_ADMIN') || ALLOW_LEGACY_ADMIN !== true) {
        return false;
    }
    if (hash_equals((string)ADMIN_PASSWORD, $password)) {
        session_regenerate_id(true);
        $_SESSION['admin_auth']     = true;
        $_SESSION['admin_id']       = 0;
        $_SESSION['admin_username'] = 'admin';
        $_SESSION['admin_role']     = 'full_admin';
        return true;
    }
    return false;
}