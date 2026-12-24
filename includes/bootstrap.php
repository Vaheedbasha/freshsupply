<?php
/**
 * FreshSupply - bootstrap.php
 *
 * Loaded by every entry point INSTEAD of config.php (it loads config.php itself).
 * It hardens the request before any page code runs, so these protections do not
 * depend on the server-specific config.php:
 *   - hides PHP errors from visitors (unless APP_DEBUG is true in config.php)
 *   - sends security headers
 *   - sets safe session cookie flags (before config.php starts the session)
 *   - enforces CSRF tokens on every state-changing request
 *   - injects the CSRF token into pages so fetch() and <form> keep working
 *   - provides small helpers (rate limiting, E.164 phone, client IP)
 */
if (defined('FS_BOOTSTRAPPED')) {
    return;
}
define('FS_BOOTSTRAPPED', true);

// ── 1. Errors: log, never display (config.php may switch APP_DEBUG on) ─────
@ini_set('display_errors', '0');
@ini_set('display_startup_errors', '0');
@ini_set('log_errors', '1');
error_reporting(E_ALL);

// ── 2. Security headers ─────────────────────────────────────────────────────
function fs_is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

if (!headers_sent() && PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(self), payment=()');
    // 'unsafe-inline' is still needed for the existing inline scripts/styles; the redesign
    // phase moves them to files so this can be tightened to nonces.
    header("Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; "
        . "font-src 'self' data: https://fonts.gstatic.com https://cdn.jsdelivr.net; "
        . "img-src 'self' data: blob: https:; "
        . "connect-src 'self'; "
        . "frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
    if (fs_is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

// ── 3. Session cookie flags (must run before session_start in config.php) ──
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => fs_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

require_once __DIR__ . '/config.php';

/** Rupees for display, without the symbol: 120 stays "120", 166.5 becomes "166.50". Matches fsMoney() in cart.js. */
function fs_money($n): string {
    $n = round((float)$n, 2);
    return number_format($n, $n == floor($n) ? 0 : 2);
}

if (defined('APP_DEBUG') && APP_DEBUG === true) {
    @ini_set('display_errors', '1');
}

// Make sure the session (and its CSRF token) exists before any output is sent.
if (PHP_SAPI !== 'cli') {
    fs_csrf_token();
}

// ── 4. Site URL used in emailed links (never trust the Host header) ────────
if (!defined('APP_URL')) {
    define('APP_URL', 'https://lavenderblush-barracuda-324357.hostingersite.com');
}
/** Base URL for links we put in emails. Local development may use localhost. */
function fs_site_url(): string {
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $isLocal = (bool)preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host);
    if ($isLocal && PHP_SAPI !== 'cli') {
        return (fs_is_https() ? 'https' : 'http') . '://' . $host;
    }
    return rtrim(APP_URL, '/');
}

// ── 5. Helpers ──────────────────────────────────────────────────────────────
function fs_client_ip(): string {
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/** Phone number for tel:/wa.me links: digits only, with the 91 country code. */
function fs_phone_e164(string $phone): string {
    $d = preg_replace('/\D/', '', $phone);
    if (strlen($d) === 10) return '91' . $d;
    if (strlen($d) === 11 && $d[0] === '0') return '91' . substr($d, 1);
    return $d;
}

function fs_csrf_token(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    if (empty($_SESSION['fs_csrf']) || !is_string($_SESSION['fs_csrf'])) {
        $_SESSION['fs_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['fs_csrf'];
}

/**
 * Rate limit by bucket + key. Returns true if the request is allowed.
 * Stored in a small table created on first use, so no manual migration is needed.
 */
function fs_rate_limit(string $bucket, string $key, int $max, int $windowSeconds): bool {
    try {
        require_once __DIR__ . '/db.php';
        $pdo = db();
        static $ready = false;
        if (!$ready) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS rate_limits (
                id CHAR(64) NOT NULL PRIMARY KEY,
                hits INT UNSIGNED NOT NULL DEFAULT 0,
                window_start INT UNSIGNED NOT NULL,
                INDEX idx_window (window_start)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $ready = true;
        }
        $id  = hash('sha256', $bucket . '|' . $key);
        $now = time();
        $pdo->prepare('DELETE FROM rate_limits WHERE window_start < ?')->execute([$now - 86400]);
        $sel = $pdo->prepare('SELECT hits, window_start FROM rate_limits WHERE id = ?');
        $sel->execute([$id]);
        $row = $sel->fetch();
        if (!$row || ($now - (int)$row['window_start']) >= $windowSeconds) {
            $pdo->prepare('REPLACE INTO rate_limits (id, hits, window_start) VALUES (?, 1, ?)')->execute([$id, $now]);
            return true;
        }
        if ((int)$row['hits'] >= $max) {
            return false;
        }
        $pdo->prepare('UPDATE rate_limits SET hits = hits + 1 WHERE id = ?')->execute([$id]);
        return true;
    } catch (Throwable $e) {
        // If the limiter itself fails, do not take the site down.
        error_log('[FreshSupply] rate limiter error: ' . $e->getMessage());
        return true;
    }
}

/** Stop with HTTP 429. JSON for API/XHR callers, plain text otherwise. */
function fs_too_many(int $retryAfter = 900): void {
    http_response_code(429);
    header('Retry-After: ' . $retryAfter);
    $msg = 'Too many attempts. Please wait a few minutes and try again.';
    if (fs_wants_json()) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $msg]);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $msg;
    }
    exit;
}

function fs_wants_json(): bool {
    $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
    return strpos($path, '/api/') !== false
        || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
        || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
}

/**
 * The favicon and home-screen icons, for the <head> of every page (customer and admin).
 * Admin pages also get what makes them installable as a second app, with its own name and icon.
 */
function fs_brand_icons(bool $admin = false): string {
    $u = fn(string $p) => htmlspecialchars(assetUrl($p, true), ENT_QUOTES);
    $html = '<link rel="icon" href="' . $u('favicon.ico') . '" sizes="48x48">' . "\n"
          . '  <link rel="icon" href="' . $u('favicon.svg') . '" type="image/svg+xml">' . "\n"
          . '  <link rel="apple-touch-icon" href="' . $u('assets/images/icons/' . ($admin ? 'admin-' : '') . 'apple-touch-icon.png') . '">' . "\n";
    if ($admin) {
        $html .= '  <link rel="manifest" href="' . $u('admin/manifest.json') . '">' . "\n"
               . '  <meta name="apple-mobile-web-app-capable" content="yes">' . "\n"
               . '  <meta name="apple-mobile-web-app-title" content="FS Admin">' . "\n"
               . '  <script src="' . $u('assets/js/admin-install.js') . '" defer></script>' . "\n";
    }
    return $html;
}

// ── 6. CSRF enforcement for every state-changing request ───────────────────
if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true)) {
    $sent = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? ''));
    $good = fs_csrf_token();
    if ($sent === '' || !hash_equals($good, $sent)) {
        http_response_code(403);
        $msg = 'Security check failed. Please refresh the page and try again.';
        if (fs_wants_json()) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $msg]);
        } else {
            header('Content-Type: text/plain; charset=utf-8');
            echo $msg;
        }
        exit;
    }
}

