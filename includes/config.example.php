<?php
/**
 * FreshSupply — config.php
 */
date_default_timezone_set('Asia/Kolkata');
define('BASEPATH', dirname(__DIR__));

// ── Database (MySQL) ──────────────────────────────────────────
define('DB_HOST', 'localhost');

define('DB_NAME', 'CHANGE_ME');

define('DB_USER', 'CHANGE_ME');
define('DB_PASS', 'CHANGE_ME');

define('DB_CHARSET', 'utf8mb4');

define('ADMIN_PASSWORD', 'CHANGE_ME'); // Legacy fallback — migrate to admins table

// Supplier contact — loaded from admin_settings DB with fallback
define('SUPPLIER_PHONE_DEFAULT', 'CHANGE_ME');
define('SUPPLIER_WHATSAPP_DEFAULT', 'CHANGE_ME');
define('GOOGLE_SCRIPT_URL', 'PASTE_YOUR_APPS_SCRIPT_WEB_APP_URL');
define('APP_NAME',          'FreshSupply');

// ── SMTP / Email (Gmail SMTP) ──────────────────────────────────
// 1. Enable 2-Factor Authentication on your Google Account
// 2. Generate an App Password at: https://myaccount.google.com/apppasswords
// 3. Use your full Gmail address and the 16-char App Password below
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'CHANGE_ME');       // ← YOUR_EMAIL@gmail.com
define('SMTP_PASS', 'CHANGE_ME');       // ← 16-char Gmail App Password
define('SMTP_FROM', 'CHANGE_ME');       // ← Same as SMTP_USER (leave blank to use SMTP_USER)
define('REMEMBER_COOKIE', 'CHANGE_ME');
define('REMEMBER_DAYS',     30);

// Edit cutoff — loaded from admin_settings DB with fallback
define('ORDER_EDIT_CUTOFF_DEFAULT', 'CHANGE_ME');

// ── Default demo accounts (auto-created in DB if missing) ───────
define('DEFAULT_PUBLIC_NAME', 'CHANGE_ME');
define('DEFAULT_PUBLIC_EMAIL', 'CHANGE_ME');
define('DEFAULT_PUBLIC_PHONE', 'CHANGE_ME');
define('DEFAULT_PUBLIC_PASSWORD', 'CHANGE_ME');

/** Load a setting from admin_settings table with a fallback default. */
function loadSetting(string $key, string $default = ''): string {
    static $cache = [];
    if (isset($cache[$key])) return $cache[$key];
    try {
        require_once BASEPATH . '/includes/db.php';
        try {
            $stmt = db()->prepare("SELECT setting_value FROM admin_settings WHERE setting_key=? LIMIT 1");
            $stmt->execute([$key]);
            $row = $stmt->fetch();
            if ($row) { $cache[$key] = (string)$row['setting_value']; return $cache[$key]; }
        } catch (Exception $e) {}
        $stmt = db()->prepare("SELECT value FROM settings WHERE `key`=? LIMIT 1");
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        $cache[$key] = $row ? (string)$row['value'] : $default;
    } catch (Exception $e) { $cache[$key] = $default; }
    return $cache[$key];
}

function getTransportFee(): int {
    $val = loadSetting('delivery_fee', '39');
    return (int)$val;
}
define('TRANSPORT_FEE', getTransportFee());

function getSupplierPhone(): string {
    return loadSetting('supplier_phone', SUPPLIER_PHONE_DEFAULT);
}
define('SUPPLIER_PHONE', getSupplierPhone());

function getSupplierWhatsapp(): string {
    return loadSetting('supplier_whatsapp', SUPPLIER_WHATSAPP_DEFAULT);
}
define('SUPPLIER_WHATSAPP', getSupplierWhatsapp());

function getOrderEditCutoff(): string {
    return loadSetting('order_edit_cutoff', ORDER_EDIT_CUTOFF_DEFAULT);
}
define('ORDER_EDIT_CUTOFF', getOrderEditCutoff());

/**
 * Web path to app root (e.g. '' or '/freshsupply') — works on Hostinger subfolders.
 */
function appBaseUrl(): string {
    static $base = null;
    if ($base !== null) return $base;

    $docRoot = @realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $appRoot = @realpath(BASEPATH);
    if ($docRoot && $appRoot) {
        $docRoot = str_replace('\\', '/', $docRoot);
        $appRoot = str_replace('\\', '/', $appRoot);
        if (strncmp($appRoot, $docRoot, strlen($docRoot)) === 0) {
            $base = rtrim(substr($appRoot, strlen($docRoot)), '/');
            return $base;
        }
    }

    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $base = ($dir === '/' || $dir === '.') ? '' : rtrim($dir, '/');
    return $base;
}

/** Root-relative URL for static assets (CSS, JS, images). */
function assetUrl(string $path, bool $versioned = false): string {
    $path = ltrim(str_replace('\\', '/', $path), '/');
    $url  = appBaseUrl() . '/' . $path;
    $url  = preg_replace('#/+#', '/', $url);
    if ($url[0] !== '/') {
        $url = '/' . $url;
    }
    if ($versioned) {
        $file = BASEPATH . '/' . $path;
        if (is_file($file)) {
            $url .= '?v=' . filemtime($file);
        }
    }
    return $url;
}

// ── Production switches ─────────────────────────────────────────
// APP_URL is used for links in emails. Set it to your real address (no trailing slash).
define('APP_URL', 'https://your-domain.example');
// true shows PHP errors on screen. Keep false on the live site.
define('APP_DEBUG', false);
// true writes password-reset / verify links into mail-log.txt. For LOCAL testing only.
define('MAIL_LOG_LINKS', false);
// Old fallback login with ADMIN_PASSWORD is off. Uncomment only if you still need it:
// define('ALLOW_LEGACY_ADMIN', true);

if (session_status() === PHP_SESSION_NONE) session_start();