// ── 7. Put the token into every HTML page (meta tag + fetch/form helper) ───
if (PHP_SAPI !== 'cli') {
    ob_start(function (string $html): string {
        $ct = '';
        foreach (headers_list() as $h) {
            if (stripos($h, 'Content-Type:') === 0) { $ct = strtolower($h); }
        }
        if (($ct !== '' && strpos($ct, 'text/html') === false) || stripos($html, '</head>') === false) {
            return $html;
        }
        $t = htmlspecialchars(fs_csrf_token(), ENT_QUOTES);
        // The page keeps its token in `t`. A phone can leave the app open for hours; if the session has expired in the
        // meantime the server refuses the POST ("Security check failed") before doing anything, so the page asks for a
        // fresh token once and sends the same request again, instead of making the customer reload.
        $inject = '<meta name="csrf-token" content="' . $t . '">'
            . '<script>(function(){var m=document.querySelector(\'meta[name="csrf-token"]\'),t=m.content,f=window.fetch;'
            . 'window.fetch=function(u,o){o=o||{};var mt=String(o.method||(u&&u.method)||"GET").toUpperCase();'
            . 'var s=typeof u==="string"?(u.indexOf("http")!==0||u.indexOf(location.origin)===0):true;var self=this;'
            . 'var go=function(){var h=new Headers(o.headers||(u&&u.headers)||{});h.set("X-CSRF-Token",t);var o2=Object.assign({},o,{headers:h});return f.call(self,u,o2)};'
            . 'if(mt==="GET"||mt==="HEAD"||!s)return f.call(this,u,o);'
            . 'return go().then(function(r){if(r.status!==403||typeof u!=="string"||(window.ReadableStream&&o.body instanceof ReadableStream))return r;'
            . 'return r.clone().text().then(function(x){if(x.indexOf("Security check failed")<0)return r;'
            . 'var cu=(window.fsUrl?window.fsUrl("api/csrf.php"):"/api/csrf.php");'
            . 'return f.call(self,cu,{cache:"no-store",credentials:"same-origin"}).then(function(c){return c.json()}).then(function(j){'
            . 'if(!j||!j.token)return r;t=j.token;m.setAttribute("content",t);return go()}).catch(function(){return r})})})};'
            . 'document.addEventListener("submit",function(e){var fm=e.target;'
            . 'if(fm&&fm.method&&fm.method.toLowerCase()==="post"&&!fm.querySelector(\'input[name="_csrf"]\')){'
            . 'var i=document.createElement("input");i.type="hidden";i.name="_csrf";i.value=t;fm.appendChild(i);}},true);})();</script>';
        return preg_replace('~</head>~i', $inject . '</head>', $html, 1);
    });
}
