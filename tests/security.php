<?php
/**
 * FreshSupply security tests (HTTP level).
 *
 * Run against a LOCAL test copy only (never the live site):
 *   php -S localhost:8090 -t .          (in one terminal)
 *   php tests/security.php               (in another)
 *
 * Uses the local test database from includes/config.php for fixtures.
 * Exit code is the number of failed tests.
 */
declare(strict_types=1);

$BASE = rtrim(getenv('FS_BASE') ?: 'http://localhost:8090', '/');
if (!preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#', $BASE)) {
    fwrite(STDERR, "Refusing to run: FS_BASE must be localhost.\n");
    exit(2);
}
define('BASEPATH_T', dirname(__DIR__));
require BASEPATH_T . '/includes/bootstrap.php';
require_once BASEPATH_T . '/includes/veg_limits.php';
require_once BASEPATH_T . '/includes/geo.php';
require_once BASEPATH_T . '/includes/areas.php';
if (DB_HOST !== 'localhost' && DB_HOST !== '127.0.0.1') {
    fwrite(STDERR, "Refusing to run: config.php does not point at a local database.\n");
    exit(2);
}
$pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

final class Client {
    public string $jar;
    public ?string $csrf = null;
    public function __construct(private string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'fsjar'); }
    /** @return array{0:int,1:string,2:mixed} status, raw headers, decoded json|null */
    public function req(string $method, string $path, $body = null, array $headers = [], bool $json = true): array {
        $ch = curl_init($this->base . $path);
        $h = $headers;
        if ($this->csrf && $method !== 'GET') $h[] = 'X-CSRF-Token: ' . $this->csrf;
        if ($body !== null && $json) { $h[] = 'Content-Type: application/json'; $body = json_encode($body); }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_HTTPHEADER => $h,
            CURLOPT_TIMEOUT => 20,
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $hdr = substr((string)$raw, 0, $hs);
        $txt = substr((string)$raw, $hs);
        return [$status, $hdr, json_decode($txt, true), $txt];
    }
    public function withCsrf(): self {
        [, , $j] = $this->req('GET', '/api/csrf.php');
        $this->csrf = is_array($j) ? ($j['token'] ?? null) : null;
        return $this;
    }
}

$passed = 0; $failed = 0; $failures = [];
function t(string $name, callable $fn): void {
    global $passed, $failed, $failures, $pdo;
    try { $pdo->exec('DELETE FROM rate_limits'); } catch (Throwable $e) { /* table is created on first use */ }
    try { $fn(); $passed++; echo "  ok    $name\n"; }
    catch (Throwable $e) { $failed++; $failures[] = $name; echo "  FAIL  $name\n        " . $e->getMessage() . "\n"; }
}
function ok($cond, string $msg): void { if (!$cond) throw new RuntimeException($msg); }
function near(float $a, float $b): bool { return abs($a - $b) < 0.005; }

$tomato = $pdo->query("SELECT * FROM vegetables WHERE name='Tomato' LIMIT 1")->fetch();
$price = (float)$tomato['price'];
$fee   = (float)($pdo->query("SELECT setting_value FROM admin_settings WHERE setting_key='delivery_fee'")->fetchColumn() ?: 39);
$freeMin = (float)($pdo->query("SELECT setting_value FROM admin_settings WHERE setting_key='free_delivery_threshold'")->fetchColumn() ?: 500);
$date = (new DateTime('+2 day'))->format('Y-m-d');

function order(array $over = []): array {
    global $tomato, $date;
    return array_replace([
        'items' => [['id' => $tomato['id'], 'name' => 'Tomato', 'qty' => 3, 'unit' => 'Kg', 'price' => 40]],
        'customer_name' => 'Sec Test', 'customer_phone' => '9000000099', 'delivery_address' => 'Test Street 1', 'delivery_area' => 'Tilak Nagar',
        'delivery_date' => $date, 'payment_method' => 'cod', 'delivery_type' => 'next_day',
        // What the old browser code sent; the server must not rely on these.
        'subtotal' => 300, 'delivery_fee' => 39, 'total' => 339,
    ], $over);
}

echo "\nPricing (C1)\n";
t('client price/subtotal/fee are ignored; server recomputes from DB', function () use ($BASE, $price, $fee, $freeMin, $pdo) {
    $c = (new Client($BASE))->withCsrf();
    $o = order(['items' => [['id' => $GLOBALS['tomato']['id'], 'name' => 'Tomato', 'qty' => 3, 'unit' => 'Kg', 'price' => 0.01]],
                'subtotal' => 1, 'delivery_fee' => -50, 'total' => 1]);
    [$s, , $j] = $c->req('POST', '/api/place-order.php', $o);
    ok(is_array($j) && !empty($j['success']), "order should succeed with recomputed prices, got HTTP $s " . json_encode($j));
    $expSub = round($price * 3, 2);
    $expFee = $expSub >= $freeMin ? 0 : $fee;
    ok(near((float)$j['subtotal'], $expSub), "subtotal {$j['subtotal']} != $expSub");
    ok(near((float)$j['delivery_fee'], $expFee), "fee {$j['delivery_fee']} != $expFee");
    $row = $pdo->prepare('SELECT subtotal,transport,total FROM orders WHERE order_id=?'); $row->execute([$j['order_id']]); $r = $row->fetch();
    ok(near((float)$r['total'], $expSub + $expFee), "stored total {$r['total']} != " . ($expSub + $expFee));
});
t('bulk order cannot be bought for a tiny client subtotal', function () use ($BASE, $pdo, $price) {
    // The most a Kg vegetable allows (10 kg); the per-vegetable limit has its own test further down.
    fs_ensure_veg_limit_column();
    $tid = (int)$GLOBALS['tomato']['id'];
    $was = (int)$pdo->query("SELECT max_qty FROM vegetables WHERE id=$tid")->fetchColumn();
    $pdo->exec("UPDATE vegetables SET max_qty=10 WHERE id=$tid");
    try {
        $c = (new Client($BASE))->withCsrf();
        [$s, , $j] = $c->req('POST', '/api/place-order.php', order([
            'items' => [['id' => $GLOBALS['tomato']['id'], 'qty' => 10, 'unit' => 'Kg', 'price' => 0.01]], 'subtotal' => 100, 'delivery_fee' => -50]));
        ok(is_array($j) && !empty($j['success']) && (float)$j['total'] >= 10 * $price, 'total must reflect DB price x qty, got ' . json_encode($j));
    } finally {
        $pdo->prepare('UPDATE vegetables SET max_qty=? WHERE id=?')->execute([$was ?: 10, $tid]);
    }
});
t('zero, negative and absurd quantities are rejected', function () use ($BASE) {
    foreach ([0, -5, 100000] as $q) {
        $c = (new Client($BASE))->withCsrf();
        [, , $j] = $c->req('POST', '/api/place-order.php', order(['items' => [['id' => $GLOBALS['tomato']['id'], 'qty' => $q, 'unit' => 'Kg', 'price' => 40]]]));
        ok(is_array($j) && empty($j['success']), "qty $q must be rejected, got " . json_encode($j));
    }
});
t('unknown and unavailable items are rejected', function () use ($BASE, $pdo) {
    $c = (new Client($BASE))->withCsrf();
    [, , $j] = $c->req('POST', '/api/place-order.php', order(['items' => [['id' => 999999, 'qty' => 5, 'unit' => 'Kg', 'price' => 40]]]));
    ok(is_array($j) && empty($j['success']), 'unknown id must be rejected');
    $pdo->exec("UPDATE vegetables SET is_available=0 WHERE name='Tomato'");
    try {
        [, , $j] = $c->req('POST', '/api/place-order.php', order());
        ok(is_array($j) && empty($j['success']), 'unavailable item must be rejected');
    } finally { $pdo->exec("UPDATE vegetables SET is_available=1 WHERE name='Tomato'"); }
});
t('client-supplied hotel_id cannot attach an order to someone else', function () use ($BASE, $pdo) {
    $c = (new Client($BASE))->withCsrf();
    [, , $j] = $c->req('POST', '/api/place-order.php', order(['hotel_id' => 'PUB-1']));
    ok(is_array($j) && !empty($j['success']), 'guest order should work');
    $q = $pdo->prepare('SELECT hotel_id FROM orders WHERE order_id=?'); $q->execute([$j['order_id']]);
    ok($q->fetchColumn() !== 'PUB-1', 'hotel_id from the client was trusted');
});

echo "\nPayments (C2)\n";
t('payment is on delivery only: online-payment fields are ignored and the Razorpay endpoint is gone', function () use ($BASE, $pdo) {
    $c = (new Client($BASE))->withCsrf();
    [, , $j] = $c->req('POST', '/api/place-order.php', order(['payment_method' => 'razorpay', 'payment_id' => 'pay_FAKE123', 'razorpay_order_id' => 'order_FAKE123', 'razorpay_signature' => 'deadbeef']));
    ok(is_array($j) && !empty($j['success']) && ($j['payment_method'] ?? '') === 'cod', 'a client asking for online payment did not get a plain cash/UPI-on-delivery order: ' . json_encode($j));
    $q = $pdo->prepare('SELECT status, instructions FROM orders WHERE order_id=?'); $q->execute([$j['order_id']]);
    $row = $q->fetch();
    ok($row['status'] === 'pending' && strpos((string)$row['instructions'], 'Razorpay') === false, 'the order carries online-payment details or is already confirmed');
    ok(!is_file(BASEPATH_T . '/includes/razorpay_lib.php') && stripos((string)file_get_contents(BASEPATH_T . '/api/razorpay.php'), 'curl') === false, 'the Razorpay code is still in the site');
    foreach (['GET', 'POST'] as $m) {
        [$s, , $rj] = $c->req($m, '/api/razorpay.php?action=create_order', $m === 'POST' ? ['items' => [['id' => 'v01', 'qty' => 5]]] : null);
        ok($s === 410 && is_array($rj) && empty($rj['success']), "the Razorpay endpoint answered $m with HTTP $s");
    }
    [, , , $cart] = (new Client($BASE))->req('GET', '/cart.php');
    ok(stripos($cart, 'razorpay') === false && strpos($cart, 'Cash or UPI on delivery') !== false, 'the cart page still mentions online payment, or lacks the cash/UPI line');
    [, $h] = (new Client($BASE))->req('GET', '/index.php');
    ok(stripos($h, 'razorpay') === false, 'the security headers still allow Razorpay');
});

echo "\nLegacy endpoints\n";
t('api/orders.php save and update are disabled (they trust client prices)', function () use ($BASE) {
    $c = (new Client($BASE))->withCsrf();
    foreach (['save', 'update'] as $a) {
        [$s] = $c->req('POST', "/api/orders.php?action=$a", ['total' => 1, 'items_array' => [['id' => 1]]]);
        ok($s === 410, "$a returned HTTP $s, expected 410");
    }
});

echo "\nCSRF (C3)\n";
t('POST without a CSRF token is refused (403)', function () use ($BASE) {
    $c = new Client($BASE);
    [$s] = $c->req('POST', '/api/place-order.php', order());
    ok($s === 403, "got HTTP $s, expected 403");
});
t('POST with a wrong CSRF token is refused (403)', function () use ($BASE) {
    $c = new Client($BASE); $c->csrf = 'not-the-token';
    [$s] = $c->req('POST', '/api/place-order.php', order());
    ok($s === 403, "got HTTP $s, expected 403");
});
t('GET /api/csrf.php hands out a token', function () use ($BASE) {
    [$s, , $j] = (new Client($BASE))->req('GET', '/api/csrf.php');
    ok($s === 200 && is_array($j) && strlen((string)($j['token'] ?? '')) >= 32, 'no token returned');
});

echo "\nHeaders and cookies (H3)\n";
t('security headers on the home page', function () use ($BASE) {
    [, $h] = (new Client($BASE))->req('GET', '/');
    foreach (['X-Content-Type-Options: nosniff', 'X-Frame-Options', 'Referrer-Policy', 'Content-Security-Policy', 'Permissions-Policy'] as $needle) {
        ok(stripos($h, $needle) !== false, "missing header $needle");
    }
});
t('session cookie is HttpOnly and SameSite', function () use ($BASE) {
    [, $h] = (new Client($BASE))->req('GET', '/');
    ok(preg_match('/Set-Cookie: PHPSESSID=[^\r\n]*HttpOnly/i', $h) === 1, 'PHPSESSID not HttpOnly');
    ok(preg_match('/Set-Cookie: PHPSESSID=[^\r\n]*SameSite=(Lax|Strict)/i', $h) === 1, 'PHPSESSID has no SameSite');
});
t('submit.php no longer allows any origin', function () use ($BASE) {
    [, $h] = (new Client($BASE))->req('OPTIONS', '/api/submit.php');
    ok(stripos($h, 'Access-Control-Allow-Origin: *') === false, 'wildcard CORS still present');
});
t('PHP errors are hidden unless APP_DEBUG is on', function () {
    ok(defined('APP_DEBUG') ? APP_DEBUG === false : true, 'APP_DEBUG must be false for this test');
    $tmp = tempnam(sys_get_temp_dir(), 'fsb') . '.php';
    file_put_contents($tmp, '<?php require "' . str_replace(chr(92), '/', BASEPATH_T) . '/includes/bootstrap.php"; echo ini_get("display_errors");');
    $out = shell_exec('"' . PHP_BINARY . '" ' . escapeshellarg($tmp) . ' 2>&1'); @unlink($tmp);
    ok(is_string($out) && in_array(trim($out), ['0', '', 'Off', 'off'], true), "display_errors is '" . trim((string)$out) . "'");
});

echo "\nAuth hardening (H1, H2, M1)\n";
t('repeated bad logins are rate limited (429)', function () use ($BASE) {
    $c = (new Client($BASE))->withCsrf();
    $last = 0;
    for ($i = 0; $i < 12; $i++) {
        [$last] = $c->req('POST', '/api/public-auth.php', 'action=public_login&email=nobody%40example.test&password=wrong', ['Content-Type: application/x-www-form-urlencoded'], false);
        if ($last === 429) break;
    }
    ok($last === 429, "no 429 after 12 bad logins (last HTTP $last)");
});
t('loading login.php does not re-create the default demo user', function () use ($BASE, $pdo) {
    $pdo->exec("DELETE FROM public_users WHERE email='demo@example.test'");
    (new Client($BASE))->req('GET', '/login.php');
    $n = (int)$pdo->query("SELECT COUNT(*) FROM public_users WHERE email='demo@example.test'")->fetchColumn();
    ok($n === 0, 'default user was recreated');
});
t('password reset token is stored hashed, not in plain text', function () use ($BASE, $pdo) {
    $pdo->exec("UPDATE public_users SET reset_token=NULL");
    $email = $pdo->query("SELECT email FROM public_users WHERE is_active=1 AND email_verified=1 LIMIT 1")->fetchColumn();
    ok($email, 'no active test user');
    $log = BASEPATH_T . '/mail-log.txt'; @unlink($log);
    $c = (new Client($BASE))->withCsrf();
    $c->req('POST', '/api/public-auth.php', 'action=forgot_password&email=' . urlencode((string)$email), ['Content-Type: application/x-www-form-urlencoded'], false);
    $txt = (string)@file_get_contents($log);
    ok(preg_match('/token=([a-f0-9]{64})/', $txt, $m) === 1, 'could not find reset link in mail-log.txt');
    $stored = $pdo->prepare('SELECT reset_token FROM public_users WHERE email=?'); $stored->execute([$email]);
    $stored = (string)$stored->fetchColumn();
    ok($stored !== '' && $stored !== $m[1], 'reset token stored in plain text');
});
t('reset link uses the configured site URL, not the Host header', function () use ($BASE, $pdo) {
    $email = $pdo->query("SELECT email FROM public_users WHERE is_active=1 AND email_verified=1 LIMIT 1")->fetchColumn();
    $log = BASEPATH_T . '/mail-log.txt'; @unlink($log);
    $c = (new Client($BASE))->withCsrf();
    $c->req('POST', '/api/public-auth.php', 'action=forgot_password&email=' . urlencode((string)$email), ['Content-Type: application/x-www-form-urlencoded', 'Host: evil.example'], false);
    ok(stripos((string)@file_get_contents($log), 'evil.example') === false, 'Host header leaked into the reset link');
});

echo "\nRegression: normal flows still work\n";
t('guest can place a normal cash-on-delivery order', function () use ($BASE) {
    $c = (new Client($BASE))->withCsrf();
    [, , $j] = $c->req('POST', '/api/place-order.php', order(['items' => [['id' => $GLOBALS['tomato']['id'], 'qty' => 5, 'unit' => 'Kg', 'price' => 40]]]));
    ok(is_array($j) && !empty($j['success']) && !empty($j['order_id']), 'order failed: ' . json_encode($j));
});
t('vegetable list still loads for visitors', function () use ($BASE) {
    [$s, , $j] = (new Client($BASE))->req('GET', '/api/vegetables.php?action=list');
    ok($s === 200 && !empty($j['success']) && count($j['vegetables']) >= 10, 'vegetable list broken');
});
t('admin API still refuses anonymous callers', function () use ($BASE) {
    [$s] = (new Client($BASE))->withCsrf()->req('GET', '/api/admin-orders.php');
    ok($s === 403 || $s === 401, "got HTTP $s");
});

// ───────────────────────── Phase 2 hardening tests ─────────────────────────
function ensureAdmin(PDO $pdo, string $user, string $pass, ?string $totp = null): void {
    try { $pdo->exec('ALTER TABLE admins ADD COLUMN totp_secret VARCHAR(64) NULL'); } catch (Throwable $e) { /* exists */ }
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute([$user]);
    $pdo->prepare("INSERT INTO admins (username,password_hash,role,is_active,totp_secret) VALUES (?,?,'full_admin',1,?)")
        ->execute([$user, password_hash($pass, PASSWORD_BCRYPT), $totp]);
}
/** As if these people had already replaced the password an admin gave them. */
function ownPasswordSet(PDO $pdo, string ...$users): void {
    foreach ($users as $u) $pdo->prepare('UPDATE admins SET must_change = 0 WHERE username = ?')->execute([$u]);
}
function adminLogin(string $BASE, string $user, string $pass): Client {
    $c = (new Client($BASE))->withCsrf();
    $c->req('POST', '/admin/login.php', http_build_query(['username' => $user, 'password' => $pass]), ['Content-Type: application/x-www-form-urlencoded'], false);
    return $c;
}
function publicUser(PDO $pdo, string $email, string $pass): int {
    $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute([$email]);
    $pdo->prepare("INSERT INTO public_users (name,email,phone,password,email_verified,is_active) VALUES ('Sec User',?, '9000000" . random_int(100, 999) . "',?,1,1)")
        ->execute([$email, password_hash($pass, PASSWORD_BCRYPT)]);
    return (int)$pdo->lastInsertId();
}
$PNG = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

echo "\nInjection, uploads and object access (Phase 2)\n";
t('stored XSS: hostile order fields are escaped in the admin orders page', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $payload = '<img src=x onerror=alert(1)>';
    $c = (new Client($BASE))->withCsrf();
    [, , $j] = $c->req('POST', '/api/place-order.php', order(['customer_name' => $payload, 'delivery_address' => $payload, 'instructions' => $payload]));
    ok(!empty($j['success']), 'setup order failed: ' . json_encode($j));
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    [$s, , , $html] = $a->req('GET', '/admin/orders.php');
    ok($s === 200, "admin orders page HTTP $s (admin login failed?)");
    ok(strpos($html, $payload) === false, 'raw <img onerror> payload reached the admin page unescaped');
});
t('upload: a PHP file disguised as an image is refused', function () use ($BASE, $pdo) {
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    $tmp = tempnam(sys_get_temp_dir(), 'up'); file_put_contents($tmp, '<?php echo "pwned"; ?>');
    [$s, , $j] = $a->req('POST', '/api/vegetables.php?action=upload_image', ['image' => new CURLFile($tmp, 'image/png', 'evil.php')], [], false);
    @unlink($tmp);
    ok(is_array($j) && empty($j['success']), 'fake image was accepted: ' . json_encode($j));
});
t('upload: a real image is stored under a random safe name', function () use ($BASE, $pdo, $PNG) {
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    $tmp = tempnam(sys_get_temp_dir(), 'up'); file_put_contents($tmp, $PNG);
    [$s, , $j] = $a->req('POST', '/api/vegetables.php?action=upload_image', ['image' => new CURLFile($tmp, 'image/png', 'x.php.png')], [], false);
    @unlink($tmp);
    ok(is_array($j) && !empty($j['success']), 'valid image refused: ' . json_encode($j));
    ok(preg_match('#^photo\.php\?f=[a-f0-9]{16}\.png$#', $j['image_url']) === 1, 'unsafe stored name: ' . $j['image_url']);
    try {
        [$s, $hdr, , $bytes] = (new Client($BASE))->req('GET', '/' . $j['image_url']);
        ok($s === 200 && $bytes === $PNG, "uploaded photo did not come back unchanged (HTTP $s)");
        ok(stripos($hdr, 'Content-Type: image/png') !== false, 'photo has the wrong content type');
        ok(stripos($hdr, 'Set-Cookie') === false, 'a cacheable photo set a cookie');
    } finally {
        $pdo->prepare('DELETE FROM veg_photos WHERE name=?')->execute([substr($j['image_url'], strlen('photo.php?f='))]);
    }
});
t('photo.php serves only stored photo names', function () use ($BASE) {
    foreach (['', '../includes/config.php', 'aaaaaaaaaaaaaaaa.php', 'aaaaaaaaaaaaaaaa.jpg', "aaaaaaaaaaaaaaaa.jpg' OR 1=1"] as $f) {
        [$s] = (new Client($BASE))->req('GET', '/photo.php?f=' . rawurlencode($f));
        ok($s === 404, "photo.php?f=$f returned HTTP $s");
    }
});
t('upload folder refuses to run scripts', function () {
    $f = BASEPATH_T . '/assets/images/vegetables/.htaccess';
    ok(is_file($f) && stripos(file_get_contents($f), 'php') !== false, 'assets/images/vegetables/.htaccess missing');
});
t('the includes folder (settings, secrets, libraries) cannot be opened from a browser', function () {
    $f = BASEPATH_T . '/includes/.htaccess';
    $h = is_file($f) ? file_get_contents($f) : '';
    ok(stripos($h, 'Require all denied') !== false && stripos($h, 'Deny from all') !== false, 'includes/.htaccess is missing or does not deny direct requests');
});
t('reviews: you cannot review through someone else\'s order', function () use ($BASE, $pdo, $tomato) {
    $pa = publicUser($pdo, 'rev_a@example.test', 'Review#Pass1'); $pb = publicUser($pdo, 'rev_b@example.test', 'Review#Pass1');
    $b = (new Client($BASE))->withCsrf();
    $b->req('POST', '/api/public-auth.php', http_build_query(['action' => 'public_login', 'email' => 'rev_b@example.test', 'password' => 'Review#Pass1']), ['Content-Type: application/x-www-form-urlencoded'], false);
    [, , $j] = $b->req('POST', '/api/place-order.php', order());
    ok(!empty($j['success']), 'setup order failed: ' . json_encode($j));
    $pdo->prepare("UPDATE orders SET status='delivered' WHERE order_id=?")->execute([$j['order_id']]);
    $rev = ['veg_id' => $tomato['veg_id'], 'order_id' => $j['order_id'], 'rating' => 5, 'review' => 'good'];
    [, , $own] = $b->req('POST', '/api/user-features.php?action=submit_review', $rev);
    ok(!empty($own['success']), 'owner could not review own order: ' . json_encode($own));
    $a = (new Client($BASE))->withCsrf();
    $a->req('POST', '/api/public-auth.php', http_build_query(['action' => 'public_login', 'email' => 'rev_a@example.test', 'password' => 'Review#Pass1']), ['Content-Type: application/x-www-form-urlencoded'], false);
    [, , $x] = $a->req('POST', '/api/user-features.php?action=submit_review', $rev);
    ok(is_array($x) && empty($x['success']), 'user A reviewed through user B\'s order: ' . json_encode($x));
    [, , $y] = $a->req('POST', '/api/user-features.php?action=submit_review', ['veg_id' => $tomato['veg_id'], 'order_id' => 'ORD-DOESNOTEXIST', 'rating' => 1, 'review' => 'x']);
    ok(is_array($y) && empty($y['success']), 'review accepted for a non-existent order');
});
t('track-order lookups are rate limited', function () use ($BASE) {
    $c = new Client($BASE); $last = 0;
    for ($i = 0; $i < 16; $i++) { [$last] = $c->req('GET', '/track-order.php?order_id=ORD-' . str_pad((string)$i, 8, '0') . '&phone=9000000000'); }
    ok($last === 429, "expected 429 after repeated guesses, got $last");
});

echo "\nMulti-factor sign-in for admins\n";
t('admin with 2FA is not signed in by password alone', function () use ($BASE, $pdo) {
    require_once BASEPATH_T . '/includes/totp.php';
    ensureAdmin($pdo, 'sectest_mfa', 'Sec#Test-12345', fs_totp_new_secret());
    $c = adminLogin($BASE, 'sectest_mfa', 'Sec#Test-12345');
    [$s] = $c->req('GET', '/admin/index.php'); ok($s === 302, "dashboard reachable after password only (HTTP $s)");
    [$s] = $c->req('GET', '/api/admin-orders.php'); ok($s === 403, "admin API reachable after password only (HTTP $s)");
});
t('admin 2FA: wrong code refused, right code accepted', function () use ($BASE, $pdo) {
    require_once BASEPATH_T . '/includes/totp.php';
    $secret = fs_totp_new_secret(); ensureAdmin($pdo, 'sectest_mfa', 'Sec#Test-12345', $secret);
    $c = adminLogin($BASE, 'sectest_mfa', 'Sec#Test-12345');
    $post = fn($code) => $c->req('POST', '/admin/login.php', http_build_query(['totp_code' => $code]), ['Content-Type: application/x-www-form-urlencoded'], false);
    $post('000000'); [$s] = $c->req('GET', '/admin/index.php'); ok($s === 302, 'wrong code let the admin in');
    $post(fs_totp_code($secret)); [$s] = $c->req('GET', '/admin/index.php'); ok($s === 200, "right code did not sign in (HTTP $s)");
});
t('TOTP matches the RFC 6238 test vector', function () {
    require_once BASEPATH_T . '/includes/totp.php';
    ok(fs_totp_code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 59) === '287082', 'wrong code for RFC vector: ' . fs_totp_code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 59));
});
t('admin 2FA codes are rate limited', function () use ($BASE, $pdo) {
    require_once BASEPATH_T . '/includes/totp.php';
    ensureAdmin($pdo, 'sectest_mfa', 'Sec#Test-12345', fs_totp_new_secret());
    $c = adminLogin($BASE, 'sectest_mfa', 'Sec#Test-12345'); $s = 0;
    for ($i = 0; $i < 14; $i++) { [$s] = $c->req('POST', '/admin/login.php', http_build_query(['totp_code' => '1234' . str_pad((string)$i, 2, '0', STR_PAD_LEFT)]), ['Content-Type: application/x-www-form-urlencoded'], false); }
    ok($s === 429, "expected 429, got $s");
});

echo "\nAdmin keep me signed in and forgotten password\n";
require_once BASEPATH_T . '/includes/admin_recovery.php';
$FORM = ['Content-Type: application/x-www-form-urlencoded'];
function adminForm(Client $c, string $path, array $data): array {
    return $c->req('POST', $path, http_build_query($data), ['Content-Type: application/x-www-form-urlencoded'], false);
}
function rememberCookie(string $headers): string {
    return preg_match('/^Set-Cookie:\s*fs_admin_remember=([a-f0-9]{24}%3A[a-f0-9]{64})/mi', $headers, $m) ? $m[1] : '';
}
/** A browser that holds nothing but the remember cookie. */
function dashboardWith(string $BASE, string $cookie): int {
    [$s] = (new Client($BASE))->req('GET', '/admin/index.php', null, ['Cookie: fs_admin_remember=' . $cookie], false);
    return $s;
}
function signInRemembered(string $BASE, string $pass = 'Sec#Test-12345'): array {
    $c = (new Client($BASE))->withCsrf();
    [, $h] = adminForm($c, '/admin/login.php', ['username' => 'sectest_admin', 'password' => $pass, 'remember' => '1']);
    return [$c, rememberCookie($h), $h];
}
t('keep me signed in: only when ticked, HttpOnly, and it signs the device back in', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $c = (new Client($BASE))->withCsrf();
    [, $h] = adminForm($c, '/admin/login.php', ['username' => 'sectest_admin', 'password' => 'Sec#Test-12345']);
    ok(rememberCookie($h) === '', 'a remember cookie was set without ticking the box');
    [, $cookie, $h] = signInRemembered($BASE);
    ok($cookie !== '', 'no remember cookie after ticking the box');
    ok(preg_match('/fs_admin_remember=[^\r\n]*HttpOnly[^\r\n]*SameSite=Lax/i', $h) === 1, 'cookie is missing HttpOnly or SameSite');
    ok(dashboardWith($BASE, $cookie) === 200, 'the cookie alone did not sign the admin in');
    ok(dashboardWith($BASE, substr($cookie, 0, -1) . (substr($cookie, -1) === 'a' ? 'b' : 'a')) === 302, 'a tampered cookie was accepted');
});
t('keep me signed in: logging out or disabling the admin ends it', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    [$c, $cookie] = signInRemembered($BASE);
    $c->req('GET', '/admin/index.php?logout=1');
    ok(dashboardWith($BASE, $cookie) === 302, 'the cookie still works after logging out');
    [, $cookie] = signInRemembered($BASE);
    $pdo->exec("UPDATE admins SET is_active=0 WHERE username='sectest_admin'");
    ok(dashboardWith($BASE, $cookie) === 302, 'a disabled admin was signed back in');
});
t('keep me signed in: with two-factor the device is remembered only after the code', function () use ($BASE, $pdo) {
    require_once BASEPATH_T . '/includes/totp.php';
    $secret = fs_totp_new_secret(); ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345', $secret);
    [$c, $cookie] = signInRemembered($BASE);
    ok($cookie === '', 'remembered before the two-factor code');
    [, $h] = adminForm($c, '/admin/login.php', ['totp_code' => fs_totp_code($secret)]);
    ok(rememberCookie($h) !== '', 'not remembered after the right code');
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
});
t('forgot password gives the same answer for real and unknown usernames', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    // only ask for the real account when no mail can actually be sent
    $names = fs_admin_reset_recipient([]) === '' ? ['nobody_here', 'sectest_admin'] : ['nobody_here', 'nobody_else'];
    $seen = [];
    foreach ($names as $name) {
        [$s, , , $html] = adminForm((new Client($BASE))->withCsrf(), '/admin/forgot.php', ['username' => $name]);
        ok($s === 200, "forgot HTTP $s");
        preg_match('/class="ok-msg"[^>]*>(.*?)<\/div>/s', $html, $m);
        $seen[] = $m[1] ?? '';
    }
    ok($seen[0] !== '' && $seen[0] === $seen[1], 'the answers differ, so usernames can be discovered');
});
t('forgot password is rate limited', function () use ($BASE) {
    $c = (new Client($BASE))->withCsrf(); $s = 0;
    for ($i = 0; $i < 7; $i++) { [$s] = adminForm($c, '/admin/forgot.php', ['username' => 'nobody_' . $i]); }
    ok($s === 429, "expected 429, got $s");
});
t('reset link: works once, ends remembered devices, and expired or wrong links fail', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $id = (int)$pdo->query("SELECT id FROM admins WHERE username='sectest_admin'")->fetchColumn();
    [, $cookie] = signInRemembered($BASE);
    $token = fs_admin_new_reset_token($id);
    $stored = (string)$pdo->query("SELECT reset_hash FROM admins WHERE id=$id")->fetchColumn();
    ok($stored !== $token && $stored === hash('sha256', $token), 'the token must be stored hashed');
    $c = (new Client($BASE))->withCsrf();
    $post = fn(string $tok, string $p, string $q) => adminForm($c, '/admin/reset.php', ['id' => $id, 'token' => $tok, 'password' => $p, 'confirm' => $q]);
    [, , , $html] = $c->req('GET', "/admin/reset.php?id=$id&token=$token");
    ok(strpos($html, 'name="password"') !== false, 'a good link does not show the form');
    [, , , $html] = $c->req('GET', "/admin/reset.php?id=$id&token=" . str_repeat('0', 64));
    ok(strpos($html, 'expired or has already been used') !== false, 'a wrong token was accepted');
    [$s] = $post($token, 'short', 'short');                        ok($s === 200, 'a short password was accepted');
    [$s] = $post($token, 'New#Pass-123456', 'Other#Pass-123456');  ok($s === 200, 'mismatched passwords were accepted');
    [$s, $h] = $post($token, 'New#Pass-123456', 'New#Pass-123456');
    ok($s === 302 && stripos($h, 'login.php?reset=1') !== false, "reset did not finish (HTTP $s)");
    [$s] = $post($token, 'Third#Pass-123456', 'Third#Pass-123456'); ok($s === 200, 'the link worked twice');
    ok(dashboardWith($BASE, $cookie) === 302, 'a remembered device survived the password change');
    ok(adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345')->req('GET', '/admin/index.php')[0] === 302, 'the old password still works');
    ok(adminLogin($BASE, 'sectest_admin', 'New#Pass-123456')->req('GET', '/admin/index.php')[0] === 200, 'the new password does not work');
    $token = fs_admin_new_reset_token($id);
    $pdo->exec("UPDATE admins SET reset_expires=" . (time() - 1) . " WHERE id=$id");
    ok(fs_admin_reset_lookup($id, $token) === null, 'an expired link was accepted');
});
t('changing the recovery email needs the current password', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    $email = fn() => (string)$pdo->query("SELECT email FROM admins WHERE username='sectest_admin'")->fetchColumn();
    $a->req('GET', '/admin/security.php');
    $a->withCsrf();
    adminForm($a, '/admin/security.php', ['act' => 'email', 'email' => 'thief@example.test', 'password' => 'wrong']);
    ok($email() === '', 'the recovery email changed without the password');
    adminForm($a, '/admin/security.php', ['act' => 'email', 'email' => 'owner@example.test', 'password' => 'Sec#Test-12345']);
    ok($email() === 'owner@example.test', 'the recovery email was not saved');
});

echo "\nSource hygiene\n";
t('no request data or passwords written to logs', function () {
    foreach (['api', 'includes', 'admin'] as $d) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASEPATH_T . "/$d")) as $f) {
        if (substr((string)$f, -4) !== '.php') continue;
        $src = file_get_contents((string)$f);
        ok(!preg_match('/error_log\([^;]*\$_(GET|POST|REQUEST)/', $src), "$f logs raw request data");
        ok(!preg_match('/error_log\([^;]*passw/i', $src), "$f logs a password-like value");
    }
});
t('every external script/stylesheet has an integrity hash', function () {
    $bad = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASEPATH_T)) as $f) {
        $p = (string)$f; if (substr($p, -4) !== '.php' || strpos($p, 'vendor') !== false || strpos($p, 'tests') !== false) continue;
        preg_match_all('#<(?:script|link)\b[^>]*(?:src|href)="https://(?:cdn\.jsdelivr\.net)[^>]*>#i', file_get_contents($p), $m);
        foreach ($m[0] as $tag) if (stripos($tag, 'integrity=') === false) $bad[] = basename($p) . ': ' . substr($tag, 0, 70);
    }
    ok(!$bad, 'missing integrity: ' . implode(' | ', array_slice($bad, 0, 3)));
});
t('order lookup pages escape user data before putting it in HTML', function () {
    $src = file_get_contents(BASEPATH_T . '/track-order.php');
    foreach (['o.hotel_name', 'o.contact', 'o.delivery_address'] as $f) ok(!preg_match('/\$\{\s*' . preg_quote($f, '/') . '\b/', $src), "track-order.php prints $f without escaping");
    $app = file_get_contents(BASEPATH_T . '/assets/js/app.js');
    ok(!preg_match('/\$\{\s*veg\.name\s*\}/', $app), 'app.js prints veg.name without escaping');
});

t('admin settings page never prints the Razorpay secret', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $old = $pdo->query("SELECT setting_value FROM admin_settings WHERE setting_key='razorpay_key_secret'")->fetchColumn();
    $pdo->prepare("REPLACE INTO admin_settings (setting_key, setting_value) VALUES ('razorpay_key_secret','TOPSECRET_VALUE_123')")->execute();
    try {
        [, , , $html] = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345')->req('GET', '/admin/settings.php');
        ok(strpos($html, 'TOPSECRET_VALUE_123') === false, 'secret is visible in the settings page HTML');
    } finally {
        if ($old === false) $pdo->exec("DELETE FROM admin_settings WHERE setting_key='razorpay_key_secret'");
        else $pdo->prepare("REPLACE INTO admin_settings (setting_key, setting_value) VALUES ('razorpay_key_secret',?)")->execute([$old]);
    }
});
t('service worker does not cache API answers or non-GET requests', function () {
    $sw = file_get_contents(BASEPATH_T . '/service-worker.js');
    ok(preg_match("#includes\('/api/'\)#", $sw) === 1 && strpos($sw, "return;") !== false, 'no API bypass found');
    ok(!preg_match("#/api/.{0,400}cache\.put#s", $sw), 'service worker still caches /api/ responses');
});

echo "\nDesign and trust pages (Phase 2b)\n";
t('terms, refund and privacy pages exist and every public page links to them', function () use ($BASE) {
    foreach (['/terms.php', '/refund-policy.php', '/privacy-policy.php'] as $p) {
        [$s, , , $html] = (new Client($BASE))->req('GET', $p);
        ok($s === 200 && stripos($html, '<h1') !== false, "$p did not load (HTTP $s)");
    }
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    foreach (['terms.php', 'refund-policy.php', 'privacy-policy.php', 'customer-support.php'] as $l) ok(strpos($home, 'href="' . $l . '"') !== false, "footer is missing a link to $l");
});
t('design system file is loaded and the catalog uses image cards', function () use ($BASE) {
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, 'assets/css/fs-design.css') !== false, 'fs-design.css is not loaded');
    $js = file_get_contents(BASEPATH_T . '/assets/js/app.js');
    ok(substr_count($js, '${photoHtml(veg, unavail)}') === 2, 'mobile and desktop cards must both render the photo block');
    ok(strpos($js, 'function vegPhoto') !== false && strpos($js, 'no-photo') !== false, 'cards need a photo lookup and a letter-tile fallback');
    foreach (['cabbage', 'capsicum', 'carrot', 'cauliflower', 'onion', 'potato', 'spinach', 'tomato'] as $v) {
        ok(is_file(BASEPATH_T . '/assets/images/vegetables/' . $v . '.jpg'), "bundled photo missing: $v.jpg");
    }
    $css = file_get_contents(BASEPATH_T . '/assets/css/fs-design.css');
    ok(strpos($css, '.veg-photo') !== false && strpos($css, 'div#veggieListDesktop') !== false, 'image card CSS (including the desktop grid override) is missing');
});
t('cart rows show a small photo (bundled or letter tile), never a large image', function () {
    $js = file_get_contents(BASEPATH_T . '/assets/js/cart-page.js');
    ok(strpos($js, 'function cartPhotoHtml') !== false && strpos($js, 'cartPhotoHtml(item)') !== false, 'cart rows must render a photo block');
    ok(strpos($js, 'ci-initial') !== false, 'cart rows need the letter-tile fallback');
    $app = file_get_contents(BASEPATH_T . '/assets/js/app.js');
    ok(strpos($app, 'vegPhoto(veg),') !== false, 'adding to the cart must store the bundled photo');
    $css = file_get_contents(BASEPATH_T . '/assets/css/fs-design.css');
    ok(strpos($css, '.ci-img { width: 48px !important; height: 48px') !== false, 'cart thumbnail must stay 48px');
    ok(strpos($css, '@media (max-width: 767px) { .ci-img { width: 44px') !== false, 'phone cart thumbnail must stay 44px');
});
t('admin login uses the design system: no gradient, shadow, Poppins, emoji or old green', function () use ($BASE) {
    [$st, , , $html] = (new Client($BASE))->req('GET', '/admin/login.php');
    ok($st === 200, "admin login HTTP $st");
    foreach (['linear-gradient', 'box-shadow', 'Poppins', '#2E7D32', '#4CAF50', 'shake'] as $bad) {
        ok(stripos($html, $bad) === false, "admin login still contains: $bad");
    }
    ok(!preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{2190}-\x{21FF}]/u', $html), 'admin login still contains an emoji or arrow glyph');
    ok(strpos($html, 'fs-admin.css') !== false && strpos($html, 'fs_dark_mode') !== false, 'admin login must load the tokens and follow the saved theme');
    ok(stripos($html, 'noindex') !== false, 'admin login should not be indexed');
    ok(strpos($html, 'role="alert"') === false, 'no error should show on a plain GET');
});
t('no emoji in the ordering page markup or its script', function () {
    $re = '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u';
    foreach (['index.php', 'assets/js/app.js', 'components/header.php', 'components/layout.php', 'terms.php', 'refund-policy.php', 'privacy-policy.php'] as $f) {
        ok(!preg_match($re, file_get_contents(BASEPATH_T . '/' . $f)), "$f still contains an emoji");
    }
});

echo "\nCart and checkout restyle (Phase 3)\n";
$cartFiles = ['cart.php', 'assets/js/cart-page.js'];
t('cart and checkout carry no emoji', function () use ($cartFiles) {
    $re = '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B50}\x{FE0F}]/u';
    foreach ($cartFiles as $f) {
        $n = 0; foreach (explode("\n", file_get_contents(BASEPATH_T . '/' . $f)) as $l) if (preg_match($re, $l) || preg_match('/\\\\u(d83[c-f]|2[67][0-9a-f]{2}|fe0f)/i', $l)) $n++; // also catches \uXXXX escapes
        ok($n === 0, "$f still has $n line(s) with an emoji");
    }
});
t('cart and checkout use the design palette, not the old greens and reds', function () use ($cartFiles) {
    foreach ($cartFiles as $f) {
        $src = strtoupper(file_get_contents(BASEPATH_T . '/' . $f));
        foreach (['#2E7D32', '#E53935', '#4CAF50', '#F4F6F4', '#1F2937', '#E8F5E9', '#FEF2F2'] as $old) ok(strpos($src, $old) === false, "$f still uses $old");
    }
});
t('no inline shadows and no long dashes in checkout copy', function () use ($cartFiles) {
    foreach ($cartFiles as $f) {
        $src = file_get_contents(BASEPATH_T . '/' . $f);
        ok(!preg_match('/style="[^"]*box-shadow/i', $src), "$f has an inline box-shadow");
        $vis = preg_replace(['#<!--.*?-->#s', '#/\*.*?\*/#s', '#^\s*(//|\*).*$#m', '#<\?php.*?\?>#s'], '', $src);
        ok(strpos($vis, '—') === false && strpos($vis, '&mdash;') === false, "$f has a long dash in visible copy");
    }
});
t('old order-success page only forwards to Track Order and shows no order data', function () {
    $src = file_get_contents(BASEPATH_T . '/order-success.php');
    ok(strpos($src, 'Location: track-order.php') !== false, 'does not forward to track-order.php');
    ok(stripos($src, 'SELECT') === false && stripos($src, 'delivery_address') === false && stripos($src, 'db()') === false, 'still reads order data');
});
t('order confirmation shows exact amounts and keeps a way forward', function () {
    $js = file_get_contents(BASEPATH_T . '/assets/js/cart-page.js');
    ok(strpos($js, 'Continue shopping') !== false, 'confirmation has no Continue shopping button');
    ok(strpos($js, 'startRedirectCountdown') === false, 'confirmation still auto-redirects');
    ok(strpos($js, "toLocaleString('en-IN')") === false, 'cart-page.js formats money without fsMoney()');
    ok(fs_money(166.5) === '166.50' && fs_money(120) === '120' && fs_money(7.5) === '7.50' && fs_money('1234') === '1,234', 'fs_money() output is wrong');
});

echo "\nLogin, sign-up and reset page restyle (Phase 3b)\n";
$authFiles = ['login.php', 'reset-password.php'];
t('login and reset pages carry no emoji and no long dashes in visible text', function () use ($authFiles) {
    $re = '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B50}\x{FE0F}]/u';
    foreach ($authFiles as $f) {
        $src = file_get_contents(BASEPATH_T . '/' . $f);
        ok(!preg_match($re, $src), "$f still has an emoji");
        ok(!preg_match('/\\u(d83[c-f]|2[67][0-9a-f]{2})/i', $src), "$f still has an emoji escape");
        $vis = preg_replace(['#<!--.*?-->#s', '#/\*.*?\*/#s', '#^\s*//.*$#m', '#<\?php.*?\?>#s'], '', $src);
        ok(strpos($vis, '—') === false && strpos($vis, '&mdash;') === false, "$f has a long dash");
    }
});
t('login and reset pages use the design palette and fonts', function () use ($authFiles) {
    foreach ($authFiles as $f) {
        $src = strtoupper(file_get_contents(BASEPATH_T . '/' . $f));
        foreach (['#2E7D32', '#E53935', '#4CAF50', '#F4F6F4', '#1F2937', '#E8F5E9', '#FEF2F2', '#1E40AF', '#3B82F6', '#EFF6FF', '#166534', '#DCFCE7'] as $old) ok(strpos($src, $old) === false, "$f still uses $old");
        ok(stripos($src, 'POPPINS') === false, "$f still uses Poppins");
        ok(strpos($src, 'FS-DESIGN.CSS') !== false, "$f does not load fs-design.css");
        ok(!preg_match('/box-shadow/i', $src), "$f still has a box-shadow");
    }
});
t('auth pages are not framed or cached with secrets (headers) and still load', function () use ($BASE) {
    foreach (['/login.php', '/reset-password.php?token=x'] as $p) {
        [$s, $h, , $html] = (new Client($BASE))->req('GET', $p);
        ok($s === 200, "$p HTTP $s");
        ok(stripos($h, 'X-Frame-Options') !== false, "$p can be framed");
        ok(stripos($html, 'fs-design.css') !== false, "$p missing design file");
    }
});

echo "\nDark theme, My Account and tracking restyle (Phase 3c)\n";
t('dark theme is defined in the design tokens (page, surface, ink, line)', function () {
    $css = file_get_contents(BASEPATH_T . '/assets/css/fs-design.css');
    ok(preg_match('/body\.dark-mode\s*\{[^}]*--fs-page\s*:[^}]*--fs-surface\s*:[^}]*--fs-ink\s*:[^}]*--fs-line\s*:/s', $css) === 1, 'no dark token block in fs-design.css');
});
t('customer pages have no dark mode: no switch, no saved setting, no dark styles', function () {
    foreach (['login.php', 'reset-password.php', 'components/layout.php', 'components/header.php'] as $f) {
        $src = file_get_contents(BASEPATH_T . '/' . $f);
        ok(strpos($src, 'fs_dark_mode') === false, "$f still reads or writes the dark setting");
        ok(strpos($src, 'dark-toggle-btn') === false && strpos($src, 'themeToggle') === false, "$f still has a theme switch");
    }
    foreach (['assets/css/style.css', 'assets/css/fs-premium.css'] as $f) {
        ok(strpos(file_get_contents(BASEPATH_T . '/' . $f), 'body.dark-mode') === false, "$f still has dark styles");
    }
});
t('dark contrast: every text/background pair in the dark tokens passes 4.5:1', function () {
    $css = file_get_contents(BASEPATH_T . '/assets/css/fs-design.css');
    preg_match('/body\.dark-mode\s*\{([^}]*)\}/s', $css, $m);
    ok(!empty($m[1]), 'no dark block');
    preg_match_all('/--(fs-[a-z0-9-]+)\s*:\s*(#[0-9a-fA-F]{6})/', $m[1], $mm, PREG_SET_ORDER);
    $v = []; foreach ($mm as $x) $v[$x[1]] = $x[2];
    $lum = function ($hex) { $h = ltrim($hex, '#'); $c = [hexdec(substr($h,0,2)), hexdec(substr($h,2,2)), hexdec(substr($h,4,2))];
        foreach ($c as &$z) { $z /= 255; $z = $z <= 0.03928 ? $z / 12.92 : pow(($z + 0.055) / 1.055, 2.4); }
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2]; };
    $ratio = function ($a, $b) use ($lum) { $x = $lum($a); $y = $lum($b); if ($x < $y) { [$x, $y] = [$y, $x]; } return ($x + 0.05) / ($y + 0.05); };
    foreach (['fs-ink', 'fs-ink-2', 'fs-ink-3'] as $ink) foreach (['fs-page', 'fs-surface'] as $bg) {
        ok(isset($v[$ink], $v[$bg]), "missing $ink or $bg");
        ok($ratio($v[$ink], $v[$bg]) >= 4.5, "$ink on $bg is " . round($ratio($v[$ink], $v[$bg]), 2) . ':1');
    }
});
t('My Account and tracking pages: no emoji, no long dashes, palette and design file', function () {
    $re = '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{2604}\x{2606}-\x{27BF}\x{2B50}\x{FE0F}]/u'; // plain text star U+2605 is the rating control, allowed
    foreach (['my-account.php', 'track-order.php', 'assets/js/dashboard.js', 'assets/js/track-order.js'] as $f) {
        if (!is_file(BASEPATH_T . '/' . $f)) continue;
        $src = file_get_contents(BASEPATH_T . '/' . $f);
        ok(!preg_match($re, $src), "$f has an emoji");
        ok(!preg_match('/\\u(d83[c-f]|2[67][0-9a-f]{2})/i', $src), "$f has an emoji escape");
        $vis = preg_replace(['#<!--.*?-->#s', '#/\*.*?\*/#s', '#^\s*//.*$#m', '#<\?php.*?\?>#s'], '', $src);
        ok(strpos($vis, '—') === false && strpos($vis, '&mdash;') === false, "$f has a long dash");
        $up = strtoupper($src);
        foreach (['#2E7D32', '#E53935', '#4CAF50', '#F4F6F4', '#1F2937', '#E8F5E9', '#FEF2F2'] as $old) ok(strpos($up, $old) === false, "$f uses $old");
    }
});
t('My Account hub shows real order counts (not the silent 0/0/0 error fallback)', function () use ($BASE, $pdo) {
    publicUser($pdo, 'stats_u@example.test', 'Stats#Pass1');
    $u = (new Client($BASE))->withCsrf();
    $u->req('POST', '/api/public-auth.php', http_build_query(['action' => 'public_login', 'email' => 'stats_u@example.test', 'password' => 'Stats#Pass1']), ['Content-Type: application/x-www-form-urlencoded'], false);
    [, , $o1] = $u->req('POST', '/api/place-order.php', order()); [, , $o2] = $u->req('POST', '/api/place-order.php', order());
    ok(!empty($o1['success']) && !empty($o2['success']), 'setup orders failed');
    $pdo->prepare("UPDATE orders SET status='delivered' WHERE order_id=?")->execute([$o1['order_id']]);
    [$s, , , $html] = $u->req('GET', '/my-account.php');
    ok($s === 200, "my-account HTTP $s");
    preg_match('/id="accStatOrders">(\d+)</', $html, $a); preg_match('/id="accStatDelivered">(\d+)</', $html, $b); preg_match('/id="accStatPending">(\d+)</', $html, $c);
    ok(($a[1] ?? '') === '2', 'total orders shown: ' . ($a[1] ?? 'none') . ', expected 2');
    ok(($b[1] ?? '') === '1', 'delivered shown: ' . ($b[1] ?? 'none') . ', expected 1');
    ok(($c[1] ?? '') === '1', 'pending shown: ' . ($c[1] ?? 'none') . ', expected 1');
});
t('JavaScript on the restyled pages still parses (node --check on files and inline scripts)', function () {
    $node = trim((string)@shell_exec(stripos(PHP_OS, 'WIN') === 0 ? 'where node 2>nul' : 'command -v node'));
    if ($node === '') { echo "  (skipped, node not installed)\n"; return; }
    $node = strtok($node, "\r\n");
    $check = function ($code, $label) use ($node) {
        $tmp = tempnam(sys_get_temp_dir(), 'js') . '.js';
        file_put_contents($tmp, $code);
        $out = []; $rc = 0;
        exec('"' . $node . '" --check ' . escapeshellarg($tmp) . ' 2>&1', $out, $rc);
        @unlink($tmp);
        ok($rc === 0, "$label has a JavaScript syntax error: " . substr(implode(' ', $out), 0, 160));
    };
    foreach (['assets/js/dashboard.js', 'assets/js/app.js', 'assets/js/cart-page.js'] as $f) {
        $check(file_get_contents(BASEPATH_T . '/' . $f), $f);
    }
    foreach (['my-account.php', 'track-order.php', 'login.php', 'reset-password.php', 'cart.php'] as $f) {
        $src = file_get_contents(BASEPATH_T . '/' . $f);
        preg_match_all('#<script(?![^>]*\bsrc=)[^>]*>(.*?)</script>#s', $src, $m);
        foreach ($m[1] as $i => $code) $check(preg_replace('#<\?.*?\?>#s', '0', $code), "$f inline script " . ($i + 1));
    }
});

echo "\nInfo pages, theme icon and compact mobile (Phase 3d)\n";
t('header: Contact menu offers Call and WhatsApp, Language menu offers English, Hindi and Telugu', function () {
    $h = file_get_contents(BASEPATH_T . '/components/header.php');
    ok(preg_match('/<button[^>]*hdr-contact-btn[^>]*aria-haspopup="menu"[^>]*aria-expanded=/', $h) === 1, 'contact button is not a menu button');
    ok(strpos($h, 'href="tel:+') !== false && strpos($h, 'https://wa.me/') !== false, 'contact menu needs both a tel: and a wa.me link');
    foreach (['en', 'hi', 'te'] as $code) {
        ok(strpos($h, 'data-lang-option="' . $code . '"') !== false, "language menu has no $code option");
    }
    $l = file_get_contents(BASEPATH_T . '/components/layout.php');
    ok(strpos($l, 'assets/js/i18n.js') !== false && strpos($l, 'assets/js/header-menus.js') !== false, 'layout does not load the language and menu scripts');
    $js = file_get_contents(BASEPATH_T . '/assets/js/i18n.js');
    ok(strpos($js, "'Hindi'") === false || strpos($js, 'fs_lang') !== false, 'language choice is not saved');
    ok(strpos($js, 'Fresh vegetables, delivered to your door') !== false && strpos($js, 'తాజా కూరగాయలు') !== false && strpos($js, 'ताज़ी सब्ज़ियाँ') !== false, 'hero line is not translated');
});
t('About, FAQ and Support: no emoji, no long dashes, no shadows, old colours or Poppins', function () {
    $re = '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B50}\x{FE0F}]/u';
    foreach (['about.php', 'faq.php', 'customer-support.php'] as $f) {
        $src = file_get_contents(BASEPATH_T . '/' . $f);
        ok(!preg_match($re, $src), "$f has an emoji");
        $vis = preg_replace(['#<!--.*?-->#s', '#/\*.*?\*/#s', '#^\s*//.*$#m'], '', $src);
        ok(strpos($vis, '—') === false && strpos($vis, '&mdash;') === false, "$f has a long dash");
        ok(stripos($src, 'box-shadow') === false && stripos($src, 'var(--shadow-card)') === false, "$f has a shadow");
        $up = strtoupper($src);
        foreach (['#2E7D32', '#E53935', '#1A7D2E', '#E8F5E9', '#FEF2F2'] as $old) ok(strpos($up, $old) === false, "$f uses $old");
    }
});
t('About and Support make no claims the owner has not confirmed', function () {
    $all = file_get_contents(BASEPATH_T . '/about.php') . file_get_contents(BASEPATH_T . '/customer-support.php') . file_get_contents(BASEPATH_T . '/faq.php');
    foreach (['8 AM guaranteed', 'No middlemen', 'middlemen', 'Satisfaction guaranteed', 'satisfaction guaranteed', 'since 2024', 'revolutionize', 'within 24 hours', 'every single day', 'best prices', 'Best Prices'] as $claim) {
        ok(stripos($all, $claim) === false, "unverified claim still present: $claim");
    }
});
t('public stylesheets use theme tokens for surface backgrounds (so dark mode follows)', function () {
    foreach (['ordering.css', 'style.css', 'components.css', 'layout.css', 'public-md3.css'] as $f) {
        $css = file_get_contents(BASEPATH_T . '/assets/css/' . $f);
        // the old dark block in style.css is allowed to name its own colours
        $css = preg_replace('/body\.dark-mode[^{]*\{[^}]*\}/s', '', $css);
        preg_match_all('/background(?:-color)?\s*:\s*#(?:FFFDF8|F7F2E8|FAF6EC|EEF3E9|EFE9DB|E7EEE1|FBEAE7|F6E7D0)\b/i', $css, $m);
        ok(count($m[0]) === 0, "$f still hard-codes " . count($m[0]) . ' light surface background(s)');
    }
});
t('FAQ does not promise online payment that is not available', function () {
    $f = file_get_contents(BASEPATH_T . '/faq.php');
    ok(stripos($f, 'Razorpay may be available') === false, 'FAQ still hints at Razorpay');
});
t('dark theme covers the policy draft notice and the info-page cards', function () {
    $css = file_get_contents(BASEPATH_T . '/assets/css/fs-design.css');
    ok(strpos($css, 'body.dark-mode .policy .draft') !== false, 'no dark rule for the policy draft notice');
    ok(strpos($css, '.info-card') !== false, 'info-page card style missing');
});
t('compact mobile: phone rules exist for page padding, headings and cards', function () {
    $css = file_get_contents(BASEPATH_T . '/assets/css/fs-design.css');
    ok(preg_match('/@media\s*\(max-width:\s*575px\)\s*\{[^@]*\.page-wrapper/s', $css) === 1, 'no phone block for .page-wrapper spacing');
    ok(strpos($css, '--fs-tap: 44px') !== false || strpos($css, 'min-height: 44px') !== false, 'no 44px tap target rule');
});

echo "\nAdmin panel (Phase 5)\n";
$adminFiles = ['admin/index.php', 'admin/orders.php', 'admin/vegetables.php', 'admin/settings.php', 'admin/security.php', 'admin/chrome.php', 'admin/phone-order.php', 'admin/team.php', 'admin/new-password.php'];
t('admin pages carry no emoji, arrows or em dashes', function () use ($adminFiles) {
    foreach ($adminFiles as $f) {
        $n = 0;
        foreach (explode("\n", file_get_contents(BASEPATH_T . '/' . $f)) as $l) {
            if (preg_match('/[\x{1F000}-\x{1FAFF}\x{2190}-\x{21FF}\x{2300}-\x{23FF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{2014}]/u', $l)) $n++;
        }
        ok($n === 0, "$f still has $n line(s) with an emoji, arrow or em dash");
    }
});
t('admin pages use the shared chrome, the admin skin and the design tokens', function () use ($adminFiles) {
    foreach (array_slice($adminFiles, 0, 5) as $f) {
        $src = file_get_contents(BASEPATH_T . '/' . $f);
        ok(strpos($src, 'adminChrome(') !== false, "$f must render adminChrome()");
        ok(strpos($src, 'adminHead(') !== false, "$f must start with adminHead()");
        foreach (['Poppins', 'linear-gradient', '#2E7D32', '#4CAF50', '#E53935'] as $bad) ok(stripos($src, $bad) === false, "$f still contains $bad");
    }
});
t('admin skin has dark tokens and no gradient; chrome has the theme toggle and the menu', function () {
    $css = file_get_contents(BASEPATH_T . '/assets/css/fs-admin.css');
    ok(strpos($css, 'body.dark-mode') !== false, 'no dark tokens in fs-admin.css');
    ok(stripos($css, 'linear-gradient') === false, 'fs-admin.css must not use gradients');
    $chrome = file_get_contents(BASEPATH_T . '/admin/chrome.php');
    foreach (['tabler.min.css', 'sha256-', 'fs-admin.css', 'admin-ui.js'] as $k) ok(strpos($chrome, $k) !== false, "adminHead() does not load $k");
    foreach (['adminThemeToggle', 'fs_dark_mode', 'window.toggleSidebar', 'class="tab-bar"'] as $k) ok(strpos($chrome, $k) !== false, "chrome.php missing $k");
});
t('admin never uses the browser pop-ups: our own dialog and messages instead', function () {
    foreach (array_merge(glob(BASEPATH_T . '/admin/*.php'), [BASEPATH_T . '/assets/js/admin-ui.js']) as $f) {
        ok(preg_match('/(?<![A-Za-z0-9_.$])(?:window\.)?(?:alert|confirm|prompt)\(/', file_get_contents($f)) === 0, basename($f) . ' still opens a browser pop-up');
    }
});
t('signed-in admin pages render the app bar and tab bar', function () use ($BASE) {
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    foreach (['index', 'orders', 'vegetables', 'settings', 'security'] as $p) {
        [$s, , , $html] = $a->req('GET', '/admin/' . $p . '.php');
        ok($s === 200, "admin $p HTTP $s");
        ok(strpos($html, 'id="adminThemeToggle"') !== false && strpos($html, 'class="tab-bar"') !== false, "admin $p missing the app bar or tab bar");
    }
});

echo "\nSessions follow the account (deleted or switched-off accounts are signed out)\n";
function pubLoginClient(string $BASE, string $email, string $pass): Client {
    $c = (new Client($BASE))->withCsrf();
    $c->req('POST', '/api/public-auth.php', http_build_query(['action' => 'public_login', 'email' => $email, 'password' => $pass]), ['Content-Type: application/x-www-form-urlencoded'], false);
    return $c;
}
function orderOwner(PDO $pdo, string $orderId): string {
    $q = $pdo->prepare('SELECT hotel_id FROM orders WHERE order_id=?'); $q->execute([$orderId]);
    return (string)$q->fetchColumn();
}
foreach ([
    'deleted'     => 'DELETE FROM public_users WHERE id=?',
    'switched off' => 'UPDATE public_users SET is_active=0 WHERE id=?',
    'unverified'  => 'UPDATE public_users SET email_verified=0 WHERE id=?',
] as $label => $sql) {
    t("customer whose account is $label is treated as a guest on the next request", function () use ($BASE, $pdo, $sql) {
        $id = publicUser($pdo, 'sess_check@example.test', 'Sess#Check-1');
        $c = pubLoginClient($BASE, 'sess_check@example.test', 'Sess#Check-1');
        [, , $j] = $c->req('POST', '/api/place-order.php', order());
        ok(!empty($j['success']) && orderOwner($pdo, $j['order_id']) === 'PUB' . $id, 'signed-in order was not owned by the account: ' . json_encode($j));
        $pdo->prepare($sql)->execute([$id]);
        [, , $j2] = $c->req('POST', '/api/place-order.php', order());
        ok(!empty($j2['success']), 'guest order failed: ' . json_encode($j2));
        ok(strpos(orderOwner($pdo, $j2['order_id']), 'GUEST-') === 0, 'the old session still acted as the account: ' . orderOwner($pdo, $j2['order_id']));
        [$s, , , $html] = $c->req('GET', '/my-account.php');
        ok(strpos($html, 'Hi, Sec User') === false, 'the account page still greeted a dead account');
        $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute(['sess_check@example.test']);
    });
}
t('customer account that is fine keeps working and picks up a changed name', function () use ($BASE, $pdo) {
    $id = publicUser($pdo, 'sess_check@example.test', 'Sess#Check-1');
    $c = pubLoginClient($BASE, 'sess_check@example.test', 'Sess#Check-1');
    $pdo->prepare("UPDATE public_users SET name='Renamed Person' WHERE id=?")->execute([$id]);
    [, , $j] = $c->req('POST', '/api/place-order.php', order());
    ok(!empty($j['success']) && orderOwner($pdo, $j['order_id']) === 'PUB' . $id, 'a healthy account lost its session');
    [$s, , , $html] = $c->req('GET', '/my-account.php');
    ok($s === 200 && strpos($html, 'Renamed Person') !== false, 'session name was not refreshed from the account');
    $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute(['sess_check@example.test']);
});
foreach (['removed' => 'DELETE FROM admins WHERE username=?', 'switched off' => 'UPDATE admins SET is_active=0 WHERE username=?'] as $label => $sql) {
    t("admin who is $label loses access on the next request", function () use ($BASE, $pdo, $sql) {
        ensureAdmin($pdo, 'sectest_sess', 'Sec#Sess-12345');
        $a = adminLogin($BASE, 'sectest_sess', 'Sec#Sess-12345');
        [$s] = $a->req('GET', '/api/admin-orders.php?action=dashboard_stats');
        ok($s === 200, "admin API HTTP $s before the change");
        $pdo->prepare($sql)->execute(['sectest_sess']);
        [$s] = $a->req('GET', '/api/admin-orders.php?action=dashboard_stats');
        ok($s === 403 || $s === 401, "admin API still open after the account changed (HTTP $s)");
        [$s2, $hdr] = $a->req('GET', '/admin/orders.php');
        ok($s2 === 302 || stripos($hdr, 'Location:') !== false, "admin page still opened (HTTP $s2)");
        $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['sectest_sess']);
    });
}
t('admin role change applies on the next request', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'sectest_sess', 'Sec#Sess-12345');
    $a = adminLogin($BASE, 'sectest_sess', 'Sec#Sess-12345');
    [$s] = $a->req('GET', '/admin/settings.php');
    ok($s === 200, "full admin could not open the settings page (HTTP $s)");
    $pdo->prepare("UPDATE admins SET role='order_manager' WHERE username=?")->execute(['sectest_sess']);
    [$s2] = $a->req('GET', '/admin/settings.php');
    ok($s2 !== 200, 'a demoted admin still opened a full-admin page');
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['sectest_sess']);
});

echo "\nAdmin: switching customers off and on\n";
function pubState(PDO $pdo, int $id): int { $q = $pdo->prepare('SELECT is_active FROM public_users WHERE id=?'); $q->execute([$id]); return (int)$q->fetchColumn(); }
function switchPost(Client $a, int $id, string $to, bool $csrf = true): array {
    $had = $a->csrf; if (!$csrf) $a->csrf = null;
    $r = $a->req('POST', '/admin/customers.php', http_build_query(['id' => $id, 'to' => $to]), ['Content-Type: application/x-www-form-urlencoded'], false);
    $a->csrf = $had; return $r;
}
t('customers page is for full admins only', function () use ($BASE, $pdo) {
    [$s, $hdr] = (new Client($BASE))->req('GET', '/admin/customers.php');
    ok($s === 302 && stripos($hdr, 'login.php') !== false, "signed-out visitor got HTTP $s");
    ensureAdmin($pdo, 'sectest_cust', 'Sec#Cust-12345');
    $pdo->prepare("UPDATE admins SET role='order_manager' WHERE username=?")->execute(['sectest_cust']);
    $m = adminLogin($BASE, 'sectest_cust', 'Sec#Cust-12345');
    [$s2] = $m->req('GET', '/admin/customers.php');
    ok($s2 === 403, "order manager got HTTP $s2");
    $id = publicUser($pdo, 'sw_check@example.test', 'Sw#Check-12345');
    [$s3] = switchPost($m, $id, 'off');
    ok($s3 === 403 && pubState($pdo, $id) === 1, 'an order manager switched a customer off');
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['sectest_cust']);
    $pdo->prepare('DELETE FROM public_users WHERE id=?')->execute([$id]);
    [$s4] = (new Client($BASE))->req('POST', '/admin/customers.php', http_build_query(['id' => 1, 'to' => 'off']), ['Content-Type: application/x-www-form-urlencoded'], false);
    ok($s4 === 403 || $s4 === 302, "signed-out POST got HTTP $s4");
});
t('page lists customers, finds them by search, and needs the security token to change one', function () use ($BASE, $pdo) {
    $id = publicUser($pdo, 'sw_check@example.test', 'Sw#Check-12345');
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    [$s, , , $html] = $a->req('GET', '/admin/customers.php?q=' . rawurlencode('sw_check@example'));
    ok($s === 200 && strpos($html, 'sw_check@example.test') !== false && strpos($html, 'Switch off') !== false, 'customer not found by search');
    [, , , $none] = $a->req('GET', '/admin/customers.php?q=' . rawurlencode('no-such-person-zzz'));
    ok(strpos($none, 'No customers match that.') !== false, 'empty search did not say so');
    [, , , $inj] = $a->req('GET', '/admin/customers.php?q=' . rawurlencode('"><script>alert(1)</script>'));
    ok(strpos($inj, '<script>alert(1)</script>') === false, 'search text was not escaped');
    [$s2] = switchPost($a, $id, 'off', false);
    ok($s2 === 403 && pubState($pdo, $id) === 1, "missing security token was accepted (HTTP $s2)");
    [$s3] = switchPost($a, $id, 'maybe');
    ok(pubState($pdo, $id) === 1, 'a bad value changed the account');
    $pdo->prepare('DELETE FROM public_users WHERE id=?')->execute([$id]);
});
t('switch off signs the customer out and blocks sign-in with a clear message; switch on restores it', function () use ($BASE, $pdo) {
    $id = publicUser($pdo, 'sw_check@example.test', 'Sw#Check-12345');
    $c = pubLoginClient($BASE, 'sw_check@example.test', 'Sw#Check-12345');
    [, , $j] = $c->req('POST', '/api/place-order.php', order());
    ok(!empty($j['success']) && orderOwner($pdo, $j['order_id']) === 'PUB' . $id, 'customer could not order before the switch');
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    [$s] = switchPost($a, $id, 'off');
    ok($s === 302 && pubState($pdo, $id) === 0, "switch off failed (HTTP $s)");
    [, , $j2] = $c->req('POST', '/api/place-order.php', order());
    ok(strpos(orderOwner($pdo, $j2['order_id']), 'GUEST-') === 0, 'a switched-off customer kept ordering as themselves');
    $login = function (string $pass) use ($BASE) {
        $n = (new Client($BASE))->withCsrf();
        return $n->req('POST', '/api/public-auth.php', http_build_query(['action' => 'public_login', 'email' => 'sw_check@example.test', 'password' => $pass]), ['Content-Type: application/x-www-form-urlencoded'], false)[2];
    };
    $good = $login('Sw#Check-12345');
    ok(empty($good['success']) && stripos((string)$good['message'], 'switched off') !== false, 'no clear message: ' . json_encode($good));
    $bad = $login('wrong-password-1');
    ok(empty($bad['success']) && stripos((string)$bad['message'], 'invalid') !== false && stripos((string)$bad['message'], 'switched off') === false, 'a wrong password learned about the account state: ' . json_encode($bad));
    [, , , $html] = $a->req('GET', '/admin/customers.php?show=off&q=sw_check');
    ok(strpos($html, 'Switched off') !== false && strpos($html, 'Switch on') !== false, 'switched-off customer not shown under Switched off');
    [$s2] = switchPost($a, $id, 'on');
    ok($s2 === 302 && pubState($pdo, $id) === 1, 'switch on failed');
    $again = $login('Sw#Check-12345');
    ok(!empty($again['success']), 'could not sign in after switching back on: ' . json_encode($again));
    $pdo->prepare('DELETE FROM public_users WHERE id=?')->execute([$id]);
});
t('the old password-only admin login stays valid only while it is enabled', function () {
    $script = BASEPATH_T . '/tests/legacy_admin_probe.php';
    foreach (['off' => 'out', 'on' => 'in'] as $mode => $want) {
        $got = trim((string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg(BASEPATH_T) . ' ' . $mode));
        ok($got === $want, "legacy admin with ALLOW_LEGACY_ADMIN $mode: expected $want, got '$got'");
    }
});
t('admin menu shows Customers to full admins', function () use ($BASE) {
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    [, , , $html] = $a->req('GET', '/admin/index.php');
    ok(strpos($html, 'href="customers.php"') !== false, 'no Customers link in the menu');
});
t('the Place Order bar stays on screen while scrolling and typing', function () {
    $css = file_get_contents(BASEPATH_T . '/assets/css/fs-premium.css');
    $v3 = substr($css, strrpos($css, 'Cart v3'));
    ok(preg_match('/\.c3-bar \{[^}]*position: fixed/', $v3) === 1, 'the bar is not fixed to the screen on phones');
    ok(preg_match('/\.c3-bar \{[^}]*translateY\(calc\(var\(--kb, 0px\) \* -1\)\)/', $v3) === 1, 'the bar does not ride above the keyboard');
    ok(!preg_match('/:focus\)[^{]*\.c3-bar[^{]*\{[^}]*(visibility: hidden|opacity: 0|translateY\(150%\))/', $css), 'the bar still hides while a field has focus');
    ok(!preg_match('/\.c3-bar\s*\{[^}]*(visibility: hidden|display: none)/', $v3), 'the bar can be hidden');
    $js = file_get_contents(BASEPATH_T . '/assets/js/cart-page.js');
    ok(strpos($js, 'function initPlaceBar') !== false && strpos($js, 'visualViewport') !== false, 'the bar does not measure the keyboard');
    ok(strpos(file_get_contents(BASEPATH_T . '/cart.php'), 'id="placeBar"') !== false, 'the bar markup is missing');
});
t('the cart keeps the typed details and the location pin when the customer leaves and returns', function () {
    $js = file_get_contents(BASEPATH_T . '/assets/js/cart-page.js');
    foreach (['fs_checkout_draft', 'function saveDraft', 'function readDraft', 'function applyDraft', 'function forgetCheckoutDraft', 'pagehide', 'PIN_TTL', 'draftOwner'] as $needle) ok(strpos($js, $needle) !== false, "cart-page.js is missing: $needle");
    ok(preg_match('/forgetCheckoutDraft\(\);/', $js) === 1 && strpos($js, 'Cart.clear();' . "\n" . '    forgetCheckoutDraft();') !== false, 'the draft is not deleted once the order is placed');
    ok(strpos($js, 'd.who === draftOwner()') !== false, 'a draft could be shown to a different customer');
    ok(preg_match('/PIN_TTL\s*=\s*6 \* 60 \* 60 \* 1000/', $js) === 1, 'an old location pin is never dropped');
    $pol = file_get_contents(BASEPATH_T . '/privacy-policy.php');
    ok(stripos($pol, 'checkout details') !== false || stripos($pol, 'typed on the cart') !== false, 'the privacy policy does not mention keeping cart details on the phone');
});
t('every id the cart script looks up exists on the cart page', function () {
    $js  = file_get_contents(BASEPATH_T . '/assets/js/cart-page.js');
    $php = file_get_contents(BASEPATH_T . '/cart.php') . file_get_contents(BASEPATH_T . '/components/layout.php') . file_get_contents(BASEPATH_T . '/components/header.php');
    preg_match_all("/getElementById\('([A-Za-z0-9_-]+)'\)/", $js, $m);
    $missing = [];
    $guarded = ['stickyCartBar', 'cartContent'];   // both are looked up with a fallback / null check
    foreach (array_unique($m[1]) as $id) {
        if (in_array($id, $guarded, true)) continue;
        if (strpos($php, 'id="' . $id . '"') === false && strpos($js, "id=\"$id\"") === false) $missing[] = $id;
    }
    // ids that only exist when a feature is on (logged in / guest) are written in cart.php too, so anything left is a real miss
    ok(!$missing, 'cart-page.js looks up ids that are not on the page: ' . implode(', ', $missing));
});

echo "\nCustomer account: change password, profile, delete\n";
function acctApi(Client $c, string $action, array $body): array {
    $r = $c->req('POST', '/api/user-features.php?action=' . $action, $body);
    return [$r[0], is_array($r[2]) ? $r[2] : []];
}
function pubLoginOk(string $BASE, string $email, string $pass): bool {
    $n = (new Client($BASE))->withCsrf();
    $j = $n->req('POST', '/api/public-auth.php', http_build_query(['action' => 'public_login', 'email' => $email, 'password' => $pass]), ['Content-Type: application/x-www-form-urlencoded'], false)[2];
    return !empty($j['success']);
}
t('change password: checks, then signs out the other devices but not this one', function () use ($BASE, $pdo) {
    $id = publicUser($pdo, 'acct_check@example.test', 'Acct#Old-12345');
    $phone = $pdo->query("SELECT phone FROM public_users WHERE id=$id")->fetchColumn();
    $a = pubLoginClient($BASE, 'acct_check@example.test', 'Acct#Old-12345');   // this device
    $b = pubLoginClient($BASE, 'acct_check@example.test', 'Acct#Old-12345');   // another device
    [, $r] = acctApi($a, 'change_password', ['current' => 'nope', 'new' => 'Acct#New-12345']);
    ok(empty($r['success']) && stripos($r['message'], 'not right') !== false, 'wrong current password accepted: ' . json_encode($r));
    [, $r] = acctApi($a, 'change_password', ['current' => 'Acct#Old-12345', 'new' => 'short']);
    ok(empty($r['success']), 'a short password was accepted');
    [, $r] = acctApi($a, 'change_password', ['current' => 'Acct#Old-12345', 'new' => 'Acct#Old-12345']);
    ok(empty($r['success']), 'the same password was accepted');
    ok(pubLoginOk($BASE, 'acct_check@example.test', 'Acct#Old-12345'), 'old password stopped working after failed attempts');
    [, $r] = acctApi($a, 'change_password', ['current' => 'Acct#Old-12345', 'new' => 'Acct#New-12345']);
    ok(!empty($r['success']), 'password change failed: ' . json_encode($r));
    ok(!pubLoginOk($BASE, 'acct_check@example.test', 'Acct#Old-12345'), 'old password still works');
    ok(pubLoginOk($BASE, 'acct_check@example.test', 'Acct#New-12345'), 'new password does not work');
    $ra = $a->req('GET', '/api/user-features.php?action=list_addresses')[2];
    $rb = $b->req('GET', '/api/user-features.php?action=list_addresses')[2];
    ok(!empty($ra['success']), 'the device that changed the password lost its login');
    ok(empty($rb['success']), 'another device stayed signed in after the password changed');
    $pdo->prepare('DELETE FROM public_users WHERE id=?')->execute([$id]);
});
t('profile: email change needs the password, phone is checked, names are stored as typed', function () use ($BASE, $pdo) {
    $id = publicUser($pdo, 'acct_check@example.test', 'Acct#Pass-12345');
    $other = publicUser($pdo, 'acct_other@example.test', 'Acct#Pass-12345');
    $otherPhone = $pdo->query("SELECT phone FROM public_users WHERE id=$other")->fetchColumn();
    $c = pubLoginClient($BASE, 'acct_check@example.test', 'Acct#Pass-12345');
    $base = ['name' => "Anil O'Brien & Sons", 'email' => 'acct_check@example.test', 'phone' => '9876501234'];
    [, $r] = acctApi($c, 'update_profile', $base);
    ok(!empty($r['success']), 'plain profile save failed: ' . json_encode($r));
    $stored = $pdo->query("SELECT name FROM public_users WHERE id=$id")->fetchColumn();
    ok($stored === "Anil O'Brien & Sons", "name was stored mangled: $stored");
    [, $r] = acctApi($c, 'update_profile', ['phone' => '12345'] + $base);
    ok(empty($r['success']), 'a 5-digit phone was accepted');
    [, $r] = acctApi($c, 'update_profile', ['phone' => $otherPhone] + $base);
    ok(empty($r['success']), "someone else's phone number was accepted");
    [, $r] = acctApi($c, 'update_profile', ['email' => 'acct_new@example.test'] + $base);
    ok(empty($r['success']) && !empty($r['need_password']), 'email changed without the password: ' . json_encode($r));
    [, $r] = acctApi($c, 'update_profile', ['email' => 'acct_new@example.test', 'current_password' => 'wrong-pass-1'] + $base);
    ok(empty($r['success']), 'email changed with a wrong password');
    ok($pdo->query("SELECT email FROM public_users WHERE id=$id")->fetchColumn() === 'acct_check@example.test', 'email changed despite the refusals');
    [, $r] = acctApi($c, 'update_profile', ['email' => 'acct_new@example.test', 'current_password' => 'Acct#Pass-12345'] + $base);
    ok(!empty($r['success']), 'email change with the right password failed: ' . json_encode($r));
    ok(pubLoginOk($BASE, 'acct_new@example.test', 'Acct#Pass-12345'), 'could not sign in with the new email');
    $ok = $c->req('GET', '/api/user-features.php?action=list_addresses')[2];
    ok(!empty($ok['success']), 'the device that changed the email lost its login');
    $pdo->prepare('DELETE FROM public_users WHERE id IN (?,?)')->execute([$id, $other]);
});
t('delete account: needs the password, waits for open orders, then removes the account and detaches orders', function () use ($BASE, $pdo) {
    $id = publicUser($pdo, 'acct_check@example.test', 'Acct#Del-12345');
    $c = pubLoginClient($BASE, 'acct_check@example.test', 'Acct#Del-12345');
    $pdo->prepare("INSERT INTO user_addresses (user_id,label,full_name,address_line1,city,state,pincode,phone) VALUES (?,'Home','A','1 St','Pune','Maharashtra','411001','9000000000')")->execute([$id]);
    [, , $j] = $c->req('POST', '/api/place-order.php', order());
    $oid = $j['order_id'] ?? '';
    ok($oid !== '' && orderOwner($pdo, $oid) === 'PUB' . $id, 'could not place the test order');
    [, $r] = acctApi($c, 'delete_account', ['password' => '']);
    ok(empty($r['success']), 'delete worked without a password');
    [, $r] = acctApi($c, 'delete_account', ['password' => 'wrong-pass-1']);
    ok(empty($r['success']), 'delete worked with a wrong password');
    [, $r] = acctApi($c, 'delete_account', ['password' => 'Acct#Del-12345']);
    ok(empty($r['success']) && stripos($r['message'], 'not delivered') !== false, 'delete was allowed with an open order: ' . json_encode($r));
    ok((int)$pdo->query("SELECT COUNT(*) FROM public_users WHERE id=$id")->fetchColumn() === 1, 'account vanished while an order was open');
    $pdo->prepare("UPDATE orders SET status='delivered' WHERE order_id=?")->execute([$oid]);
    [, $r] = acctApi($c, 'delete_account', ['password' => 'Acct#Del-12345']);
    ok(!empty($r['success']), 'delete failed: ' . json_encode($r));
    ok((int)$pdo->query("SELECT COUNT(*) FROM public_users WHERE id=$id")->fetchColumn() === 0, 'account row is still there');
    ok((int)$pdo->query("SELECT COUNT(*) FROM user_addresses WHERE user_id=$id")->fetchColumn() === 0, 'saved addresses are still there');
    ok(orderOwner($pdo, $oid) === 'DELETED-' . $oid, 'the order was not detached: ' . orderOwner($pdo, $oid));
    ok(!pubLoginOk($BASE, 'acct_check@example.test', 'Acct#Del-12345'), 'could still sign in after deleting');
    $after = $c->req('GET', '/api/user-features.php?action=list_addresses')[2];
    ok(empty($after['success']), 'the deleting device was still signed in');
    $again = publicUser($pdo, 'acct_check@example.test', 'Acct#Del-12345');
    ok($again > 0, 'could not register the same email again');
    $pdo->prepare('DELETE FROM public_users WHERE id=?')->execute([$again]);
});
t('account actions need a login and the security token', function () use ($BASE) {
    $g = (new Client($BASE))->withCsrf();
    foreach (['change_password' => ['current' => 'x', 'new' => 'Whatever#12345'], 'delete_account' => ['password' => 'x'], 'update_profile' => ['name' => 'x', 'email' => 'x@example.test', 'phone' => '9000000000']] as $act => $body) {
        [, $r] = acctApi($g, $act, $body);
        ok(empty($r['success']), "$act worked for a signed-out visitor");
    }
    $bare = new Client($BASE);
    [$s] = $bare->req('POST', '/api/user-features.php?action=delete_account', ['password' => 'x']);
    ok($s === 403, "delete_account without a security token got HTTP $s");
});

t('brand: favicon, app icons and logo files are served and every page links them', function () use ($BASE) {
    $c = new Client($BASE);
    foreach (['/favicon.ico', '/favicon.svg', '/assets/images/icons/icon-192.png', '/assets/images/icons/icon-512.png',
              '/assets/images/icons/icon-maskable-512.png', '/assets/images/icons/apple-touch-icon.png',
              '/assets/images/brand/wordmark.svg', '/assets/images/brand/wordmark-on-green.svg', '/assets/images/brand/symbol-on-green.svg'] as $f) {
        [$st, $h, , $body] = $c->req('GET', $f);
        ok($st === 200 && strlen($body) > 100, "$f returned HTTP $st");
    }
    foreach (['/index.php', '/login.php', '/cart.php', '/admin/login.php', '/reset-password.php?token=x'] as $page) {
        [, , , $html] = $c->req('GET', $page);
        ok(strpos($html, 'favicon.svg') !== false && strpos($html, 'favicon.ico') !== false, "$page has no favicon links");
        ok(strpos($html, 'apple-touch-icon') !== false, "$page has no home-screen icon");
    }
    [, , , $home] = $c->req('GET', '/index.php');
    ok(strpos($home, 'brand-wordmark') !== false, 'the home page does not show the logo');
    $man = json_decode(file_get_contents(__DIR__ . '/../manifest.json'), true);
    ok(($man['theme_color'] ?? '') === '#1F3A2A', 'manifest theme colour is not the header green');
    foreach ($man['icons'] as $ic) {
        $f = realpath(__DIR__ . '/../' . ltrim(parse_url($ic['src'], PHP_URL_PATH), './'));
        ok($f && is_file($f), 'manifest icon missing: ' . $ic['src']);
        $sz = @getimagesize($f);
        ok($sz && $sz[0] === (int)explode('x', $ic['sizes'])[0], 'manifest icon has the wrong size: ' . $ic['src']);
    }
});

echo "\nMost per order, set for each vegetable\n";
t('max per order: stored per vegetable, enforced when the order is placed, set only by an admin', function () use ($BASE, $pdo) {
    $tid = (int)$GLOBALS['tomato']['id'];
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $admin = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    $guest = (new Client($BASE))->withCsrf();
    $upd = fn($c, array $b) => $c->req('POST', '/api/vegetables.php?action=update', array_merge(['id' => $tid, 'name' => 'Tomato', 'price' => (float)$GLOBALS['tomato']['price'], 'unit' => 'Kg'], $b));
    $limit = fn() => (int)$pdo->query("SELECT max_qty FROM vegetables WHERE id=$tid")->fetchColumn();
    $was = null;
    try {
        [, , $list] = $guest->req('GET', '/api/vegetables.php?action=list');
        ok(!empty($list['vegetables']) && isset($list['vegetables'][0]['max_qty']), 'the catalogue does not carry max_qty');
        $was = $limit();
        ok($was >= 1 && $was <= 100, "unexpected starting limit $was");

        [$st] = $upd($guest, ['max_qty' => 1]);
        ok($limit() === $was, 'a visitor could change the limit (HTTP ' . $st . ')');

        [, , $r] = $upd($admin, ['max_qty' => 5]);
        ok(!empty($r['success']) && $limit() === 5, 'admin could not set the limit: ' . json_encode($r));
        $upd($admin, ['max_qty' => 500]);
        ok($limit() === 10, 'a Kg limit above 10 was not capped, got ' . $limit());
        ok(fs_clean_max_qty(500, 'Piece') === 100, 'a Piece limit above 100 was not capped');
        $upd($admin, ['max_qty' => 0]);
        ok($limit() === 1, 'a limit of 0 was not raised to 1, got ' . $limit());
        $upd($admin, ['max_qty' => 5]);
        $up2 = $admin->req('POST', '/api/vegetables.php?action=update', ['id' => $tid, 'name' => 'Tomato', 'price' => (float)$GLOBALS['tomato']['price'], 'unit' => 'Kg']);
        ok($limit() === 5, 'an update that sends no limit changed it');

        $item = fn($q) => ['items' => [['id' => $GLOBALS['tomato']['id'], 'name' => 'Tomato', 'qty' => $q, 'unit' => 'Kg', 'price' => 1]]];
        [, , $okOrder] = $guest->req('POST', '/api/place-order.php', order($item(5)));
        ok(!empty($okOrder['success']), 'an order at the limit was refused: ' . json_encode($okOrder));
        [, , $tooMany] = $guest->req('POST', '/api/place-order.php', order($item(6)));
        ok(empty($tooMany['success']), 'an order over the limit was accepted');
        ok(strpos((string)($tooMany['message'] ?? ''), '5 kg') !== false, 'the refusal does not say the limit: ' . json_encode($tooMany));
        $split = ['items' => [
            ['id' => $GLOBALS['tomato']['id'], 'name' => 'Tomato', 'qty' => 3, 'unit' => 'Kg', 'price' => 1],
            ['id' => $GLOBALS['tomato']['id'], 'name' => 'Tomato', 'qty' => 3, 'unit' => 'Kg', 'price' => 1]]];
        [, , $dup] = $guest->req('POST', '/api/place-order.php', order($split));
        ok(empty($dup['success']), 'splitting one vegetable over two lines got past the limit');

        [, , $add] = $admin->req('POST', '/api/vegetables.php?action=add', ['name' => 'Limit Check Veg', 'price' => 10, 'unit' => 'Piece', 'max_qty' => 7]);
        ok(!empty($add['success']), 'could not add a vegetable with a limit: ' . json_encode($add));
        $newLimit = (int)$pdo->query('SELECT max_qty FROM vegetables WHERE id=' . (int)$add['id'])->fetchColumn();
        ok($newLimit === 7, "new vegetable limit was $newLimit");
        $pdo->prepare('DELETE FROM vegetables WHERE id=?')->execute([(int)$add['id']]);
        [, , $add2] = $admin->req('POST', '/api/vegetables.php?action=add', ['name' => 'Limit Default Veg', 'price' => 10, 'unit' => 'Kg']);
        ok((int)$pdo->query('SELECT max_qty FROM vegetables WHERE id=' . (int)$add2['id'])->fetchColumn() === 10, 'a new vegetable did not start at 10');
        $pdo->prepare('DELETE FROM vegetables WHERE id=?')->execute([(int)$add2['id']]);
    } finally {
        if ($was !== null) $pdo->prepare('UPDATE vegetables SET max_qty=? WHERE id=?')->execute([$was, $tid]);
    }
    $js = file_get_contents(__DIR__ . '/../assets/js/app.js') . file_get_contents(__DIR__ . '/../assets/js/cart-page.js');
    ok(strpos($js, 'vegMax(') !== false && strpos($js, 'showMaxDialog') !== false, 'the shop and cart screens do not use the limit');
    $adminPage = file_get_contents(__DIR__ . '/../admin/vegetables.php');
    ok(strpos($adminPage, 'newVegMax') !== false && strpos($adminPage, 'vmax-') !== false, 'the admin screen has no field for the limit');
});

echo "\nCurrent location pin\n";
t('location pin: only real coordinates are kept, stored with the order, shown to admin as a map link', function () use ($BASE, $pdo) {
    ok(fs_clean_geo(17.385044, 78.486671, 35) === [17.385044, 78.486671, 35], 'good coordinates were changed');
    ok(fs_clean_geo(200, 5) === null && fs_clean_geo(5, 181) === null, 'out-of-range coordinates were accepted');
    ok(fs_clean_geo(0, 0) === null, '(0,0) was accepted');
    ok(fs_clean_geo('abc', 5) === null && fs_clean_geo(null, null) === null && fs_clean_geo(NAN, 5) === null, 'junk coordinates were accepted');
    ok(fs_clean_geo(10, 10, -5)[2] === null, 'a negative accuracy was kept');
    ok(strpos(fs_maps_url(17.385044, 78.486671), 'query=17.385044%2C78.486671') !== false, 'map link is wrong: ' . fs_maps_url(17.385044, 78.486671));

    $guest = (new Client($BASE))->withCsrf();
    [, , $with] = $guest->req('POST', '/api/place-order.php', order(['geo_lat' => 15.170044, 'geo_lng' => 77.370671, 'geo_accuracy' => 42, 'delivery_address' => 'Geo Test Street 9']));
    ok(!empty($with['success']), 'an order with a pin was refused: ' . json_encode($with));
    $row = $pdo->prepare('SELECT geo_lat, geo_lng, geo_accuracy FROM orders WHERE order_id=?'); $row->execute([$with['order_id']]); $r = $row->fetch(PDO::FETCH_ASSOC);
    ok($r && abs((float)$r['geo_lat'] - 15.170044) < 1e-6 && abs((float)$r['geo_lng'] - 77.370671) < 1e-6 && (int)$r['geo_accuracy'] === 42, 'pin not stored: ' . json_encode($r));

    [, , $bad] = $guest->req('POST', '/api/place-order.php', order(['geo_lat' => 999, 'geo_lng' => 'x', 'delivery_address' => 'Geo Bad Street 9']));
    ok(!empty($bad['success']), 'a bad pin broke the order instead of being ignored');
    $row->execute([$bad['order_id']]); $r2 = $row->fetch(PDO::FETCH_ASSOC);
    ok($r2 && $r2['geo_lat'] === null && $r2['geo_lng'] === null, 'a bad pin was stored: ' . json_encode($r2));

    [, , $none] = $guest->req('POST', '/api/place-order.php', order(['delivery_address' => 'Geo None Street 9']));
    ok(!empty($none['success']), 'an order without a pin was refused');

    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $admin = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    [, , , $html] = $admin->req('GET', '/admin/orders.php?search=' . rawurlencode($with['order_id']));
    ok(strpos((string)$html, 'Open pin in Maps') !== false && strpos((string)$html, '15.170044') !== false, 'admin does not get the map link');
    [, , , $html2] = $admin->req('GET', '/admin/orders.php?search=' . rawurlencode($none['order_id']));
    ok(strpos((string)$html2, 'Open pin in Maps') === false, 'a map link shows on an order with no pin');
    $pdo->prepare('DELETE FROM orders WHERE order_id IN (?,?,?)')->execute([$with['order_id'], $bad['order_id'], $none['order_id']]);
});

t('reverse geocode: POST only, real coordinates only, and the browser may use location', function () use ($BASE) {
    $c = (new Client($BASE))->withCsrf();
    [$st] = $c->req('GET', '/api/reverse-geocode.php');
    ok($st === 405, "GET gave HTTP $st");
    [, , $j] = $c->req('POST', '/api/reverse-geocode.php', ['lat' => 500, 'lng' => 5]);
    ok(isset($j['success']) && $j['success'] === false, 'nonsense coordinates were looked up');
    [, $hdr] = $c->req('GET', '/index.php');
    ok(stripos($hdr, 'geolocation=(self)') !== false, 'the page does not allow the browser to share location with the site');
    ok(stripos($hdr, 'geolocation=()') === false, 'location is still blocked');
});

t('shop page: search sits in the sticky header, not in the hero', function () use ($BASE) {
    [, , , $html] = (new Client($BASE))->req('GET', '/index.php');
    $hdrEnd = strpos($html, '</header>');
    $pos = strpos($html, 'id="vegSearch"');
    ok($hdrEnd !== false && $pos !== false && $pos < $hdrEnd, 'the search box is not inside the header');
    ok(substr_count($html, 'id="vegSearch"') === 1, 'there is more than one search box');
});

t('appearance: dark mode is a setting in Account, set before first paint, and the shop header and cart bar are simple', function () use ($BASE) {
    $c = new Client($BASE);
    [, , , $home] = $c->req('GET', '/index.php');
    ok(strpos($home, "getItem('fs_theme')") !== false && strpos($home, 'assets/js/theme.js') !== false, 'the theme is not applied from the head');
    ok(strpos($home, 'id="installBar"') === false && strpos($home, 'id="fsDeliveryText"') === false, 'the shop page still has the install bar or the delivery strip');
    ok(strpos($home, 'js-shop-terms') !== false && strpos($home, 'cart-bar-nudge') !== false, 'the terms line or the slim cart bar is missing');
    [, , , $acc] = $c->req('GET', '/my-account.php');
    ok(strpos($acc, 'data-theme-choice="auto"') !== false && strpos($acc, 'data-theme-choice="light"') !== false && strpos($acc, 'data-theme-choice="dark"') !== false, 'the Appearance choices are missing in Account');
    [$s, , , $js] = $c->req('GET', '/assets/js/theme.js');
    ok($s === 200 && strpos($js, 'prefers-color-scheme') !== false, 'theme.js is not served');
    $css = file_get_contents(__DIR__ . '/../assets/css/fs-premium.css');
    ok(strpos($css, 'html[data-theme="dark"]') !== false && strpos($css, 'color-scheme: dark') !== false, 'the dark theme styles are missing');
    $i18n = file_get_contents(__DIR__ . '/../assets/js/i18n.js');
    ok(strpos($i18n, "'Appearance'") !== false && strpos($i18n, "'Match my phone'") !== false, 'Appearance is not translated');
});

t('location: one shared helper with a fallback and a hard stop; the button always comes back; a stale security token is renewed', function () {
    $cart = file_get_contents(__DIR__ . '/../assets/js/cart.js');
    $page = file_get_contents(__DIR__ . '/../assets/js/cart-page.js');
    $app  = file_get_contents(__DIR__ . '/../assets/js/app.js');
    $boot = file_get_contents(__DIR__ . '/../includes/bootstrap.php');
    ok(strpos($cart, 'window.fsGetPosition = function') !== false && strpos($cart, 'watchPosition') !== false && strpos($cart, 'wait + 12000') !== false, 'the shared location helper (watch, fallback, hard stop) is missing');
    ok(strpos($page, 'window.fsGetPosition(') !== false && strpos($page, '.then(done, done)') !== false, 'the cart button does not use the helper or may stay disabled');
    ok(strpos($page, 'AbortController') !== false, 'the address lookup has no time limit');
    ok(strpos($app, 'window.fsGetPosition(') !== false && strpos($app, 'getCurrentPosition(') === false, 'the shop still asks the browser directly');
    ok(strpos($boot, 'api/csrf.php') !== false && strpos($boot, 'Security check failed') !== false, 'a stale security token is not renewed');
});

t('support form: sends without reloading, clears on success, keeps what was typed on a failure, result sits under the button', function () use ($BASE) {
    $cs = file_get_contents(__DIR__ . '/../customer-support.php');
    $btn = strpos($cs, 'name="submit_feedback"'); $res = strpos($cs, 'id="supportResult"');
    ok($btn !== false && $res !== false && $res > $btn, 'the result area is not after the Send button');
    ok(strpos($cs, "fs_wants_json()") !== false && strpos($cs, 'form.reset()') !== false, 'the form is not sent in the background and cleared');
    $c = new Client($BASE);
    [, , , $page] = $c->req('GET', '/customer-support.php');
    ok(substr_count($page, 'class="info-notice') === 0, 'a message shows before anything was sent');
    $c->withCsrf();
    $form = http_build_query(['submit_feedback' => '1', 'fb_name' => 'A Name', 'fb_email' => '', 'fb_message' => 'keep me']);
    [$s, , $j] = $c->req('POST', '/customer-support.php', $form, ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'], false);
    ok($s === 200 && is_array($j) && $j['success'] === false && $j['message'] !== '', 'a missing field is not answered with a JSON error');
    [, , , $html] = $c->req('POST', '/customer-support.php', $form, ['Content-Type: application/x-www-form-urlencoded'], false);
    ok(strpos($html, 'value="A Name"') !== false && strpos($html, 'keep me</textarea>') !== false, 'what the customer typed is lost after an error');
});

function deliver(Client $admin, string $oid, array $f, ?string $photo = null): array {
    $post = ['order_id' => $oid, 'status' => 'delivered'] + $f;
    if ($photo !== null) $post['proof'] = new CURLFile($photo, 'image/png', 'pay.png');
    return $admin->req('POST', '/api/admin-orders.php?action=status', $post, [], false);
}
t('Confirmed and Processing are one stage: no Processing choice, and older "processing" orders read as Confirmed', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'stage_admin', 'Stage#Test-12345');
    $admin = adminLogin($BASE, 'stage_admin', 'Stage#Test-12345');
    [, , $j] = (new Client($BASE))->withCsrf()->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000098']));
    ok(!empty($j['success']), 'setup order failed');
    $oid = $j['order_id'];
    $pdo->prepare("UPDATE orders SET status='processing' WHERE order_id=?")->execute([$oid]);
    [, , , $html] = $admin->req('GET', '/admin/orders.php?search=' . $oid);
    ok(stripos($html, 'value="processing"') === false && stripos($html, '>Processing<') === false, 'the admin page still offers or shows Processing');
    ok(strpos($html, 'data-status="confirmed"') !== false, 'an older processing order is not treated as confirmed on the admin page');
    [, , , $f] = $admin->req('GET', '/admin/orders.php?status=confirmed&search=' . $oid);
    ok(strpos($f, $oid) !== false, 'the Confirmed filter does not include older processing orders');
    [, , $r] = $admin->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid, 'status' => 'processing']);
    ok(is_array($r) && empty($r['success']), 'the status API still accepts Processing');
    [, , , $tr] = (new Client($BASE))->req('GET', '/track-order.php?order_id=' . $oid . '&phone=9000000098');
    ok(strpos($tr, 'Confirmed') !== false && stripos($tr, 'Processing') === false, 'Track Order still shows a Processing step');
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['stage_admin']);
});
t('delivery is confirmed with how the customer paid: cash, or UPI with a transaction ID or a photo', function () use ($BASE, $pdo, $PNG) {
    ensureAdmin($pdo, 'deliv_admin', 'Deliv#Test-12345');
    $admin = adminLogin($BASE, 'deliv_admin', 'Deliv#Test-12345');
    $place = function () use ($BASE) { [, , $j] = (new Client($BASE))->withCsrf()->req('POST', '/api/place-order.php', order()); ok(!empty($j['success']), 'setup order failed'); return $j['order_id']; };
    $status = function (string $oid) use ($pdo) { $q = $pdo->prepare('SELECT * FROM orders WHERE order_id=?'); $q->execute([$oid]); return $q->fetch(); };
    $png = tempnam(sys_get_temp_dir(), 'fspng'); file_put_contents($png, $PNG);
    $txt = tempnam(sys_get_temp_dir(), 'fstxt'); file_put_contents($txt, '<?php echo 1;');

    $o1 = $place();
    foreach ([['no mode', []], ['bad mode', ['pay_mode' => 'card']], ['UPI with nothing', ['pay_mode' => 'upi']], ['UPI with a short ID', ['pay_mode' => 'upi', 'pay_ref' => 'ab']], ['UPI with a script ID', ['pay_mode' => 'upi', 'pay_ref' => '<script>alert(1)</script>']]] as [$what, $f]) {
        [, , $j] = deliver($admin, $o1, $f);
        ok(is_array($j) && empty($j['success']) && $status($o1)['status'] === 'pending', "$what: the order was marked delivered");
    }
    [, , $j] = deliver($admin, $o1, ['pay_mode' => 'upi'], $txt);
    ok(is_array($j) && empty($j['success']) && $status($o1)['status'] === 'pending', 'a file that is not a picture was accepted as payment proof');
    // the old way of marking delivered, without payment details, is closed
    [, , $j] = $admin->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $o1, 'status' => 'delivered']);
    ok(is_array($j) && empty($j['success']) && $status($o1)['status'] === 'pending', 'a JSON "delivered" without payment details worked');
    [, , $j] = $admin->req('POST', '/api/admin-orders.php?action=update', ['order_id' => $o1, 'status' => 'delivered', 'items_array' => [], 'items' => '', 'subtotal' => 1, 'total' => 1]);
    ok($status($o1)['status'] !== 'delivered', 'the edit action can still mark an order delivered');

    [, , $j] = deliver($admin, $o1, ['pay_mode' => 'cash', 'pay_ref' => 'ignored123456']);
    $r = $status($o1);
    ok(!empty($j['success']) && $r['status'] === 'delivered' && $r['pay_mode'] === 'cash' && $r['pay_ref'] === null && $r['paid_by'] === 'deliv_admin' && $r['paid_at'] !== null, 'cash delivery not recorded: ' . json_encode($j));
    [, , $j] = deliver($admin, $o1, ['pay_mode' => 'cash']);
    ok(empty($j['success']), 'an order was delivered twice');

    $o2 = $place();
    [, , $j] = deliver($admin, $o2, ['pay_mode' => 'upi', 'pay_ref' => '412345678901']);
    $r = $status($o2);
    ok(!empty($j['success']) && $r['pay_mode'] === 'upi' && $r['pay_ref'] === '412345678901' && $r['pay_proof'] === null, 'UPI with a transaction ID not recorded: ' . json_encode($j));

    $o3 = $place();
    [, , $j] = deliver($admin, $o3, ['pay_mode' => 'upi'], $png);
    $r = $status($o3);
    ok(!empty($j['success']) && $r['pay_mode'] === 'upi' && preg_match('/^[a-f0-9]{16}\.(png|jpg|webp)$/', (string)$r['pay_proof']) === 1, 'UPI with a photo not recorded: ' . json_encode($j));
    // the photo is for admins only
    [$s, $h, , $body] = $admin->req('GET', '/admin/proof.php?f=' . $r['pay_proof']);
    ok($s === 200 && stripos($h, 'image/') !== false && stripos($h, 'no-store') !== false && strlen($body) > 20, "the admin could not open the payment photo (HTTP $s)");
    [$s] = (new Client($BASE))->req('GET', '/admin/proof.php?f=' . $r['pay_proof']);
    ok($s === 403, "the payment photo opened without an admin sign-in (HTTP $s)");
    [$s] = $admin->req('GET', '/admin/proof.php?f=' . rawurlencode('../../includes/config.php'));
    ok($s === 404, "a path in the photo name was not refused (HTTP $s)");

    // the page shows the choice to the delivery person
    [, , , $html] = $admin->req('GET', '/admin/orders.php?search=' . $o1);
    ok(strpos($html, 'Paid in cash') !== false || strpos($html, 'Cash</') !== false, 'the paid-in-cash record is not shown on the order card');
    $o4 = $place();
    [, , , $html] = $admin->req('GET', '/admin/orders.php?search=' . $o4);
    ok(strpos($html, 'class="deliver-panel"') !== false && strpos($html, 'UPI transaction ID') !== false, 'the Cash / UPI panel is missing from an open order');

    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['deliv_admin']);
    unlink($png); unlink($txt);
});
t('invoice: only after delivery. The owner and a guest with the right phone get a PDF; strangers and wrong phones get none', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'inv_admin', 'Inv#Test-12345');
    $admin = adminLogin($BASE, 'inv_admin', 'Inv#Test-12345');
    $idA = publicUser($pdo, 'inv_a@example.test', 'Invoice#Pass1'); $idB = publicUser($pdo, 'inv_b@example.test', 'Invoice#Pass1');
    $login = function (string $email) use ($BASE) {
        $c = (new Client($BASE))->withCsrf();
        $c->req('POST', '/api/public-auth.php', http_build_query(['action' => 'public_login', 'email' => $email, 'password' => 'Invoice#Pass1']), ['Content-Type: application/x-www-form-urlencoded'], false);
        return $c;
    };
    $a = $login('inv_a@example.test'); $b = $login('inv_b@example.test');
    [, , $j] = $a->req('POST', '/api/place-order.php', order());
    ok(!empty($j['success']), 'setup order failed: ' . json_encode($j));
    $oid = $j['order_id'];
    $phone = (string)$pdo->query("SELECT contact FROM orders WHERE order_id=" . $pdo->quote($oid))->fetchColumn();
    $g = (new Client($BASE))->withCsrf();
    $post = fn(Client $c, array $f) => $c->req('POST', '/invoice.php', http_build_query($f), ['Content-Type: application/x-www-form-urlencoded'], false);

    [$s0] = $a->req('GET', '/invoice.php?order=' . $oid);
    [$s0g] = $post($g, ['order_id' => $oid, 'phone' => $phone]);
    ok($s0 === 404 && $s0g === 404, "an order that is not delivered yet has an invoice (owner $s0, guest $s0g)");

    [, , $d] = deliver($admin, $oid, ['pay_mode' => 'upi', 'pay_ref' => 'UTR1234567890']);
    ok(!empty($d['success']), 'could not mark the order delivered: ' . json_encode($d));

    [$s, $h, , $body] = $a->req('GET', '/invoice.php?order=' . $oid);
    ok($s === 200 && stripos($h, 'Content-Type: application/pdf') !== false, "the owner did not get a PDF (HTTP $s)");
    ok(substr($body, 0, 5) === '%PDF-' && strpos($body, '%%EOF') !== false && strlen($body) > 5000, 'the response is not a complete PDF');
    ok(preg_match('/Content-Disposition: attachment; filename="FreshSupply-INV-[A-Za-z0-9]+\.pdf"/i', $h) === 1, 'the download has no safe file name');
    ok(stripos($h, 'no-store') !== false, 'an invoice may be cached');

    [$sb] = $b->req('GET', '/invoice.php?order=' . $oid);
    ok($sb === 404, "another customer got HTTP $sb for someone else's invoice");
    [$sn] = (new Client($BASE))->req('GET', '/invoice.php?order=' . $oid);
    ok($sn === 302, "a visitor who is not signed in got HTTP $sn instead of the login page");

    [$s1, , , $b1] = $post($g, ['order_id' => $oid, 'phone' => $phone]);
    ok($s1 === 200 && substr($b1, 0, 5) === '%PDF-', "a guest with the right phone did not get the invoice (HTTP $s1)");
    [$s2] = $post($g, ['order_id' => $oid, 'phone' => '9111111111']);
    ok($s2 === 404, "a wrong phone got HTTP $s2");
    [$s3] = (new Client($BASE))->req('POST', '/invoice.php', http_build_query(['order_id' => $oid, 'phone' => $phone]), ['Content-Type: application/x-www-form-urlencoded'], false);
    ok($s3 === 403, "a guest post without the security token got HTTP $s3");

    // an admin can open any delivered order's invoice, and the card shows the button
    [$sa, $ha, , $ba] = $admin->req('GET', '/invoice.php?order=' . $oid);
    ok($sa === 200 && substr($ba, 0, 5) === '%PDF-' && stripos($ha, 'application/pdf') !== false, "an admin could not open the invoice (HTTP $sa)");
    [, , , $ah] = $admin->req('GET', '/admin/orders.php?search=' . $oid);
    ok(strpos($ah, 'class="btn-inv-order"') !== false && strpos($ah, 'invoice.php?order=' . $oid) !== false, 'the admin order card has no Download invoice button');
    [, , $d2] = $a->req('POST', '/api/place-order.php', order());
    [$sp, , , ] = $admin->req('GET', '/invoice.php?order=' . $d2['order_id']);
    [, , , $ah2] = $admin->req('GET', '/admin/orders.php?search=' . $d2['order_id']);
    ok($sp === 404 && strpos($ah2, 'class="btn-inv-order"') === false, 'an order that is not delivered has an invoice or an invoice button in admin');

    // a cancelled order has none either
    $pdo->prepare("UPDATE orders SET status='cancelled' WHERE order_id=?")->execute([$oid]);
    [$sc] = $a->req('GET', '/invoice.php?order=' . $oid);
    [$sg] = $post($g, ['order_id' => $oid, 'phone' => $phone]);
    ok($sc === 404 && $sg === 404, "a cancelled order has an invoice (owner $sc, guest $sg)");
    foreach (['inv_a@example.test', 'inv_b@example.test'] as $e) $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute([$e]);
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['inv_admin']);
});
t('invoice: amounts in words, quantities and numbers are right, and the PDF holds the pieces an invoice needs', function () use ($BASE) {
    $inc = BASEPATH_T . '/includes/invoice.php';
    $php = "<?php chdir(" . var_export(BASEPATH_T, true) . "); require 'includes/bootstrap.php'; require_once BASEPATH . '/includes/db.php'; require_once BASEPATH . '/includes/store.php'; require " . var_export($inc, true) . ";"
         . "echo json_encode([fs_invoice_words(159), fs_invoice_words(312.75), fs_invoice_words(100000), fs_invoice_words(2273.5), fs_invoice_words(0.5), fs_invoice_words(12345678),"
         . " fs_invoice_qty(0.25, 'Kg'), fs_invoice_qty(2, 'Kg'), fs_invoice_qty(1.5, 'Kg'), fs_invoice_qty(3, 'Piece'), fs_invoice_qty(2, 'Bunch'),"
         . " fs_invoice_money(1234.5), fs_invoice_number('ORD-6D2AFECC'), fs_invoice_filename('ORD-6D2AFECC'),"
         . " fs_invoice_allowed(['status'=>'cancelled']), fs_invoice_allowed(['status'=>'pending']), fs_invoice_allowed(['status'=>'delivered'])], JSON_UNESCAPED_UNICODE);"
         . "\$d = fs_invoice_data(['order_id'=>'ORD-TEST0001','hotel_name'=>'A','contact'=>'9','delivery_date'=>'2026-12-19','delivery_address'=>'x','items'=>json_encode([['name'=>'Tomato','qty'=>3,'unit'=>'Kg','price'=>40],['name'=>'Cabbage','qty'=>2,'unit'=>'Piece','price'=>20]]),'subtotal'=>160,'transport'=>39,'total'=>199,'instructions'=>\"ring twice\",'pay_mode'=>'upi','pay_ref'=>'UTR998877665544','paid_at'=>'2026-12-19 10:00:00','status'=>'delivered','created_at'=>'2026-12-18 10:30:54']);"
         . "echo \"\\n\", json_encode([\$d['rows'][0]['amount'], \$d['rows'][1]['rate'], \$d['method'], \$d['pay_ref'], \$d['note'], \$d['invoice_no']]);"
         . "\$pdf = fs_invoice_pdf(\$d); echo \"\\n\", substr(\$pdf, 0, 5), ' ', strlen(\$pdf) > 5000 ? 'big' : 'small', ' ', substr_count(\$pdf, '/Type /Page' . \"\\n\") + substr_count(\$pdf, '/Type /Page '), ' ', strpos(\$pdf, 'Invoice INV-TEST0001') !== false || strpos(\$pdf, 'FEFF') !== false ? 'titled' : 'untitled';";
    $f = tempnam(sys_get_temp_dir(), 'fsinv') . '.php'; file_put_contents($f, $php);
    $out = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($f) . ' 2>&1'); @unlink($f);
    $lines = explode("\n", trim($out));
    $a = json_decode($lines[0] ?? '', true);
    ok(is_array($a), 'the invoice code did not run: ' . substr($out, 0, 300));
    ok($a[0] === 'Rupees One Hundred Fifty-Nine Only' && $a[1] === 'Rupees Three Hundred Twelve and Seventy-Five Paise Only' && $a[2] === 'Rupees One Lakh Only', 'amount in words is wrong: ' . json_encode(array_slice($a, 0, 3)));
    ok($a[3] === 'Rupees Two Thousand Two Hundred Seventy-Three and Fifty Paise Only' && $a[4] === 'Rupees Zero and Fifty Paise Only' && $a[5] === 'Rupees One Crore Twenty-Three Lakh Forty-Five Thousand Six Hundred Seventy-Eight Only', 'amount in words is wrong: ' . json_encode(array_slice($a, 3, 3)));
    ok(array_slice($a, 6, 5) === ['250 g', '2 kg', '1.5 kg', '3 pc', '2 bunch'], 'quantity text is wrong: ' . json_encode(array_slice($a, 6, 5)));
    ok($a[11] === "\u{20B9}1,234.50" && $a[12] === 'INV-6D2AFECC' && $a[13] === 'FreshSupply-INV-6D2AFECC.pdf', 'money, invoice number or file name is wrong');
    ok($a[14] === false && $a[15] === false && $a[16] === true, 'only delivered orders may get an invoice');
    $d = json_decode($lines[1] ?? '', true);
    ok($d === [120, "\u{20B9}20.00 / pc", 'upi', 'UTR998877665544', 'ring twice', 'INV-TEST0001'], 'invoice data is wrong: ' . ($lines[1] ?? ''));
    ok(preg_match('/^%PDF- big [1-9]/', $lines[2] ?? '') === 1, 'the PDF is not built: ' . ($lines[2] ?? ''));
    ok(is_file(BASEPATH_T . '/vendor/tecnickcom/tcpdf/LICENSE.TXT') && is_file(BASEPATH_T . '/vendor/tecnickcom/tcpdf/README-FRESHSUPPLY.md'), 'the bundled PDF library has no licence or origin note');
});
t('invoice: the buttons are there and the settings can hold the business details', function () use ($BASE) {
    $js = file_get_contents(BASEPATH_T . '/assets/js/dashboard.js');
    ok(strpos($js, 'invoice.php?order=') !== false && strpos($js, 'Download invoice') !== false && strpos($js, "order.status !== 'delivered' ? ''") !== false, 'My Orders has no invoice button (or shows it before delivery)');
    $tr = file_get_contents(BASEPATH_T . '/track-order.php');
    ok(strpos($tr, 'action="invoice.php"') !== false && strpos($tr, "$status === 'delivered'") !== false, 'Track Order has no guest invoice button (or shows it before delivery)');
    $st = file_get_contents(BASEPATH_T . '/admin/settings.php');
    foreach (['invoice_business_name', 'invoice_business_address', 'invoice_email', 'invoice_gstin', 'invoice_fssai', 'invoice_note'] as $k) ok(strpos($st, "setting[$k]") !== false, "Admin Settings has no $k box");
    $i18n = file_get_contents(BASEPATH_T . '/assets/js/i18n.js');
    ok(strpos($i18n, "'Download invoice'") !== false && strpos($i18n, "'Download invoice (PDF)'") !== false, 'the invoice buttons are not translated');
});

echo "\nQuantity picker and live price\n";
t('quantity picker: the page rounds a line exactly like the server, and every card uses the product data', function () use ($BASE) {
    $cart = file_get_contents(__DIR__ . '/../assets/js/cart.js');
    ok(preg_match('/function fsLineTotal\(.*?\r?\n}\r?\n/s', $cart, $m) === 1, 'fsLineTotal is missing from cart.js');
    $prices = [7.5, 8.75, 33.33, 8.35, 17.45, 0.1, 29.99, 40, 30, 35, 12.5, 18.18];
    $qtys   = [0.25, 0.5, 0.75, 1, 1.5, 2, 3, 10];
    $js = $m[0] . "\nconst out = [];\nfor (const p of " . json_encode($prices) . ") for (const q of " . json_encode($qtys) . ") out.push(fsLineTotal(p, q));\nconsole.log(JSON.stringify(out));\n";
    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fs_line_' . bin2hex(random_bytes(4)) . '.js';
    file_put_contents($tmp, $js);
    $node = trim((string)@shell_exec('node -e "console.log(1)" 2>&1')) === '1';
    if ($node) {
        $got = json_decode((string)shell_exec('node ' . escapeshellarg($tmp)), true);
        $want = [];
        foreach ($prices as $p) foreach ($qtys as $q) $want[] = round($p * $q, 2);
        $bad = [];
        foreach ($want as $i => $w) if (!is_array($got) || abs($got[$i] - $w) > 1e-9) $bad[] = "#$i want $w got " . ($got[$i] ?? 'none');
        @unlink($tmp);
        ok(!$bad, 'the page and the server round differently: ' . implode('; ', array_slice($bad, 0, 5)));
    } else { @unlink($tmp); }

    $app = file_get_contents(__DIR__ . '/../assets/js/app.js');
    ok(strpos($app, 'QUICK_WEIGHTS = [0.25, 0.5, 1]') !== false && strpos($app, 'function pickWeight') !== false && strpos($app, 'function nextPack') !== false, 'the pack-size picker is missing');
    ok(strpos($app, 'veg-chip') === false && strpos($app, 'Sold per') === false, 'the weight chips or the "Sold per" note are back on the cards');
    ok(strpos($app, 'function pickStep') === false && strpos($app, 'pick-step') === false, 'piece items still have a quantity chooser before ADD');
    ok(strpos($app, 'fsLineTotal(unitPrice, qty)') !== false, 'the card price is not calculated from the product price');
    ok(!preg_match('/₹\s*\d/u', substr($app, strpos($app, 'function priceHtml'), 1400)), 'a price is typed into the card code');
    ok(substr_count($app, '${pickHtml(veg)}') === 2, 'phone and desktop cards do not both show the pack pill on the photo');
});

t('the location pin never writes the address, and the grid is 3 columns on phones, then 3/4/5', function () use ($BASE) {
    $js = file_get_contents(__DIR__ . '/../assets/js/cart-page.js');
    $pin = substr($js, strpos($js, 'async function pinAt'), strpos($js, 'function useCurrentLocation') - strpos($js, 'async function pinAt'));
    ok(strpos($js, 'fillAddressFromLocation') === false && strpos($pin, 'Address') === false && strpos($pin, '.value') === false, 'the pin still writes into the address');
    ok(strpos(file_get_contents(__DIR__ . '/../api/reverse-geocode.php'), 'https://') === false, 'the coordinates are still sent to another service');
    [, , $j] = (new Client($BASE))->withCsrf()->req('POST', '/api/reverse-geocode.php', ['lat' => 15.1610, 'lng' => 77.3818]);
    ok(!empty($j['success']) && $j['area'] === 'Tilak Nagar' && !isset($j['address']), 'the pin does not suggest the listed area only: ' . json_encode($j));
    [, , , $cart] = (new Client($BASE))->req('GET', '/cart.php');
    ok(preg_match('/id="guestAddress"[^>]*><\/textarea>/', $cart) === 1, 'the address box does not start empty');
    ok(strpos($cart, 'id="deliveryArea"') < strpos($cart, 'id="guestAddress"') && strpos($cart, 'id="guestAddress"') < strpos($cart, 'id="locBtn"'), 'the order is not area, address, then Fetch location');
    $css = file_get_contents(__DIR__ . '/../assets/css/fs-premium.css');
    $tail = substr($css, strrpos($css, 'Mobile-first card grid'));
    ok(preg_match('/\.veggie-list \{ grid-template-columns: repeat\(3,/', $tail) === 1 && preg_match('/max-width: 339px\) \{ \.veggie-list \{ grid-template-columns: repeat\(2,/', $tail) === 1, 'phones are not 3 columns (2 on the very smallest)');
    ok(preg_match('/veggieListDesktop[^}]*repeat\(3,/', $tail) === 1 && preg_match('/min-width: 992px\)[^}]*repeat\(4,/', $tail) === 1 && preg_match('/min-width: 1200px\)[^}]*repeat\(5,/', $tail) === 1, 'tablet/desktop columns are not 3, 4 and 5');
    $app = file_get_contents(__DIR__ . '/../assets/js/app.js');
    ok(strpos($app, 'is-remove') !== false && strpos($app, 'function atMinStep') !== false, 'the remove (bin) state is missing');
});

echo "\nProduct photo weight\n";
t('product photos are small enough for a phone card, and big uploads get shrunk', function () {
    foreach (glob(BASEPATH_T . '/assets/images/vegetables/*.jpg') as $f) {
        ok(filesize($f) <= 80 * 1024, basename($f) . ' is ' . round(filesize($f) / 1024) . ' KB: too heavy for a card that shows it about 110 px wide');
        $d = getimagesize($f);
        ok(max($d[0], $d[1]) <= 800, basename($f) . ' is ' . $d[0] . 'x' . $d[1] . ' pixels');
    }
    $lib = file_get_contents(BASEPATH_T . '/includes/veg_photos.php');
    ok(strpos($lib, 'function fs_photo_shrink') !== false && strpos($lib, 'exif_read_data') !== false, 'the upload shrinker (with EXIF rotation) is missing');
    ok(strpos(file_get_contents(BASEPATH_T . '/api/vegetables.php'), 'fs_photo_shrink(') !== false, 'uploads are not shrunk');
    require_once BASEPATH_T . '/includes/veg_photos.php';
    $junk = 'not a picture';
    ok(fs_photo_shrink($junk, 'jpg') === [$junk, 'jpg'], 'a bad file must come back unchanged');
    if (function_exists('imagecreatetruecolor') && function_exists('imagejpeg')) {
        $im = imagecreatetruecolor(1600, 1200);
        for ($i = 0; $i < 400; $i++) imagefilledellipse($im, mt_rand(0, 1600), mt_rand(0, 1200), mt_rand(20, 200), mt_rand(20, 200), imagecolorallocate($im, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        ob_start(); imagejpeg($im, null, 95); $big = ob_get_clean();
        [$small, $ext] = fs_photo_shrink($big, 'jpg');
        $i2 = getimagesizefromstring($small);
        ok($ext === 'jpg' && max($i2[0], $i2[1]) <= 600 && strlen($small) < strlen($big), 'a 1600 px upload was not shrunk to 600 px');
        ok(abs($i2[0] / $i2[1] - 4 / 3) < 0.02, 'the shrunk picture changed shape');
    }
});

echo "\nOffer strip, app intro and loading cards\n";
require_once BASEPATH_T . '/includes/db.php'; require_once BASEPATH_T . '/includes/offers.php'; fs_ensure_offers_table();
t('offers page: full admins only, validates input, and needs the security token', function () use ($BASE, $pdo) {
    [$s, $hdr] = (new Client($BASE))->req('GET', '/admin/offers.php');
    ok($s === 302 && stripos($hdr, 'login.php') !== false, "signed-out visitor got HTTP $s");
    ensureAdmin($pdo, 'sectest_off', 'Sec#Off-12345');
    $pdo->prepare("UPDATE admins SET role='order_manager' WHERE username=?")->execute(['sectest_off']);
    $m = adminLogin($BASE, 'sectest_off', 'Sec#Off-12345');
    [$s2] = $m->req('GET', '/admin/offers.php');
    ok($s2 === 403, "order manager got HTTP $s2");
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['sectest_off']);
    [$s3] = (new Client($BASE))->req('POST', '/admin/offers.php', http_build_query(['do' => 'add', 'title' => 'x']), ['Content-Type: application/x-www-form-urlencoded'], false);
    ok($s3 === 403 || $s3 === 302, "signed-out POST got HTTP $s3");
});
t('offers: an added offer shows on the shop page, switching it off or deleting it removes it, bad input is refused', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $pdo->exec('DELETE FROM offers');
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    $post = fn(array $f) => $a->req('POST', '/admin/offers.php', http_build_query($f), ['Content-Type: application/x-www-form-urlencoded'], false);
    $post(['do' => 'add', 'title' => 'Sweet corn', 'price' => '12', 'unit' => 'pc']);
    $post(['do' => 'add', 'title' => 'Bad price', 'price' => '-5', 'unit' => 'pc']);
    $post(['do' => 'add', 'title' => 'Past day', 'price' => '5', 'unit' => 'kg', 'ends_on' => '2020-01-01']);
    $post(['do' => 'add', 'title' => '<script>alert(1)</script>', 'unit' => 'pc']);
    ok((int)$pdo->query('SELECT COUNT(*) FROM offers')->fetchColumn() === 2, 'bad price or past day was accepted, or a good offer was refused');
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, 'id="fsOffers"') !== false && strpos($home, 'Sweet corn') !== false && strpos($home, '12/pc') !== false, 'the offer is not on the shop page');
    ok(strpos($home, '<script>alert(1)</script>') === false && strpos($home, '&lt;script&gt;alert(1)') !== false, 'an offer title was not escaped');
    ok(strpos($home, 'id="fsOffersClose"') !== false, 'the strip has no close button');
    $id = (int)$pdo->query("SELECT id FROM offers WHERE title='Sweet corn'")->fetchColumn();
    $post(['do' => 'toggle', 'id' => $id]);
    [, , , $off] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($off, 'Sweet corn') === false, 'a switched-off offer is still shown');
    $post(['do' => 'delete', 'id' => $id]);
    ok((int)$pdo->query("SELECT COUNT(*) FROM offers WHERE id=$id")->fetchColumn() === 0, 'delete did not remove the offer');
    $pdo->exec('DELETE FROM offers');
    [, , , $none] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($none, 'id="fsOffers"') === false, 'the strip shows with no offers');
});
t('offers: an offer past its last day is not shown; the strip slides only when asked and respects reduced motion', function () use ($BASE, $pdo) {
    $pdo->exec('DELETE FROM offers');
    $pdo->prepare('INSERT INTO offers (title, price, unit, ends_on) VALUES (?,?,?,?)')->execute(['Old offer', 5, 'kg', date('Y-m-d', strtotime('-1 day'))]);
    $pdo->prepare('INSERT INTO offers (title, price, unit, ends_on) VALUES (?,?,?,?)')->execute(['Last day offer', 5, 'kg', date('Y-m-d')]);
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, 'Old offer') === false, 'an ended offer is shown');
    ok(strpos($home, 'Last day offer') !== false, 'an offer is hidden on its last day');
    $pdo->exec('DELETE FROM offers');
    $js = file_get_contents(BASEPATH_T . '/assets/js/offers.js');
    ok(strpos($js, 'prefers-reduced-motion') !== false && strpos($js, 'visibilitychange') !== false && strpos($js, 'IntersectionObserver') !== false, 'the slider does not pause when hidden or for reduced motion');
    ok(strpos($js, 'fs_offers_closed') !== false, 'closing the strip is not remembered');
});
t('app intro: only in the installed app, once per launch, skipped for reduced motion, and never blocks the page', function () {
    $l = file_get_contents(BASEPATH_T . '/components/layout.php');
    ok(strpos($l, '@media (display-mode: standalone)') !== false, 'the intro is not limited to the installed app');
    ok(strpos($l, "sessionStorage.getItem('fs_splash')") !== false && strpos($l, 'prefers-reduced-motion') !== false, 'the intro can replay or ignores reduced motion');
    ok(strpos($l, '}, 2500);') !== false && strpos($l, "'fs:ready'") !== false && strpos($l, "'animationstart'") !== false, 'the intro has no time limit, does not follow the catalogue, or is not timed from its first frame');
    ok(strpos($l, 'Skip the market rush') !== false, 'the tagline is missing from the intro');
    ok(strpos(file_get_contents(BASEPATH_T . '/assets/js/app.js'), "dispatchEvent(new Event('fs:ready'))") !== false, 'the shop does not announce that the catalogue is ready');
});
t('loading cards ship with the page and match the three-column grid', function () use ($BASE) {
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(substr_count($home, 'class="fs-sk"') === 19, 'expected 9 phone and 10 desktop placeholder cards, found ' . substr_count($home, 'class="fs-sk"'));
    ok(strpos($home, 'Loading catalogue') !== false, 'screen readers get no loading message');
    $css = file_get_contents(BASEPATH_T . '/assets/css/fs-premium.css');
    ok(strpos($css, '.fs-sk::after') !== false && strpos($css, 'prefers-reduced-motion') !== false, 'no shimmer, or it ignores reduced motion');
});


echo "\nUnfinished carts, retry, offline banner, orders filters\n";
require_once BASEPATH_T . '/includes/saved_carts.php'; fs_ensure_saved_carts_table();
t('saved cart: guests are not tracked; a signed-in cart is stored with the shop\'s own names and prices; bad lines are dropped; an empty cart is forgotten', function () use ($BASE, $pdo, $tomato) {
    [, , $g] = (new Client($BASE))->withCsrf()->req('POST', '/api/saved-cart.php', ['items' => [['id' => $tomato['veg_id'], 'qty' => 1]]]);
    ok(is_array($g) && empty($g['success']), 'a guest cart was stored');
    $uid = publicUser($pdo, 'cart_sync@example.test', 'Cart#Sync-1234');
    $c = pubLoginClient($BASE, 'cart_sync@example.test', 'Cart#Sync-1234');
    [, , $j] = $c->req('POST', '/api/saved-cart.php', ['items' => [
        ['id' => $tomato['veg_id'], 'qty' => 2, 'price' => 0.01, 'name' => 'Free'],
        ['id' => 'no-such-veg', 'qty' => 1],
        ['id' => $tomato['veg_id'], 'qty' => -3],
    ]]);
    ok(!empty($j['success']), 'signed-in cart was refused: ' . json_encode($j));
    $row = $pdo->prepare('SELECT items, item_count, subtotal FROM saved_carts WHERE user_id=?'); $row->execute([$uid]); $r = $row->fetch();
    $lines = json_decode((string)($r['items'] ?? '[]'), true);
    ok($r && (int)$r['item_count'] === 1 && $lines[0]['name'] === 'Tomato' && near((float)$lines[0]['price'], (float)$tomato['price']), 'cart not stored with the shop\'s own name and price');
    ok(near((float)$r['subtotal'], round((float)$tomato['price'] * 2, 2)), 'subtotal is not priced by the server');
    $c->req('POST', '/api/saved-cart.php', ['items' => []]);
    $row->execute([$uid]);
    ok(!$row->fetch(), 'an emptied cart is still kept');
    $pdo->prepare('DELETE FROM public_users WHERE id=?')->execute([$uid]);
});
t('saved cart: placing an order removes it, and the unfinished-carts page is for admins only and lists it with a WhatsApp message', function () use ($BASE, $pdo, $tomato) {
    [$s0, $h0] = (new Client($BASE))->req('GET', '/admin/carts.php');
    ok($s0 === 302 && stripos($h0, 'login.php') !== false, "signed-out visitor got HTTP $s0");
    $uid = publicUser($pdo, 'cart_list@example.test', 'Cart#List-1234');
    $c = pubLoginClient($BASE, 'cart_list@example.test', 'Cart#List-1234');
    $c->req('POST', '/api/saved-cart.php', ['items' => [['id' => $tomato['veg_id'], 'qty' => 1]]]);
    $pdo->prepare('UPDATE saved_carts SET updated_at = NOW() - INTERVAL 2 HOUR WHERE user_id=?')->execute([$uid]);
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    [$s1, , , $page] = $a->req('GET', '/admin/carts.php');
    ok($s1 === 200 && strpos($page, 'https://wa.me/') !== false && strpos($page, 'Tomato') !== false, 'the cart is not listed with a WhatsApp link');
    $c->req('POST', '/api/place-order.php', order(['customer_name' => 'Cart List']));
    $left = $pdo->prepare('SELECT COUNT(*) FROM saved_carts WHERE user_id=?'); $left->execute([$uid]);
    ok((int)$left->fetchColumn() === 0, 'a saved cart survived placing the order');
    $pdo->prepare('DELETE FROM public_users WHERE id=?')->execute([$uid]);
});
t('sheet: every order is sent as one full row (address, status, payment, map pin), safe against formulas, and a status change reaches it', function () {
    require_once BASEPATH_T . '/includes/order_events.php';
    $p = fs_sheet_payload([
        'order_id' => 'ORD-TEST0001', 'hotel_id' => 'PUB9', 'hotel_name' => '=HYPERLINK("http://x")', 'contact' => '9550000000',
        'delivery_date' => '2030-01-02', 'items_text' => 'Tomato - 2kg', 'subtotal' => '80.00', 'transport' => '20.00', 'total' => '100.00',
        'instructions' => "[Payment: Razorpay | Ref: pay_ABC123 | Order: order_X]\n\nring twice", 'delivery_address' => 'Flat 4, Rajendra Nagar',
        'status' => 'confirmed', 'created_at' => '2030-01-01 10:00:00', 'geo_lat' => '17.3216', 'geo_lng' => '78.4012',
    ], 'status');
    ok($p['address'] === 'Flat 4, Rajendra Nagar' && $p['status'] === 'confirmed', 'the address or the status is missing from the sheet row');
    ok($p['payment_method'] === 'razorpay' && $p['payment_id'] === 'pay_ABC123' && $p['instructions'] === 'ring twice', 'the payment is not in its own columns, or the note still carries it');
    ok(strpos($p['map_link'], 'q=17.3216,78.4012') !== false, 'no map link for the pin');
    ok($p['hotel_name'][0] === "'" && $p['total'] === 100.0 && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $p['placed_at']) === 1, 'a formula was not made literal, or the money is not a number');
    // the database clock is UTC on the live server: 10:30 there is 4:00 pm in India; a database already on India time changes nothing
    ok(date_default_timezone_get() === 'Asia/Kolkata', 'the site is not on India time, so the check below would mean something else');
    ok(fs_local_time('2026-12-18 10:30:54', 0) === '2026-12-18 16:00:54', 'a UTC database time is not shown as India time');
    ok(fs_local_time('2026-12-18 10:30:54', 19800) === '2026-12-18 10:30:54', 'a time already in India time was shifted');
    ok(fs_local_time('') === '', 'an empty time became a date');
    $cod = fs_sheet_payload(['order_id' => 'X', 'instructions' => 'plain', 'status' => 'pending'], 'new');
    ok($cod['payment_method'] === 'cod' && $cod['map_link'] === '', 'cash on delivery or a missing pin is reported wrongly');
    $ao = file_get_contents(BASEPATH_T . '/api/admin-orders.php');
    ok(strpos($ao, "fs_push_order(\$orderId, 'status')") !== false && strpos($ao, "fs_push_order(\$orderId, 'update')") !== false, 'a status change or an edit does not reach the sheet');
    foreach (['api/place-order.php', 'api/admin-orders.php', 'api/orders.php', 'customer-support.php'] as $f) {
        ok(strpos(file_get_contents(BASEPATH_T . '/' . $f), 'function pushToSheets') === false && strpos(file_get_contents(BASEPATH_T . '/' . $f), 'function pushToFeedbackSheets') === false, $f . ' still has its own sheet code');
    }
    $cs = file_get_contents(BASEPATH_T . '/customer-support.php');
    ok(strpos($cs, 'fs_push_message') !== false, 'the contact form does not go to its own Messages tab');
    $gs = file_get_contents(BASEPATH_T . '/docs/apps-script.gs');
    ok(strpos($gs, 'createTextFinder') !== false && strpos($gs, "'Messages'") !== false && strpos($gs, "'Orders'") !== false && strpos($gs, 'Number(d.total)') !== false, 'the sheet script does not update by order id, keep messages apart, or store numbers');
});
t('owner email: sent for a new order and a customer cancellation; recipients come from Admin > Settings and are cleaned', function () use ($pdo) {
    require_once BASEPATH_T . '/includes/order_events.php';
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_settings (setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT NULL) ENGINE=InnoDB");
    $pdo->prepare("INSERT INTO admin_settings (setting_key, setting_value) VALUES ('order_notify_email', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
        ->execute(["a@example.test, not-an-email;A@example.test\nb@example.test"]);
    $r = fs_order_notify_recipients();
    $pdo->exec("DELETE FROM admin_settings WHERE setting_key = 'order_notify_email'");
    ok($r === ['a@example.test', 'b@example.test'], 'recipients were not split, checked and de-duplicated: ' . json_encode($r));
    $po = file_get_contents(BASEPATH_T . '/api/place-order.php');
    ok(strpos($po, "fs_notify_owners(\$orderId, 'new')") !== false && strpos($po, 'fs_after_response') !== false, 'a new order does not email the owners after the reply');
    $or = file_get_contents(BASEPATH_T . '/api/orders.php');
    ok(strpos($or, "fs_notify_owners(\$orderId, 'cancelled')") !== false, 'a cancellation does not email the owners');
    $st = file_get_contents(BASEPATH_T . '/admin/settings.php');
    ok(strpos($st, 'setting[order_notify_email]') !== false, 'the owner email box is missing from Settings');
});
t('location: asked once when the site opens, a GPS pin is added on the cart page unless removed, and the cursor never jumps to the address box', function () {
    $app = file_get_contents(BASEPATH_T . '/assets/js/app.js');
    ok(strpos($app, 'function initAutoLocation') !== false && strpos($app, 'FS_LOC_ASKED') !== false && strpos($app, "state === 'denied'") !== false, 'the shop does not ask once, or asks a phone that said no');
    $cp = file_get_contents(BASEPATH_T . '/assets/js/cart-page.js');
    ok(strpos($cp, 'async function autoLocate') !== false && strpos($cp, 'autoLocate();') !== false && strpos($cp, 'fsGeo || pinIsOff()') !== false, 'the cart page does not take the pin by itself, or puts back a removed one');
    ok(strpos($app, 'precise: true') !== false && strpos($cp, 'precise: false') === false, 'a rough fix is still taken instead of GPS');
    ok(strpos($cp, 'box.focus({ preventScroll: true })') === false && strpos($cp, 'setSelectionRange(0, 0)') === false, 'the cursor still jumps into the address box');
    ok(strpos(file_get_contents(BASEPATH_T . '/privacy-policy.php'), 'We ask once when you first open the site') !== false, 'the privacy policy does not say the site asks for the location');
});
t('offers: an offer linked to a vegetable on sale shows a + button; an unknown vegetable is refused', function () use ($BASE, $pdo, $tomato) {
    $pdo->exec('DELETE FROM offers');
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    $post = fn(array $f) => $a->req('POST', '/admin/offers.php', http_build_query($f), ['Content-Type: application/x-www-form-urlencoded'], false);
    $post(['do' => 'add', 'title' => 'Tomato deal', 'price' => '9', 'unit' => 'kg', 'veg_id' => $tomato['veg_id']]);
    $post(['do' => 'add', 'title' => 'Ghost deal', 'price' => '9', 'unit' => 'kg', 'veg_id' => 'no-such-veg']);
    ok((int)$pdo->query('SELECT COUNT(*) FROM offers')->fetchColumn() === 1, 'an offer for an unknown vegetable was saved');
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, 'class="fs-offer-add"') !== false && strpos($home, 'data-veg="' . $tomato['veg_id'] . '"') !== false, 'the + button is missing');
    $pdo->prepare('UPDATE vegetables SET is_available=0 WHERE id=?')->execute([$tomato['id']]);
    [, , , $home2] = (new Client($BASE))->req('GET', '/index.php');
    $pdo->prepare('UPDATE vegetables SET is_available=1 WHERE id=?')->execute([$tomato['id']]);
    ok(strpos($home2, 'Tomato deal') !== false && strpos($home2, 'class="fs-offer-add"') === false, 'a + button was shown for a vegetable that is off sale');
    $pdo->exec('DELETE FROM offers');
});
t('shop page: sort menu only (no filter, no favourites, no date line), retry button and piece note', function () use ($BASE) {
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(substr_count($home, 'class="hdr-menu fs-view"') === 2 && strpos($home, 'data-sort="low"') !== false, 'sort menu missing');
    ok(strpos($home, 'data-show=') === false && strpos($home, 'Favourites') === false && strpos($home, 'fs-hero-sub') === false && strpos($home, 'Order today, delivered next day') === false, 'a filter, favourites or the date line is back on the shop page');
    ok(strpos($home, 'id="fsUsuals"') === false && strpos($home, 'name="fs-logged-in"') !== false, 'the usuals row is back, or the login marker is missing');
    $js = file_get_contents(BASEPATH_T . '/assets/js/app.js');
    ok(strpos($js, 'function retryCatalogue') !== false && strpos($js, 'attempt < 3') !== false && strpos($js, 'class="fs-retry"') !== false, 'no retry for a failed list');
    ok(strpos($js, 'veg-note') !== false && strpos($js, 'toggleFav') === false && strpos($js, 'favourites.php') === false, 'piece note missing or favourites code is back');
    ok(!file_exists(BASEPATH_T . '/api/favourites.php'), 'the favourites API is still there');
});
t('offline banner is on every page and says when the phone is back online', function () use ($BASE) {
    foreach (['/index.php', '/cart.php', '/about.php'] as $p) {
        [, , , $h] = (new Client($BASE))->req('GET', $p);
        ok(strpos($h, 'id="fsOffline"') !== false && strpos($h, "addEventListener('offline'") !== false, "offline banner missing on $p");
    }
});
t('admin orders page: filters, status counts, pick list and WhatsApp are safe with odd input and present with good input', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    [$s, , , $bad] = $a->req('GET', '/admin/orders.php?sort=' . rawurlencode("total; DROP TABLE orders") . '&when=' . rawurlencode("x' OR 1=1") . '&pay=%27&status=' . rawurlencode("pending' OR '1'='1"));
    ok($s === 200 && strpos($bad, 'class="chip') !== false, "odd filter values broke the page (HTTP $s)");
    [$s2, , , $html] = $a->req('GET', '/admin/orders.php?when=tomorrow&sort=delivery&pay=cod');
    ok($s2 === 200 && strpos($html, 'Deliver tomorrow') !== false && strpos($html, 'sendWhatsApp') !== false, 'filter chips or WhatsApp missing');
    ok(preg_match('/data-wa-phone="91\d{10}"/', $html) === 1 || strpos($html, 'No orders') !== false, 'WhatsApp numbers are not in international form');
    [$s3, , , $dash] = $a->req('GET', '/admin/index.php');
    ok($s3 === 200 && strpos($dash, 'To deliver tomorrow') !== false, 'dashboard to-do tiles missing');
});

echo "\nAdmin customer page, closed notice, light default, styled emails\n";
t('admin customer page: full admins only, shows the customer and their orders, safe with odd ids', function () use ($BASE, $pdo) {
    [$s, $hdr] = (new Client($BASE))->req('GET', '/admin/customer.php?id=1');
    ok($s === 302 && stripos($hdr, 'login.php') !== false, "signed-out visitor got HTTP $s");
    ensureAdmin($pdo, 'sectest_cd_m', 'Sec#CdM-12345');
    $pdo->prepare("UPDATE admins SET role='order_manager' WHERE username=?")->execute(['sectest_cd_m']);
    $m = adminLogin($BASE, 'sectest_cd_m', 'Sec#CdM-12345');
    [$s2] = $m->req('GET', '/admin/customer.php?id=1');
    ok($s2 === 403, "order manager got HTTP $s2");
    ensureAdmin($pdo, 'sectest_cd_f', 'Sec#CdF-12345');
    $pdo->prepare("UPDATE admins SET role='full_admin' WHERE username=?")->execute(['sectest_cd_f']);
    $f = adminLogin($BASE, 'sectest_cd_f', 'Sec#CdF-12345');
    $id = publicUser($pdo, 'cd_check@example.test', 'Cd#Check-12345');
    $pdo->prepare('UPDATE public_users SET name=? WHERE id=?')->execute(['Cd <b>Check</b>', $id]);
    $items = json_encode([['id' => 'v01', 'name' => 'Tomato', 'qty' => 2, 'unit' => 'Kg', 'price' => 40]]);
    $ins = $pdo->prepare("INSERT INTO orders (order_id,hotel_id,hotel_name,contact,delivery_date,delivery_address,items,items_text,subtotal,transport,total,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
    $ins->execute(['ORD-CDTEST01', 'PUB' . $id, 'Cd Check', '9000000777', date('Y-m-d'), 'Somewhere 1', $items, 'Tomato 2 Kg', 80, 39, 119, 'delivered']);
    $ins->execute(['ORD-CDTEST02', 'PUB' . $id, 'Cd Check', '9000000777', date('Y-m-d'), 'Somewhere 1', $items, 'Tomato 2 Kg', 80, 39, 119, 'pending']);
    [$s3, , , $html] = $f->req('GET', '/admin/customer.php?id=' . $id);
    ok($s3 === 200 && strpos($html, 'ORD-CDTEST01') !== false && strpos($html, 'ORD-CDTEST02') !== false, 'the customer orders are not listed');
    ok(strpos($html, 'Cd <b>Check</b>') === false && strpos($html, 'Cd &lt;b&gt;Check&lt;/b&gt;') !== false, 'the customer name is not escaped');
    ok(strpos($html, 'invoice.php?order=ORD-CDTEST01') !== false && strpos($html, 'invoice.php?order=ORD-CDTEST02') === false, 'the invoice link is only for the delivered order');
    ok(strpos($html, 'Orders placed') !== false && strpos($html, 'cd_check@example.test') !== false, 'stats or details missing');
    foreach (['0', '999999999', '-5', 'abc', '[]'] as $bad) {
        [$sb, , , $hb] = $f->req('GET', '/admin/customer.php?id=' . rawurlencode($bad));
        ok($sb === 200 && strpos($hb, 'not found') !== false, "odd id '$bad' gave HTTP $sb");
    }
    [, , , $list] = $f->req('GET', '/admin/customers.php?q=cd_check');
    ok(strpos($list, 'customer.php?id=' . $id) !== false, 'the customers list does not link to the customer page');
    $off = $f->req('POST', '/admin/customer.php?id=' . $id, http_build_query(['id' => $id, 'to' => 'off']), ['Content-Type: application/x-www-form-urlencoded'], false);
    ok(pubState($pdo, $id) === 0, 'switching the customer off from their page did not work');
    $pdo->prepare("DELETE FROM orders WHERE order_id LIKE 'ORD-CDTEST%'")->execute();
    $pdo->prepare('DELETE FROM public_users WHERE id=?')->execute([$id]);
    $pdo->prepare("DELETE FROM admins WHERE username IN ('sectest_cd_m','sectest_cd_f')")->execute();
});
t('closed notice: a proper card with the reason when closed, nothing when open', function () use ($BASE, $pdo) {
    $set = function (string $k, string $v) use ($pdo) { $pdo->prepare('INSERT INTO admin_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute([$k, $v]); };
    $old = $pdo->query("SELECT setting_key,setting_value FROM admin_settings WHERE setting_key IN ('store_open','store_closed_reason','store_open_time')")->fetchAll(PDO::FETCH_KEY_PAIR);
    try {
        $set('store_open', '1');
        [, , , $open] = (new Client($BASE))->req('GET', '/index.php');
        ok(strpos($open, 'class="store-closed"') === false, 'the closed notice shows while the store is open');
        $set('store_open', '0'); $set('store_closed_reason', 'Festival <script>alert(1)</script> break'); $set('store_open_time', '06:00');
        [, , , $closed] = (new Client($BASE))->req('GET', '/index.php');
        ok(strpos($closed, 'class="store-closed"') !== false && strpos($closed, 'We are closed right now') !== false, 'the closed notice is missing');
        ok(strpos($closed, 'Opens at <strong>6:00 AM</strong>') !== false, 'the opening time is not written as 6:00 AM');
        ok(strpos($closed, '<script>alert(1)</script>') === false && strpos($closed, 'Festival &lt;script&gt;') !== false, 'the reason is not escaped');
        $set('store_closed_reason', '');
        [, , , $noReason] = (new Client($BASE))->req('GET', '/index.php');
        ok(strpos($noReason, 'class="sc-reason"') === false && strpos($noReason, 'We are closed right now') !== false, 'an empty reason still shows a reason line');
        [, , , $cart] = (new Client($BASE))->req('GET', '/cart.php');
        ok(strpos($cart, 'class="store-closed"') !== false, 'the cart page does not show the closed notice');
    } finally {
        foreach (['store_open', 'store_closed_reason', 'store_open_time'] as $k) {
            if (array_key_exists($k, $old)) $set($k, $old[$k]); else $pdo->prepare('DELETE FROM admin_settings WHERE setting_key=?')->execute([$k]);
        }
    }
});
t('light is the default theme and a visitor on a computer cannot switch it', function () use ($BASE) {
    $js = file_get_contents(BASEPATH_T . '/assets/js/theme.js');
    ok(strpos($js, ": 'light'; } catch") !== false || strpos($js, "'light'; }") !== false, 'theme.js does not default to light');
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, '<html lang="en" data-guest="1">') !== false, 'a signed-out page is not marked as a visitor page');
    ok(strpos($home, "fst === 'auto'") !== false && strpos($home, "fst !== 'light'") === false, 'the first-paint snippet still treats "nothing saved" as match-the-phone');
    $css = file_get_contents(BASEPATH_T . '/assets/css/fs-premium.css');
    ok(strpos($css, 'html[data-guest] .acc-appearance') !== false, 'the Appearance control is not hidden for visitors on a computer');
    $acc = file_get_contents(BASEPATH_T . '/components/account-links.php');
    ok(strpos($acc, 'data-theme-choice="light"') !== false && strpos($acc, 'aria-checked="true" data-theme-choice="light"') !== false, 'Light is not the selected choice by default');
});
t('support and order emails are styled HTML with a plain version, and escape what customers type', function () {
    require_once BASEPATH_T . '/includes/mailer.php';
    $h = fs_email_html('New message', 'pre', [['rows' => [['Name', '<img src=x onerror=1>'], ['Email', 'a@b.co', 'mailto:a@b.co']]], ['title' => 'Message', 'text' => "line1\n<script>x</script>"]], ['Reply', 'mailto:a@b.co']);
    ok(strpos($h, '<img src=x') === false && strpos($h, '<script>') === false, 'customer text is not escaped in the email');
    ok(strpos($h, '&lt;img') !== false && strpos($h, 'line1<br') !== false, 'the email does not keep the customer text and line breaks');
    ok(strpos($h, '#1F3A2A') !== false && strpos($h, '#0E7A3A') === false, 'the email is not in the brand colours');
    $cs = file_get_contents(BASEPATH_T . '/customer-support.php');
    ok(strpos($cs, 'fs_email_html(') !== false && strpos($cs, '$mail->AltBody') !== false, 'the support email is not HTML with a plain version');
});
t('cart bar, pack chip, address box and offers card use the new markup', function () use ($BASE) {
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, 'class="cart-bar-nudge"') !== false && strpos($home, 'cart-bar-track') !== false, 'the cart bar strip is missing');
    $js = file_get_contents(BASEPATH_T . '/assets/js/app.js');
    ok(strpos($js, 'veg-size-chev') !== false && strpos($js, 'function cartBarNudge') !== false, 'chevron or cart bar helper missing');
    [, , , $cart] = (new Client($BASE))->req('GET', '/cart.php');
    ok(strpos($cart, 'class="loc-btn"') !== false && strpos($cart, 'Fetch location') !== false && strpos($cart, 'near landmark') !== false, 'the Fetch location button or the address hint is missing');
});

echo "\nStock, audit log, delivery role, refunds, notes, reports, messages, push, offers\n";
require_once BASEPATH_T . '/includes/stock.php';
function stockRow(PDO $pdo, int $id): array { return $pdo->query("SELECT stock_qty, low_stock_at, stock_off, is_available, max_qty FROM vegetables WHERE id=$id")->fetch(); }
t('stock: a counted vegetable is taken off the count when ordered, refused when short, switched off at zero, and given back on cancel', function () use ($BASE, $pdo) {
    $tid = (int)$GLOBALS['tomato']['id'];
    ensureAdmin($pdo, 'stock_admin', 'Stock#Test-12345');
    $admin = adminLogin($BASE, 'stock_admin', 'Stock#Test-12345');
    fs_ensure_stock_columns();
    $orig = $pdo->query("SELECT max_qty, is_available FROM vegetables WHERE id=$tid")->fetch();
    $upd = fn(array $b) => $admin->req('POST', '/api/vegetables.php?action=update', array_merge(['id' => $tid, 'name' => 'Tomato', 'price' => (float)$GLOBALS['tomato']['price'], 'unit' => 'Kg', 'max_qty' => 10], $b));
    $place = fn(float $q) => (new Client($BASE))->withCsrf()->req('POST', '/api/place-order.php', order(['items' => [['id' => $GLOBALS['tomato']['id'], 'name' => 'Tomato', 'qty' => $q, 'unit' => 'Kg', 'price' => 40]], 'customer_phone' => '9000000097']));
    try {
        [, , $r] = $upd(['stock_qty' => 10, 'low_stock_at' => 3]);
        ok(!empty($r['success']) && (float)stockRow($pdo, $tid)['stock_qty'] === 10.0, 'the stock count was not saved: ' . json_encode($r));
        [, , $list] = (new Client($BASE))->req('GET', '/api/vegetables.php?action=list');
        $tom = array_values(array_filter($list['vegetables'], fn($v) => (int)$v['id'] === $tid))[0] ?? [];
        ok(!array_key_exists('stock_qty', $tom) && !array_key_exists('low_stock_at', $tom), 'customers can see the stock count');
        ok((float)$tom['max_qty'] <= 10, 'the most a customer can order is not held to what is left');
        [, , $j] = $place(3);
        ok(!empty($j['success']) && (float)stockRow($pdo, $tid)['stock_qty'] === 7.0, 'an order did not reduce the stock: ' . json_encode($j));
        $oid1 = $j['order_id'];
        [, , $j2] = $place(8);
        ok(empty($j2['success']) && stripos((string)($j2['message'] ?? ''), 'left') !== false && (float)stockRow($pdo, $tid)['stock_qty'] === 7.0, 'an order for more than is left was accepted or changed the stock: ' . json_encode($j2));
        [, , $j3] = $place(7);
        $row = stockRow($pdo, $tid);
        ok(!empty($j3['success']) && (float)$row['stock_qty'] === 0.0 && (int)$row['is_available'] === 0 && (int)$row['stock_off'] === 1, 'a vegetable at zero was not switched off: ' . json_encode($row));
        $oid2 = $j3['order_id'];
        $alerts = fs_stock_alerts();
        ok(in_array($tid, array_map('intval', array_column($alerts, 'id')), true), 'a vegetable at zero is not in the alerts');
        $dash = $admin->req('GET', '/admin/index.php')[3];
        ok(strpos($dash, 'Sold out') !== false && strpos($dash, 'stock-panel') !== false, 'the dashboard does not show the stock alert');
        $vp = $admin->req('GET', '/admin/vegetables.php')[3];
        ok(strpos($vp, 'sidebar-nav-badge') !== false && strpos($vp, 'stock-badge') !== false, 'the red stock badge is missing from the menu');
        // cancelling gives the quantity back and switches it on again
        $admin->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid2, 'status' => 'cancelled']);
        $row = stockRow($pdo, $tid);
        ok((float)$row['stock_qty'] === 7.0 && (int)$row['is_available'] === 1 && (int)$row['stock_off'] === 0, 'cancelling did not give the stock back: ' . json_encode($row));
        $admin->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid1, 'status' => 'cancelled']);
        ok((float)stockRow($pdo, $tid)['stock_qty'] === 10.0, 'the second cancel did not restore the count');
        $admin->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid1, 'status' => 'failed', 'failure_reason' => 'x']);
        ok((float)stockRow($pdo, $tid)['stock_qty'] === 10.0, 'moving a cancelled order to failed gave stock back twice');
        $upd(['stock_qty' => '']);
        ok(stockRow($pdo, $tid)['stock_qty'] === null, 'a blank quantity did not mean "no limit"');
        $upd(['stock_qty' => -4]);
        $neg = stockRow($pdo, $tid)['stock_qty'];
        ok($neg === null || (float)$neg >= 0, 'a negative count was stored');
        $upd(['stock_qty' => '']);
        (new Client($BASE))->withCsrf()->req('POST', '/api/vegetables.php?action=update', ['id' => $tid, 'name' => 'Tomato', 'price' => 1, 'unit' => 'Kg', 'stock_qty' => 99]);
        ok(stockRow($pdo, $tid)['stock_qty'] === null, 'a visitor changed the stock');
    } finally {
        $pdo->exec("UPDATE vegetables SET stock_qty=NULL, low_stock_at=NULL, stock_off=0, is_available=" . (int)$orig['is_available'] . ", max_qty=" . (int)$orig['max_qty'] . " WHERE id=$tid");
        $pdo->exec("DELETE FROM orders WHERE contact='9000000097'");
        $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['stock_admin']);
    }
});
t('activity log: changes are recorded with who did them, shown to full admins only, and shown escaped', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'audit_admin', 'Audit#Test-12345');
    $admin = adminLogin($BASE, 'audit_admin', 'Audit#Test-12345');
    [, , $j] = (new Client($BASE))->withCsrf()->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000096']));
    $oid = $j['order_id'];
    $admin->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid, 'status' => 'confirmed']);
    $q = $pdo->prepare("SELECT actor, detail FROM audit_log WHERE action='order.status' AND target=? ORDER BY id DESC LIMIT 1"); $q->execute([$oid]);
    $row = $q->fetch();
    ok($row && $row['actor'] === 'audit_admin' && stripos($row['detail'], 'confirmed') !== false, 'a status change was not written to the log: ' . json_encode($row));
    $pdo->prepare("INSERT INTO audit_log (actor, action, target, detail) VALUES ('x', 'veg.update', '<b>Tom</b>', '<script>1</script>')")->execute();
    [$s, , , $html] = $admin->req('GET', '/admin/activity.php');
    ok($s === 200 && strpos($html, 'audit_admin') !== false && strpos($html, '<script>1</script>') === false && strpos($html, '&lt;script&gt;1') !== false, 'the Activity page is missing, or does not escape what it shows');
    [$s2] = $admin->req('GET', '/admin/activity.php?g=order&who=audit_admin&page=999');
    ok($s2 === 200, 'the Activity filters failed');
    [$s3] = (new Client($BASE))->req('GET', '/admin/activity.php');
    ok($s3 === 302 || $s3 === 403, "the Activity page opened without signing in (HTTP $s3)");
    $pdo->exec("DELETE FROM audit_log WHERE actor='x'");
    $pdo->exec("DELETE FROM orders WHERE contact='9000000096'");
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['audit_admin']);
});
t('delivery role: made on the Team page, sees only the route list, can start and confirm deliveries and nothing else', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'team_admin', 'Team#Test-12345');
    $boss = adminLogin($BASE, 'team_admin', 'Team#Test-12345');
    $pdo->prepare('DELETE FROM admins WHERE username IN (?,?)')->execute(['van_driver', 'desk_mgr']);
    $form = fn(array $f) => $boss->req('POST', '/admin/team.php', http_build_query($f), ['Content-Type: application/x-www-form-urlencoded'], false);
    $form(['do' => 'create', 'username' => 'van_driver', 'password' => 'short', 'role' => 'delivery']);
    ok((int)$pdo->query("SELECT COUNT(*) FROM admins WHERE username='van_driver'")->fetchColumn() === 0, 'a short password was accepted');
    $form(['do' => 'create', 'username' => 'bad name!', 'password' => 'Longenough-123', 'role' => 'delivery']);
    ok((int)$pdo->query("SELECT COUNT(*) FROM admins WHERE username IN ('bad name!','van_driver')")->fetchColumn() === 0, 'a bad username was accepted');
    $form(['do' => 'create', 'username' => 'van_driver', 'password' => 'Longenough-123', 'role' => 'delivery']);
    $form(['do' => 'create', 'username' => 'desk_mgr', 'password' => 'Longenough-123', 'role' => 'order_manager']);
    $role = $pdo->query("SELECT role FROM admins WHERE username='van_driver'")->fetchColumn();
    ok($role === 'delivery', 'the delivery account was not created with the delivery role (got ' . var_export($role, true) . ')');
    $form(['do' => 'create', 'username' => 'van_driver', 'password' => 'Longenough-123', 'role' => 'delivery']);
    ok((int)$pdo->query("SELECT COUNT(*) FROM admins WHERE username='van_driver'")->fetchColumn() === 1, 'a duplicate username was created');
    ownPasswordSet($pdo, 'van_driver', 'desk_mgr');

    [, , $j] = (new Client($BASE))->withCsrf()->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000095', 'delivery_address' => '12 Test Lane, Guntakal 515801']));
    $oid = $j['order_id'];
    $pdo->prepare("UPDATE orders SET delivery_date=? WHERE order_id=?")->execute([(new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d'), $oid]);
    $drv = adminLogin($BASE, 'van_driver', 'Longenough-123');
    [, , , $route] = $drv->req('GET', '/admin/delivery.php');
    ok(strpos($route, 'data-order="' . $oid . '"') === false && strpos($route, 'class="rt-wait"') !== false, 'an unconfirmed order is on the route list, or nothing says one is waiting');
    foreach (['out_for_delivery', 'delivered'] as $st) {
        [, , $r] = $drv->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid, 'status' => $st, 'pay_mode' => 'cash']);
        ok(empty($r['success']) && $pdo->query("SELECT status FROM orders WHERE order_id='$oid'")->fetchColumn() === 'pending', "a delivery person could set an unconfirmed order to $st");
    }
    $pdo->prepare("UPDATE orders SET status='confirmed' WHERE order_id=?")->execute([$oid]);
    [$s, , , $route] = $drv->req('GET', '/admin/delivery.php');
    ok($s === 200 && strpos($route, $oid) !== false && strpos($route, '<div class="rt-pin"><span>Tilak Nagar') !== false && strpos($route, 'data-start') !== false, "the route list does not show the order grouped by area (HTTP $s)");
    ok(strpos($route, 'vegetables.php') === false && strpos($route, 'customers.php') === false && strpos($route, 'settings.php') === false, 'the delivery menu shows pages that are not theirs');
    foreach (['/admin/orders.php', '/admin/index.php'] as $path) {
        [$s, $h] = $drv->req('GET', $path);
        ok($s === 302 && stripos($h, 'delivery.php') !== false, "$path did not send the delivery person to the route list (HTTP $s)");
    }
    foreach (['/admin/vegetables.php', '/admin/customers.php', '/admin/customer.php?id=1', '/admin/settings.php', '/admin/offers.php', '/admin/reports.php', '/admin/team.php', '/admin/activity.php', '/admin/broadcast.php'] as $path) {
        [$s] = $drv->req('GET', $path);
        ok($s === 403 || $s === 302, "$path opened for a delivery person (HTTP $s)");
    }
    foreach (['list', 'dashboard_stats', 'export_csv'] as $act) {
        [$s] = $drv->req('GET', '/api/admin-orders.php?action=' . $act);
        ok($s === 403, "admin-orders $act worked for a delivery person (HTTP $s)");
    }
    [$s] = $drv->req('POST', '/api/admin-orders.php?action=update', ['order_id' => $oid, 'items_array' => [], 'items' => '', 'subtotal' => 1, 'total' => 1]);
    ok($s === 403, "a delivery person could edit an order (HTTP $s)");
    [$s] = $drv->req('POST', '/api/admin-orders.php?action=refund', ['order_id' => $oid, 'amount' => 5, 'reason' => 'Other', 'method' => 'cash']);
    ok($s === 403, "a delivery person could refund (HTTP $s)");
    [$s] = $drv->req('POST', '/api/vegetables.php?action=toggle', ['id' => (int)$GLOBALS['tomato']['id']]);
    ok($s === 403 && (int)$pdo->query('SELECT is_available FROM vegetables WHERE id=' . (int)$GLOBALS['tomato']['id'])->fetchColumn() === 1, "a delivery person could switch a vegetable (HTTP $s)");
    [, , $r] = $drv->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid, 'status' => 'cancelled']);
    ok(empty($r['success']) && $pdo->query("SELECT status FROM orders WHERE order_id='$oid'")->fetchColumn() === 'confirmed', 'a delivery person cancelled an order');
    [, , $r] = $drv->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid, 'status' => 'out_for_delivery']);
    ok(!empty($r['success']) && $pdo->query("SELECT status FROM orders WHERE order_id='$oid'")->fetchColumn() === 'out_for_delivery', 'a delivery person could not start a delivery: ' . json_encode($r));
    [, , $r] = $drv->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid, 'status' => 'delivered']);
    ok(empty($r['success']), 'delivered without cash or UPI was accepted');
    [, , $r] = $drv->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid, 'status' => 'delivered', 'pay_mode' => 'cash'], [], false);
    ok(!empty($r['success']) && $pdo->query("SELECT paid_by FROM orders WHERE order_id='$oid'")->fetchColumn() === 'van_driver', 'a delivery person could not confirm with cash: ' . json_encode($r));
    $mgr = adminLogin($BASE, 'desk_mgr', 'Longenough-123');
    [$s] = $mgr->req('GET', '/admin/delivery.php');
    ok($s === 200, "an order manager could not open the route list (HTTP $s)");
    foreach (['/admin/team.php', '/admin/reports.php', '/admin/activity.php', '/admin/broadcast.php'] as $path) { [$s] = $mgr->req('GET', $path); ok($s === 403 || $s === 302, "$path opened for an order manager (HTTP $s)"); }
    $uid = (int)$pdo->query("SELECT id FROM admins WHERE username='van_driver'")->fetchColumn();
    $form(['do' => 'off', 'id' => $uid]);
    [$s] = $drv->req('GET', '/admin/delivery.php');
    ok($s === 302 || $s === 403, "a switched-off delivery person still had access (HTTP $s)");
    $bossId = (int)$pdo->query("SELECT id FROM admins WHERE username='team_admin'")->fetchColumn();
    $form(['do' => 'off', 'id' => $bossId]);
    ok((int)$pdo->query("SELECT is_active FROM admins WHERE id=$bossId")->fetchColumn() === 1, 'an admin could switch off their own account');
    $pdo->exec("DELETE FROM orders WHERE contact='9000000095'");
    $pdo->prepare('DELETE FROM admins WHERE username IN (?,?,?)')->execute(['van_driver', 'desk_mgr', 'team_admin']);
});
t('refunds: only on delivered orders, never more than was paid, each with a credit note the owner and admin can download', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'refund_admin', 'Refund#Test-12345');
    $admin = adminLogin($BASE, 'refund_admin', 'Refund#Test-12345');
    $uid = publicUser($pdo, 'refund_owner@example.test', 'Refund#Own-12345');
    $owner = pubLoginClient($BASE, 'refund_owner@example.test', 'Refund#Own-12345');
    [, , $j] = $owner->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000094']));
    $oid = $j['order_id'];
    $total = (float)$pdo->query("SELECT total FROM orders WHERE order_id='$oid'")->fetchColumn();
    $refund = fn(array $f) => $admin->req('POST', '/api/admin-orders.php?action=refund', array_merge(['order_id' => $oid, 'reason' => 'Quality problem', 'method' => 'cash'], $f));
    [, , $r] = $refund(['amount' => 10]);
    ok(empty($r['success']), 'a refund on an order that is not delivered was accepted');
    [, , $d] = deliver($admin, $oid, ['pay_mode' => 'cash']);
    ok(!empty($d['success']), 'setup: delivery failed');
    foreach ([['zero', ['amount' => 0]], ['negative', ['amount' => -5]], ['text', ['amount' => 'abc']], ['too much', ['amount' => $total + 1]], ['bad method', ['amount' => 5, 'method' => 'credit']], ['bad reason', ['amount' => 5, 'reason' => '']]] as [$what, $f]) {
        [, , $r] = $refund($f);
        ok(empty($r['success']), "refund with $what was accepted");
    }
    ok((int)$pdo->query("SELECT COUNT(*) FROM order_refunds WHERE order_id='$oid'")->fetchColumn() === 0, 'a refused refund was still saved');
    [, , $r] = $refund(['amount' => 30]);
    ok(!empty($r['success']) && preg_match('/^CN-\d{5,}$/', (string)$r['credit_no']) === 1, 'a good refund was refused: ' . json_encode($r));
    $cn = $r['credit_no'];
    [, , $r2] = $refund(['amount' => $total - 30 + 0.5]);
    ok(empty($r2['success']), 'refunds added up to more than was paid');
    [, , $r3] = $refund(['amount' => $total - 30, 'method' => 'upi', 'ref' => 'UTR123456789']);
    ok(!empty($r3['success']), 'the last part of the order could not be refunded: ' . json_encode($r3));
    [, , $r4] = $refund(['amount' => 1]);
    ok(empty($r4['success']), 'a fully refunded order could be refunded again');
    [$s, $h, , $body] = $admin->req('GET', '/credit-note.php?id=' . $cn);
    ok($s === 200 && stripos($h, 'application/pdf') !== false && substr($body, 0, 4) === '%PDF', "the admin could not download the credit note (HTTP $s)");
    [$s, , , $body] = $owner->req('GET', '/credit-note.php?id=' . $cn);
    ok($s === 200 && substr($body, 0, 4) === '%PDF', "the customer could not download their credit note (HTTP $s)");
    publicUser($pdo, 'refund_other@example.test', 'Refund#Oth-12345');
    $stranger = pubLoginClient($BASE, 'refund_other@example.test', 'Refund#Oth-12345');
    [$s] = $stranger->req('GET', '/credit-note.php?id=' . $cn);
    ok($s === 404, "another customer opened a credit note (HTTP $s)");
    [$s] = (new Client($BASE))->req('GET', '/credit-note.php?id=' . $cn);
    ok($s === 302 || $s === 404, "a visitor opened a credit note (HTTP $s)");
    foreach (['CN-1', "CN-00001' OR '1'='1", '../includes/config.php', ''] as $bad) {
        [$s] = $admin->req('GET', '/credit-note.php?id=' . rawurlencode($bad));
        ok($s === 404, "an odd credit note id was not refused (HTTP $s)");
    }
    [, , $hist] = $owner->req('GET', '/api/orders.php?action=history');
    $mine = array_values(array_filter($hist['orders'] ?? [], fn($o) => $o['order_id'] === $oid))[0] ?? [];
    ok(count($mine['refunds'] ?? []) === 2 && $mine['refunds'][0]['credit_no'] === $cn, 'My Orders does not list the refunds: ' . json_encode($mine['refunds'] ?? null));
    [, , , $cp] = $admin->req('GET', '/admin/customer.php?id=' . $uid);
    ok(strpos($cp, 'cd-refund') !== false && strpos($cp, $cn) !== false, 'the customer page does not show refunds');
    $pdo->exec("DELETE FROM order_refunds WHERE order_id='$oid'");
    $pdo->exec("DELETE FROM orders WHERE order_id='$oid'");
    $pdo->prepare('DELETE FROM public_users WHERE email IN (?,?)')->execute(['refund_owner@example.test', 'refund_other@example.test']);
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['refund_admin']);
});
t('customer notes: staff add and delete them, they are escaped, the list shows a Note tag, and the customer never sees them', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'note_admin', 'Note#Test-12345');
    $admin = adminLogin($BASE, 'note_admin', 'Note#Test-12345');
    $uid = publicUser($pdo, 'note_cust@example.test', 'Note#Cust-12345');
    $post = fn(array $f) => $admin->req('POST', '/admin/customer.php?id=' . $uid, http_build_query($f + ['id' => $uid]), ['Content-Type: application/x-www-form-urlencoded'], false);
    $post(['do' => 'note_add', 'note' => '   ']);
    ok((int)$pdo->query("SELECT COUNT(*) FROM customer_notes WHERE user_id=$uid")->fetchColumn() === 0, 'an empty note was saved');
    $post(['do' => 'note_add', 'note' => "Gate code 4321\n<script>alert(1)</script>"]);
    [, , , $html] = $admin->req('GET', '/admin/customer.php?id=' . $uid);
    ok(strpos($html, 'Gate code 4321') !== false && strpos($html, '<script>alert(1)</script>') === false && strpos($html, '&lt;script&gt;alert(1)') !== false, 'the note is missing or not escaped');
    [, , , $list] = $admin->req('GET', '/admin/customers.php?q=note_cust');
    ok(strpos($list, '#notes') !== false, 'the customers list does not show a Note tag');
    $nid = (int)$pdo->query("SELECT id FROM customer_notes WHERE user_id=$uid")->fetchColumn();
    $post(['do' => 'note_delete', 'note_id' => $nid + 9999]);
    ok((int)$pdo->query("SELECT COUNT(*) FROM customer_notes WHERE user_id=$uid")->fetchColumn() === 1, 'a note was deleted by a wrong id');
    $post(['do' => 'note_delete', 'note_id' => $nid]);
    ok((int)$pdo->query("SELECT COUNT(*) FROM customer_notes WHERE user_id=$uid")->fetchColumn() === 0, 'the note was not deleted');
    $post(['do' => 'note_add', 'note' => 'Secret staff note']);
    $cust = pubLoginClient($BASE, 'note_cust@example.test', 'Note#Cust-12345');
    foreach (['/my-account.php', '/public-dashboard.php', '/api/orders.php?action=history'] as $path) {
        [, , , $body] = $cust->req('GET', $path);
        ok(strpos((string)$body, 'Secret staff note') === false, "$path shows the staff note to the customer");
    }
    [$s] = $cust->req('GET', '/admin/customer.php?id=' . $uid);
    ok($s === 302 || $s === 403, "a customer opened the admin customer page (HTTP $s)");
    $pdo->exec("DELETE FROM customer_notes WHERE user_id=$uid");
    $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute(['note_cust@example.test']);
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['note_admin']);
});
t('reports: revenue by day and month with refunds taken off, top items, a CSV that cannot run as a formula, full admins only', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'rep_admin', 'Report#Test-12345');
    $admin = adminLogin($BASE, 'rep_admin', 'Report#Test-12345');
    $pdo->exec("DELETE FROM orders WHERE order_id LIKE 'ORD-RPTEST%'");
    $ins = $pdo->prepare("INSERT INTO orders (order_id, hotel_id, hotel_name, contact, delivery_date, delivery_address, items, items_text, subtotal, transport, total, status, pay_mode) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $items = json_encode([['id' => 1, 'name' => '=Zesty Veg', 'qty' => 3, 'unit' => 'Kg', 'price' => 100]]);
    $d1 = '2026-03-10'; $d2 = '2026-03-11';
    $ins->execute(['ORD-RPTEST01', 'GUEST-r', 'R', '9000000093', $d1, 'x', $items, 'x', 300, 39, 339, 'delivered', 'cash']);
    $ins->execute(['ORD-RPTEST02', 'GUEST-r', 'R', '9000000093', $d1, 'x', $items, 'x', 300, 0, 300, 'delivered', 'upi']);
    $ins->execute(['ORD-RPTEST03', 'GUEST-r', 'R', '9000000093', $d2, 'x', $items, 'x', 300, 0, 300, 'cancelled', null]);
    $ins->execute(['ORD-RPTEST04', 'GUEST-r', 'R', '9000000093', $d2, 'x', $items, 'x', 300, 0, 300, 'pending', null]);
    $url = '/admin/reports.php?view=day&from=' . $d1 . '&to=' . $d2;
    [$s, , , $html] = $admin->req('GET', $url);
    ok($s === 200 && strpos($html, '639') !== false && strpos($html, 'Delivered orders') !== false, "the day report did not total delivered orders only (HTTP $s)");
    ok(strpos($html, 'Zesty Veg') !== false, 'top items are missing');
    [$s, $h, , $csv] = $admin->req('GET', $url . '&csv=1');
    ok($s === 200 && stripos($h, 'text/csv') !== false && substr($csv, 0, 3) === "\xEF\xBB\xBF" && strpos($csv, "'=Zesty Veg") !== false && strpos($csv, ',=Zesty') === false, 'the CSV is missing, or a cell could run as a formula');
    [$s] = $admin->req('GET', '/admin/reports.php?view=month');
    ok($s === 200, "the month report failed (HTTP $s)");
    foreach (['/admin/reports.php?from=abc&to=%27%3Bdrop', '/admin/reports.php?from=2026-02-31&to=2026-13-01', '/admin/reports.php?view=zzz&from=2026-05-01&to=2026-01-01'] as $odd) {
        [$s] = $admin->req('GET', $odd);
        ok($s === 200, "reports failed on odd input $odd (HTTP $s)");
    }
    [$s] = (new Client($BASE))->req('GET', '/admin/reports.php');
    ok($s === 302 || $s === 403, "reports opened without signing in (HTTP $s)");
    $pdo->exec("DELETE FROM orders WHERE order_id LIKE 'ORD-RPTEST%'");
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['rep_admin']);
});
t('messages: WhatsApp texts are built in the browser with no SMS, saved texts and the shop announcement are escaped and limited', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'msg_admin', 'Message#Test-12345');
    $admin = adminLogin($BASE, 'msg_admin', 'Message#Test-12345');
    $uid = publicUser($pdo, 'msg_cust@example.test', 'Msg#Cust-12345');
    $pdo->exec("UPDATE public_users SET name='Asha <b>Rao</b>', phone='9876543210' WHERE id=$uid");
    $form = fn(array $f) => $admin->req('POST', '/admin/broadcast.php', http_build_query($f), ['Content-Type: application/x-www-form-urlencoded'], false);
    [$s, , , $html] = $admin->req('GET', '/admin/broadcast.php');
    ok($s === 200 && strpos($html, 'wa.me/') !== false && strpos($html, 'Holiday closure') !== false, "the Messages page is missing or has no WhatsApp/holiday message (HTTP $s)");
    ok(stripos($html, 'sms:') === false && stripos($html, 'twilio') === false, 'the Messages page mentions SMS');
    ok(strpos($html, 'Asha <b>Rao</b>') === false, 'a customer name was not escaped in the message list');
    $form(['do' => 'save_template', 'name' => 'Diwali', 'body' => 'Hi {name}, closed 14 Nov <script>1</script>']);
    ok((int)$pdo->query("SELECT COUNT(*) FROM saved_messages WHERE name='Diwali'")->fetchColumn() === 1, 'a message was not saved');
    [, , , $html] = $admin->req('GET', '/admin/broadcast.php');
    ok(strpos($html, '<script>1</script>') === false, 'a saved message was printed unescaped');
    $form(['do' => 'save_template', 'name' => 'x', 'body' => 'a']);
    $form(['do' => 'save_template', 'name' => 'Long', 'body' => str_repeat('a', 1001)]);
    ok((int)$pdo->query("SELECT COUNT(*) FROM saved_messages WHERE name IN ('x','Long')")->fetchColumn() === 0, 'a bad message name or a very long text was saved');
    $form(['do' => 'announce', 'text' => 'Closed on <b>14 Nov</b> for Diwali', 'ends' => '2099-01-01']);
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, 'id="fsAnnounce"') !== false && strpos($home, 'Diwali') !== false && strpos($home, '<b>14 Nov</b>') === false, 'the announcement is not on the shop page, or is not escaped');
    [, , , $cart] = (new Client($BASE))->req('GET', '/cart.php');
    ok(strpos($cart, 'id="fsAnnounce"') !== false, 'the announcement is not on the cart page');
    $form(['do' => 'announce', 'text' => 'Old news', 'ends' => '2020-01-01']);
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, 'id="fsAnnounce"') === false, 'an announcement past its last day is still shown');
    $form(['do' => 'announce', 'text' => str_repeat('a', 241)]);
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, str_repeat('a', 241)) === false, 'an over-long announcement was saved');
    $form(['do' => 'announce', 'text' => '', 'ends' => '']);
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, 'id="fsAnnounce"') === false, 'an empty announcement still shows');
    [$s] = (new Client($BASE))->withCsrf()->req('POST', '/admin/broadcast.php', http_build_query(['do' => 'announce', 'text' => 'hack']), ['Content-Type: application/x-www-form-urlencoded'], false);
    ok($s === 302 || $s === 403, "a visitor could post to the Messages page (HTTP $s)");
    $set = $pdo->query("SELECT setting_value FROM admin_settings WHERE setting_key='store_announcement'")->fetchColumn();
    ok($set !== 'hack', 'a visitor set the announcement');
    $pdo->exec("DELETE FROM saved_messages WHERE name IN ('Diwali','x','Long')");
    $pdo->exec("DELETE FROM admin_settings WHERE setting_key IN ('store_announcement','store_announcement_ends')");
    $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute(['msg_cust@example.test']);
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['msg_admin']);
});
t('push: the key is served, only real browser push services are accepted, the message is encrypted to the standard, and the sound and handlers exist', function () use ($BASE, $pdo) {
    $c = (new Client($BASE))->withCsrf();
    [$s, , $k] = $c->req('GET', '/api/push.php?action=key');
    ok($s === 200 && !empty($k['key']) && strlen(base64_decode(strtr($k['key'], '-_', '+/'))) === 65, 'the public key is not served as a 65-byte point');
    $p256 = rtrim(strtr(base64_encode("\x04" . random_bytes(64)), '+/', '-_'), '=');
    $auth = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    $sub = fn(string $ep, ?array $keys = null) => $c->req('POST', '/api/push.php?action=subscribe', ['endpoint' => $ep, 'keys' => $keys ?? ['p256dh' => $p256, 'auth' => $auth]]);
    foreach (['http://fcm.googleapis.com/fcm/send/abc', 'https://127.0.0.1/x', 'https://localhost/x', 'https://evil.example.com/fcm.googleapis.com', 'https://fcm.googleapis.com.evil.com/x', 'https://169.254.169.254/latest', 'ftp://fcm.googleapis.com/x', str_repeat('a', 800)] as $bad) {
        [$st] = $sub($bad);
        ok($st === 400, 'a bad push address was accepted: ' . substr($bad, 0, 50) . " (HTTP $st)");
    }
    [$st] = $sub('https://fcm.googleapis.com/fcm/send/test-endpoint-1', ['p256dh' => 'abc', 'auth' => 'x']);
    ok($st === 400, 'bad keys were accepted');
    [$st, , $j] = $sub('https://fcm.googleapis.com/fcm/send/test-endpoint-1');
    ok($st === 200 && !empty($j['success']) && (int)$pdo->query("SELECT COUNT(*) FROM push_subscriptions WHERE endpoint LIKE '%test-endpoint-1'")->fetchColumn() === 1, 'a good subscription was not saved');
    $sub('https://fcm.googleapis.com/fcm/send/test-endpoint-1');
    ok((int)$pdo->query("SELECT COUNT(*) FROM push_subscriptions WHERE endpoint LIKE '%test-endpoint-1'")->fetchColumn() === 1, 'the same browser was saved twice');
    $c->req('POST', '/api/push.php?action=unsubscribe', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/test-endpoint-1']);
    ok((int)$pdo->query("SELECT COUNT(*) FROM push_subscriptions WHERE endpoint LIKE '%test-endpoint-1'")->fetchColumn() === 0, 'unsubscribe did not remove it');
    [$st] = (new Client($BASE))->req('POST', '/api/push.php?action=subscribe', json_encode(['endpoint' => 'https://fcm.googleapis.com/x']), ['Content-Type: application/json'], false);
    ok($st === 403 || $st === 400, "a subscription without the security token was accepted (HTTP $st)");
    $script = tempnam(sys_get_temp_dir(), 'fspush') . '.php';
    file_put_contents($script, '<?php require ' . var_export(BASEPATH_T . '/includes/bootstrap.php', true) . '; require ' . var_export(BASEPATH_T . '/includes/push.php', true) . ';
        $p = fs_b64u_dec("yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw"); $u = fs_b64u_dec("BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4");
        $o = fs_webpush_encrypt("When I grow up, I want to be a watermelon", $u, fs_b64u_dec("BTBZMqHH6r4Tts7J_aSIgg"), ["priv"=>$p,"pub"=>fs_b64u_dec("BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8"),"salt"=>fs_b64u_dec("DGv6ra1nlYgDCS1FRnbzlw")]);
        echo fs_b64u($o);');
    $out = shell_exec('"' . PHP_BINARY . '" ' . escapeshellarg($script));
    unlink($script);
    ok(trim((string)$out) === 'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN', 'the encrypted message does not match RFC 8291 appendix A: ' . substr((string)$out, 0, 60));
    $sw = file_get_contents(BASEPATH_T . '/service-worker.js');
    ok(strpos($sw, "'push'") !== false && strpos($sw, 'notificationclick') !== false && strpos($sw, 'showNotification') !== false, 'the service worker does not show notifications');
    $wav = (string)@file_get_contents(BASEPATH_T . '/assets/audio/chime.wav');
    ok(strlen($wav) > 1000 && substr($wav, 0, 4) === 'RIFF', 'the in-app chime is missing');
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, 'assets/js/push.js') !== false && strpos($home, 'id="fsPushCard"') !== false && strpos($home, 'data-push-yes') !== false, 'the notification card or script is not on the shop page');
    $acc = file_get_contents(BASEPATH_T . '/components/account-links.php');
    ok(strpos($acc, 'data-push-allow') !== false && strpos($acc, 'data-push-toggle') === false, 'Account should offer to allow notifications, with no on/off switch');
    require_once BASEPATH_T . '/includes/push.php';
    $msg = fs_push_order_message('ORD-1', 'out_for_delivery');
    ok($msg && stripos($msg['title'], 'out for delivery') !== false, 'the out-for-delivery message is missing');
    ok(fs_push_order_message('ORD-1', 'pending') === null, 'customers are told about statuses they should not be');
    ok($msg['url'] === 'my-account.php#acc-orders', 'tapping an order notification must open My Orders, not a redirect page');
});
t('offers: old price with a Save % tag, a countdown from the last day, soonest-ending first, and the linked vegetable lends its photo', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'offx_admin', 'OffX#Test-12345');
    $pdo->exec('DELETE FROM offers');
    $a = adminLogin($BASE, 'offx_admin', 'OffX#Test-12345');
    $post = fn(array $f) => $a->req('POST', '/admin/offers.php', http_build_query($f), ['Content-Type: application/x-www-form-urlencoded'], false);
    $ist = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
    $today = $ist->format('Y-m-d'); $tom = (clone $ist)->modify('+1 day')->format('Y-m-d'); $in4 = (clone $ist)->modify('+4 days')->format('Y-m-d'); $in20 = (clone $ist)->modify('+20 days')->format('Y-m-d');
    $post(['do' => 'add', 'title' => 'Open ended', 'price' => '10', 'unit' => 'kg']);
    $post(['do' => 'add', 'title' => 'Far offer', 'price' => '10', 'unit' => 'kg', 'ends_on' => $in20]);
    $post(['do' => 'add', 'title' => 'Tonight offer', 'price' => '12', 'was_price' => '15', 'unit' => 'kg', 'veg_id' => $GLOBALS['tomato']['veg_id'], 'ends_on' => $today]);
    $post(['do' => 'add', 'title' => 'Tomorrow offer', 'price' => '10', 'unit' => 'kg', 'ends_on' => $tom]);
    $post(['do' => 'add', 'title' => 'Four days', 'price' => '10', 'unit' => 'kg', 'ends_on' => $in4]);
    $post(['do' => 'add', 'title' => 'Wrong was', 'price' => '10', 'was_price' => '8', 'unit' => 'kg']);
    $post(['do' => 'add', 'title' => 'Was no price', 'was_price' => '8']);
    ok((int)$pdo->query("SELECT COUNT(*) FROM offers WHERE title IN ('Wrong was','Was no price')")->fetchColumn() === 0, 'a was price lower than the offer, or without an offer price, was accepted');
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, 'Save 20%') !== false && preg_match('#Was <s>.{1,8}15</s>#u', $home) === 1, 'the old price or the Save % tag is missing');
    ok(strpos($home, 'Ends tonight') !== false && strpos($home, 'Ends tomorrow') !== false && strpos($home, 'Ends in 4 days') !== false && strpos($home, 'Until ') !== false, 'the countdown words are missing');
    $pos = fn($t) => strpos($home, $t);
    ok($pos('Tonight offer') < $pos('Tomorrow offer') && $pos('Tomorrow offer') < $pos('Four days') && $pos('Four days') < $pos('Far offer') && $pos('Far offer') < $pos('Open ended'), 'offers are not ordered by their last day, open-ended last');
    ok(strpos($home, 'class="fs-offer-photo"') !== false && strpos($home, 'assets/images/vegetables/tomato.jpg') !== false, 'the linked vegetable does not lend its photo');
    ok(substr_count($home, 'class="fs-offer-photo"') === 1, 'an offer with no linked vegetable shows a photo');
    $pdo->exec('DELETE FROM offers');
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['offx_admin']);
});
t('menu: staff pages and menus are role-aware, the phone bar ends in More, and new text has Hindi and Telugu', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'menu_admin', 'Menu#Test-12345');
    $admin = adminLogin($BASE, 'menu_admin', 'Menu#Test-12345');
    [, , , $html] = $admin->req('GET', '/admin/vegetables.php');
    foreach (['reports.php', 'broadcast.php', 'activity.php', 'team.php', 'delivery.php', 'tab-more'] as $needle) ok(strpos($html, $needle) !== false, "the admin menu has no $needle");
    $i18n = file_get_contents(BASEPATH_T . '/assets/js/i18n.js');
    foreach (['Know when your order is on its way', 'Ends tonight', 'Save {0}%', 'Credit note', 'Notifications'] as $line) ok(strpos($i18n, "'" . $line . "'") !== false, "no translation for: $line");
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['menu_admin']);
});

t('customer bottom bar: Shop, Offers, Orders, Cart, Account; the Offers dot shows only while an offer is live; the offers page lists them', function () use ($BASE, $pdo) {
    $pdo->exec('DELETE FROM offers');
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    $nav = substr($home, strpos($home, 'id="bottomNav"'));
    $nav = substr($nav, 0, strpos($nav, '</nav>'));
    preg_match_all('#<span>(Shop|Offers|Orders|Cart|Account)</span>#', $nav, $m);
    ok($m[1] === ['Shop', 'Offers', 'Orders', 'Cart', 'Account'], 'bottom bar order is wrong: ' . implode(',', $m[1]));
    ok(strpos($nav, 'href="track-order.php"') !== false, 'a guest should be sent to Track order from the Orders tab');
    ok(strpos($nav, 'bottom-nav-dot') === false, 'the Offers dot shows with no live offer');
    [, , , $empty] = (new Client($BASE))->req('GET', '/offers.php');
    ok(strpos($empty, 'There are no offers right now') !== false, 'empty offers page has no message');
    $pdo->prepare('INSERT INTO offers (title, price, was_price, unit, ends_on) VALUES (?,?,?,?,?)')->execute(['Navtest offer', 10, 15, 'kg', date('Y-m-d', strtotime('+3 days'))]);
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, 'bottom-nav-dot') !== false, 'the Offers dot is missing while an offer is live');
    [$code, , , $page] = (new Client($BASE))->req('GET', '/offers.php');
    ok($code === 200 && strpos($page, 'Navtest offer') !== false && strpos($page, 'Save 33%') !== false, 'offers page does not list the live offer with its saving');
    $pdo->exec('DELETE FROM offers');
    $i18n = file_get_contents(BASEPATH_T . '/assets/js/i18n.js');
    foreach (['Shop', 'Offers', 'Orders', 'Offers today'] as $line) ok(strpos($i18n, "'" . $line . "': [") !== false, "no Hindi/Telugu for $line");
});
t('desktop top menu: Shop, Offers, Track order (guest), Help; the current page is marked; the Offers dot follows live offers', function () use ($BASE, $pdo) {
    $pdo->exec('DELETE FROM offers');
    $menu = function (string $path) use ($BASE) {
        [, , , $h] = (new Client($BASE))->req('GET', $path);
        $m = substr($h, strpos($h, 'class="header-nav"'));
        return substr($m, 0, strpos($m, '</nav>'));
    };
    $m = $menu('/index.php');
    preg_match_all('#class="header-nav-link[^"]*"[^>]*>([A-Za-z ]+)#', $m, $l);
    ok($l[1] === ['Shop', 'Offers', 'Track order', 'Help'], 'top menu links wrong: ' . implode(',', $l[1]));
    ok(preg_match('#header-nav-link active" aria-current="page">Shop#', $m) === 1, 'Shop is not marked as the current page on the home page');
    ok(strpos($m, 'header-nav-dot') === false, 'Offers dot shows with no live offer');
    ok(preg_match('#header-nav-link active" aria-current="page">Help#', $menu('/faq.php')) === 1, 'Help is not marked on the FAQ page');
    $pdo->prepare('INSERT INTO offers (title, price, unit) VALUES (?,?,?)')->execute(['Topmenu offer', 10, 'kg']);
    ok(strpos($menu('/offers.php'), 'header-nav-dot') !== false, 'Offers dot missing while an offer is live');
    $pdo->exec('DELETE FROM offers');
    $i18n = file_get_contents(BASEPATH_T . '/assets/js/i18n.js');
    foreach (['My orders', 'Track order', 'Help'] as $line) ok(strpos($i18n, "'" . $line . "': [") !== false, "no Hindi/Telugu for $line");
});
t('signed-in menus: Orders opens My Orders inside My Account (not a redirect that lights up Account), on the phone bar and the top menu', function () use ($BASE, $pdo) {
    publicUser($pdo, 'navorders_u@example.test', 'NavOrders#Pass1');
    $u = (new Client($BASE))->withCsrf();
    $u->req('POST', '/api/public-auth.php', http_build_query(['action' => 'public_login', 'email' => 'navorders_u@example.test', 'password' => 'NavOrders#Pass1']), ['Content-Type: application/x-www-form-urlencoded'], false);
    [, , , $home] = $u->req('GET', '/index.php');
    ok(substr_count($home, 'href="my-account.php#acc-orders"') >= 2, 'both menus should send a member to my-account.php#acc-orders');
    ok(strpos($home, 'public-dashboard.php') === false, 'a menu still points at the old public-dashboard.php redirect');
    ok(strpos($home, '>My orders<') !== false, 'the top menu does not say My orders for a signed-in customer');
    [, , , $acc] = $u->req('GET', '/my-account.php');
    ok(strpos($acc, 'data-nav="orders"') !== false && strpos($acc, "location.hash === '#acc-orders'") !== false, 'My Account does not light up Orders for #acc-orders');
    $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute(['navorders_u@example.test']);
});
t('offer price applies: a live offer on a vegetable is its price in the list, the cart total and the order; unusable offers change nothing', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'offp_admin', 'OffP#Test-12345');
    $pdo->exec('DELETE FROM offers');
    $a = adminLogin($BASE, 'offp_admin', 'OffP#Test-12345');
    $post = fn(array $f) => $a->req('POST', '/admin/offers.php', http_build_query($f), ['Content-Type: application/x-www-form-urlencoded'], false);
    $vid = $GLOBALS['tomato']['veg_id'];
    $veg = function (?Client $c = null, string $q = '') use ($BASE, $vid) {
        [, , $j] = ($c ?: new Client($BASE))->req('GET', '/api/vegetables.php?action=list' . $q);
        foreach ($j['vegetables'] ?? [] as $v) if ($v['veg_id'] === $vid) return $v;
        return [];
    };
    $regular = (float)$veg(null)['price'];
    ok($regular > 24, 'test needs Tomato above 24, got ' . $regular);

    // refused when added: unit differs from the vegetable, or the price is not below the usual price
    $post(['do' => 'add', 'title' => 'Wrong unit', 'price' => '10', 'unit' => 'pc', 'veg_id' => $vid]);
    $post(['do' => 'add', 'title' => 'Too dear', 'price' => (string)($regular + 5), 'unit' => 'kg', 'veg_id' => $vid]);
    ok((int)$pdo->query("SELECT COUNT(*) FROM offers WHERE title IN ('Wrong unit','Too dear')")->fetchColumn() === 0, 'an offer the cart could not honour was accepted');
    ok($veg(null)['price'] == $regular, 'price changed without an offer');

    // a good offer, with no unit typed: the vegetable's own unit is used
    $post(['do' => 'add', 'title' => 'Tomato special', 'price' => '24', 'was_price' => '30', 'veg_id' => $vid]);
    $row = $pdo->query("SELECT unit FROM offers WHERE title='Tomato special'")->fetch();
    ok($row && $row['unit'] === 'kg', 'unit was not taken from the vegetable');
    $g = $veg(null);
    ok((float)$g['price'] === 24.0 && (float)$g['list_price'] === $regular, 'guest list does not show the offer price with the usual price: ' . json_encode([$g['price'] ?? null, $g['list_price'] ?? null]));
    ok((float)$veg(null, '&raw=1')['price'] === 24.0, 'a visitor asking for raw prices got them');
    ok((float)$veg($a, '&raw=1')['price'] === $regular, 'the admin pages must get the usual price to edit');

    // the order is charged the offer price whatever the browser says
    $o = order(['items' => [['id' => $vid, 'name' => 'Tomato', 'qty' => 5, 'unit' => 'Kg', 'price' => $regular]]]);
    [, , $j] = (new Client($BASE))->withCsrf()->req('POST', '/api/place-order.php', $o);
    ok(!empty($j['success']) && (float)$j['subtotal'] === 120.0, 'order was not charged the offer price: ' . json_encode($j));
    $items = json_decode((string)$pdo->query("SELECT items FROM orders WHERE order_id='" . $j['order_id'] . "'")->fetchColumn(), true);
    ok((float)$items[0]['price'] === 24.0, 'the stored line price is not the offer price');

    // lowest of several live offers wins
    $pdo->prepare("INSERT INTO offers (title, price, unit, veg_id) VALUES ('Cheaper still', 20, 'kg', ?)")->execute([$vid]);
    ok((float)$veg(null)['price'] === 20.0, 'the lowest live offer does not win');
    $pdo->exec("DELETE FROM offers WHERE title='Cheaper still'");

    // offers that must not apply: ended, switched off, wrong unit saved earlier, price not below usual
    $y = date('Y-m-d', strtotime('-2 days'));
    $pdo->exec('DELETE FROM offers');
    $ins = $pdo->prepare('INSERT INTO offers (title, price, unit, veg_id, ends_on, is_active) VALUES (?,?,?,?,?,?)');
    $ins->execute(['Ended', 10, 'kg', $vid, $y, 1]);
    $ins->execute(['Off', 10, 'kg', $vid, null, 0]);
    $ins->execute(['Legacy unit', 10, 'pc', $vid, null, 1]);
    $ins->execute(['Not below', $regular, 'kg', $vid, null, 1]);
    $ins->execute(['Notice only', 10, 'kg', null, null, 1]);
    $g = $veg(null);
    ok((float)$g['price'] === $regular && !isset($g['list_price']), 'an offer that should not apply changed the price: ' . json_encode($g['price']));
    [, , $j] = (new Client($BASE))->withCsrf()->req('POST', '/api/place-order.php', $o);
    ok(!empty($j['success']) && (float)$j['subtotal'] === round($regular * 5, 2), 'order used an offer price that should not apply: ' . json_encode($j));

    // the offers list in admin says when the cart is not charging the offer
    $pdo->exec('DELETE FROM offers');
    $ins->execute(['Legacy unit', 10, 'pc', $vid, null, 1]);
    [, , , $page] = $a->req('GET', '/admin/offers.php');
    ok(strpos($page, 'Cart charges the usual price') !== false, 'admin is not told that an offer is not applied');
    $pdo->exec('DELETE FROM offers');
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['offp_admin']);
});
t('notification test button: a test goes to one known phone only, is shown even with the shop open, and sign-in links the phone at once', function () use ($BASE, $pdo) {
    $c = (new Client($BASE))->withCsrf();
    [$s1] = $c->req('POST', '/api/push.php?action=test', ['endpoint' => 'https://evil.example.com/x']);
    ok($s1 === 400, 'a test to an address that is not a browser push service must be refused, got ' . $s1);
    [$s2, , $j2] = $c->req('POST', '/api/push.php?action=test', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/not-registered-' . bin2hex(random_bytes(4))]);
    ok($s2 === 200 && empty($j2['success']) && strpos((string)($j2['message'] ?? ''), 'not signed up') !== false, 'an unknown phone should be told to turn notifications off and on: ' . json_encode($j2));
    $sw = file_get_contents(BASEPATH_T . '/service-worker.js');
    ok(strpos($sw, "visibilityState === 'visible'") === false && strpos($sw, 'showNotification') !== false, 'the service worker still hides the notification banner when the shop is open');
    ok(strpos(file_get_contents(BASEPATH_T . '/assets/js/push.js'), 'chime.wav') === false, 'the open page still plays its own chime instead of letting the notification make the sound');
    $acc = file_get_contents(BASEPATH_T . '/components/account-links.php');
    ok(strpos($acc, 'data-push-test') !== false, 'Account has no test button');
    [, , , $home] = $c->req('GET', '/index.php');
    ok(strpos($home, 'window.FS_PUSH_USER = 0;') !== false, 'a guest page should say nobody is signed in');
    publicUser($pdo, 'pushlink_u@example.test', 'PushLink#Pass1');
    $u = (new Client($BASE))->withCsrf();
    $u->req('POST', '/api/public-auth.php', http_build_query(['action' => 'public_login', 'email' => 'pushlink_u@example.test', 'password' => 'PushLink#Pass1']), ['Content-Type: application/x-www-form-urlencoded'], false);
    [, , , $h2] = $u->req('GET', '/index.php');
    ok(preg_match('/window\.FS_PUSH_USER = [1-9]\d*;/', $h2) === 1, 'a signed-in page should carry the customer id for linking the phone');
    $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute(['pushlink_u@example.test']);
});
t('admin More button: the side menu it opens is not hidden on phones and tablets', function () {
    $css = file_get_contents(BASEPATH_T . '/assets/css/fs-admin.css');
    ok(!preg_match('/@media\s*\(max-width:\s*1023px\)\s*\{[^}]*\.sidebar-drawer[^}]*display:\s*none/s', $css), 'the admin side menu is hidden below 1024px, so the More button opens nothing');
    $chrome = file_get_contents(BASEPATH_T . '/admin/chrome.php');
    ok(strpos($chrome, 'tab-more') !== false && strpos($chrome, 'onclick="toggleSidebar()"') !== false, 'the More button no longer opens the side menu');
});
t('push: the VAPID signature a push service checks is valid (Google answered 403 when it was not)', function () {
    require_once BASEPATH_T . '/includes/push.php';
    $k = fs_ec_new(); ok($k !== null && $k !== false, 'could not make a test key');
    $raw = fs_ec_raw($k);
    $keys = ['public' => fs_b64u($raw['pub']), 'private' => fs_b64u($raw['priv'])];
    $pub = fs_ec_public_from_raw($raw['pub']);
    $bad = 0;
    for ($i = 0; $i < 120; $i++) {   // signature lengths vary, so try many
        $h = fs_vapid_header('https://fcm.googleapis.com/fcm/send/abc', $keys);
        ok(preg_match('/^vapid t=([^.]+)\.([^.]+)\.([^,]+), k=(\S+)$/', (string)$h, $m) === 1, 'the Authorization header is malformed');
        $sig = fs_b64u_dec($m[3]);
        if (strlen($sig) !== 64) { $bad++; continue; }
        $r = ltrim(substr($sig, 0, 32), "\0"); $s2 = ltrim(substr($sig, 32), "\0");
        if (ord($r[0]) & 0x80) $r = "\0" . $r;
        if (ord($s2[0]) & 0x80) $s2 = "\0" . $s2;
        $der = "\x30" . chr(strlen($r) + strlen($s2) + 4) . "\x02" . chr(strlen($r)) . $r . "\x02" . chr(strlen($s2)) . $s2;
        if (openssl_verify($m[1] . '.' . $m[2], $der, $pub, OPENSSL_ALGO_SHA256) !== 1) $bad++;
    }
    ok($bad === 0, $bad . ' of 120 push signatures would be refused by the push service');
    $claims = json_decode(fs_b64u_dec(explode('.', explode('t=', (string)fs_vapid_header('https://fcm.googleapis.com/fcm/send/abc', $keys))[1])[1]), true);
    ok(($claims['aud'] ?? '') === 'https://fcm.googleapis.com' && ($claims['exp'] ?? 0) > time() && ($claims['exp'] ?? 0) <= time() + 86400 && preg_match('#^(https://|mailto:)#', (string)($claims['sub'] ?? '')) === 1, 'the signed claims (audience, expiry, contact) are wrong');
});
t('order notifications: the customer is notified at every stage (placed, confirmed, out for delivery, delivered, refund, cancelled)', function () use ($BASE, $pdo) {
    require_once BASEPATH_T . '/includes/push.php';
    // a stand-in "phone company" that records every message it is sent
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fssink' . bin2hex(random_bytes(3)); mkdir($dir);
    $log = $dir . DIRECTORY_SEPARATOR . 'hits.log';
    file_put_contents($dir . DIRECTORY_SEPARATOR . 'router.php', '<?php file_put_contents(' . var_export($log, true) . ', "hit\n", FILE_APPEND); http_response_code(201);');
    $port = 8093;
    $proc = proc_open([PHP_BINARY, '-S', "localhost:$port", $dir . DIRECTORY_SEPARATOR . 'router.php'], [0 => ['pipe', 'r'], 1 => ['file', $dir . DIRECTORY_SEPARATOR . 'o.txt', 'w'], 2 => ['file', $dir . DIRECTORY_SEPARATOR . 'e.txt', 'w']], $pipes);
    usleep(1200000);
    $hits = fn() => is_file($log) ? substr_count((string)file_get_contents($log), "hit") : 0;
    $waitFor = function (int $n) use ($hits) { for ($i = 0; $i < 40 && $hits() < $n; $i++) usleep(250000); return $hits(); };
    try {
        $uid = publicUser($pdo, 'stages_u@example.test', 'Stages#Pass1');
        $k = fs_ec_new(); $raw = fs_ec_raw($k);
        $pdo->prepare('DELETE FROM push_subscriptions WHERE endpoint LIKE ?')->execute(["http://localhost:$port/%"]);
        fs_ensure_push();
        $pdo->prepare('INSERT INTO push_subscriptions (endpoint_hash, endpoint, p256dh, auth, user_id) VALUES (?,?,?,?,?)')
            ->execute([hash('sha256', "http://localhost:$port/phone"), "http://localhost:$port/phone", fs_b64u($raw['pub']), fs_b64u(random_bytes(16)), $uid]);
        ensureAdmin($pdo, 'stagepush_admin', 'StageP#Test-12345');
        $admin = adminLogin($BASE, 'stagepush_admin', 'StageP#Test-12345');
        $u = (new Client($BASE))->withCsrf();
        $u->req('POST', '/api/public-auth.php', http_build_query(['action' => 'public_login', 'email' => 'stages_u@example.test', 'password' => 'Stages#Pass1']), ['Content-Type: application/x-www-form-urlencoded'], false);
        [, , $j] = $u->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000097']));
        ok(!empty($j['success']), 'setup order failed: ' . json_encode($j));
        $oid = $j['order_id'];
        ok($waitFor(1) === 1, 'placing an order did not notify the customer (' . $hits() . ' messages)');
        $admin->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid, 'status' => 'confirmed']);
        ok($waitFor(2) === 2, 'confirming did not notify the customer (' . $hits() . ')');
        $admin->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid, 'status' => 'out_for_delivery']);
        ok($waitFor(3) === 3, 'out for delivery did not notify the customer (' . $hits() . ')');
        [, , $d] = deliver($admin, $oid, ['pay_mode' => 'cash']);
        ok(!empty($d['success']) && $waitFor(4) === 4, 'delivery did not notify the customer (' . $hits() . ')');
        $admin->req('POST', '/api/admin-orders.php?action=refund', ['order_id' => $oid, 'amount' => 5, 'reason' => 'Quality problem', 'method' => 'cash']);
        ok($waitFor(5) === 5, 'a refund did not notify the customer (' . $hits() . ')');
        [, , $j2] = $u->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000097']));
        ok($waitFor(6) === 6, 'the second order was not announced (' . $hits() . ')');
        $pdo->prepare('UPDATE orders SET created_at = UTC_TIMESTAMP() WHERE order_id = ?')->execute([$j2['order_id']]);   // the host's database clock is UTC; a local one may not be
        [, , $cj] = $u->req('POST', '/api/orders.php?action=cancel', ['order_id' => $j2['order_id']]);
        ok($waitFor(7) === 7, 'cancelling did not notify the customer (' . $hits() . ') ' . json_encode($cj));
        // someone else's phone is not told
        $before = $hits();
        $admin->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $oid, 'status' => 'pending']);
        usleep(1500000);
        ok($hits() === $before, 'moving an order back to pending should not notify');
        $log = $pdo->prepare("SELECT detail FROM audit_log WHERE action='push.order' AND target=? ORDER BY id"); $log->execute([$oid]);
        $lines = $log->fetchAll(PDO::FETCH_COLUMN);
        ok(count($lines) >= 5 && strpos($lines[0], 'sent to 1 phone') !== false, 'the activity log does not say the notification was sent: ' . json_encode($lines));
        // a guest order says why nobody was notified
        [, , $g] = (new Client($BASE))->withCsrf()->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000096']));
        usleep(1500000);
        $gl = $pdo->prepare("SELECT detail FROM audit_log WHERE action='push.order' AND target=?"); $gl->execute([$g['order_id'] ?? '']);
        ok(strpos((string)$gl->fetchColumn(), 'guest order') !== false, 'a guest order should log why no notification went out');
        // a guest's phone may follow that order, only with the phone number it was placed with
        $gk = (new Client($BASE))->withCsrf(); $ep = 'https://fcm.googleapis.com/fcm/send/guest-follow-' . bin2hex(random_bytes(4));
        $gp = fs_ec_raw(fs_ec_new());
        $ask = fn(string $phone) => $gk->req('POST', '/api/push.php?action=subscribe', ['endpoint' => $ep, 'keys' => ['p256dh' => fs_b64u($gp['pub']), 'auth' => fs_b64u(random_bytes(16))], 'order' => ['id' => $g['order_id'], 'phone' => $phone]])[2];
        $wrong = $ask('9111111111'); $right = $ask('9000000096');
        ok(!empty($wrong['success']) && empty($wrong['following']), 'a wrong phone number could follow a guest order: ' . json_encode($wrong));
        ok(!empty($right['following']), 'the guest could not follow their order: ' . json_encode($right));
        $pdo->prepare('UPDATE push_subscriptions SET endpoint = ? WHERE endpoint_hash = ?')->execute(["http://localhost:$port/guest", hash('sha256', $ep)]);
        $before = $hits();
        $admin->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $g['order_id'], 'status' => 'confirmed']);
        ok($waitFor($before + 1) === $before + 1, 'a following guest was not notified (' . $hits() . ' after ' . $before . ')');
        [, , , $tr] = $gk->req('GET', '/track-order.php?order_id=' . $g['order_id'] . '&phone=9000000096');
        ok(strpos($tr, 'data-follow-order=') !== false, 'Track Order does not offer a guest updates');
        $pdo->prepare('DELETE FROM push_orders WHERE order_id = ?')->execute([$g['order_id']]);
        $ap = file_get_contents(BASEPATH_T . '/api/push.php');
        ok(strpos($ap, 'UPDATE push_subscriptions SET user_id') !== false && strpos($ap, "'signed_in' => $signedIn") !== false, 'the test button does not link the phone to the signed-in customer or say when nobody is signed in');
    } finally {
        $pdo->prepare('DELETE FROM push_subscriptions WHERE endpoint LIKE ?')->execute(["http://localhost:$port/%"]);
        $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute(['stages_u@example.test']);
        if (is_resource($proc)) { $st = proc_get_status($proc); if (!empty($st['pid'])) { @proc_terminate($proc); } proc_close($proc); }
    }
    $m = fs_push_order_message('ORD-9', 'processing');
    ok($m && $m['title'] === 'Order confirmed', 'an older processing order should read as confirmed');
    ok(fs_push_order_message('ORD-9', 'failed') !== null && fs_push_order_message('ORD-9', 'placed') !== null, 'placed or failed message missing');
});
t('a saved address keeps its area and an exact pin; a rough, far or removed one is not kept, and a moved address drops them', function () use ($BASE, $pdo) {
    $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute(['place_u@example.test']);
    $uid = publicUser($pdo, 'place_u@example.test', 'Place#Pass1');
    $u = pubLoginClient($BASE, 'place_u@example.test', 'Place#Pass1');
    $addr = ['label' => 'Home', 'full_name' => 'A & B', 'address_line1' => "4/5 D'Souza Lane", 'address_line2' => '', 'city' => 'Guntakal', 'state' => 'Andhra Pradesh', 'pincode' => '515801', 'phone' => ''];
    $row = function () use ($u) { return $u->req('GET', '/api/user-features.php?action=list_addresses')[2]['addresses'][0]; };
    $pin = ['lat' => 15.1610, 'lng' => 77.3818, 'accuracy' => 14];
    [, , $j] = $u->req('POST', '/api/user-features.php?action=save_address', $addr + ['area' => 'Tilak Nagar', 'geo' => $pin]);
    ok(!empty($j['success']), 'could not save: ' . json_encode($j));
    $a = $row();
    ok($a['area'] === 'Tilak Nagar' && (float)$a['geo_lat'] === 15.161 && (int)$a['geo_accuracy'] === 14, 'area or pin not kept: ' . json_encode($a));
    ok($a['full_name'] === 'A & B' && $a['address_line1'] === "4/5 D'Souza Lane" && !isset($a['user_id']), 'the text comes back with HTML codes: ' . json_encode($a));
    $place = function (array $d) use ($u, $a, $row) { $u->req('POST', '/api/user-features.php?action=set_address_place', ['id' => $a['id']] + $d); return $row(); };
    ok((float)$place(['geo' => ['lat' => 15.1700, 'lng' => 77.3700, 'accuracy' => 900]])['geo_lat'] === 15.161, 'a rough pin replaced the good one');
    ok((float)$place(['geo' => ['lat' => 17.385, 'lng' => 78.4867, 'accuracy' => 10]])['geo_lat'] === 15.161, 'a pin from another town was kept');
    ok($place(['area' => 'Nowhere'])['area'] === 'Tilak Nagar', 'an unlisted area was kept');
    $r = $place(['remove_pin' => 1]);
    ok($r['geo_lat'] === null && (int)$r['geo_off'] === 1 && $r['area'] === 'Tilak Nagar', 'the pin was not removed: ' . json_encode($r));
    $r = $place(['geo' => $pin]);
    ok((int)$r['geo_off'] === 0 && $r['geo_lat'] !== null, 'a fetched pin did not come back');
    ok((float)$place(['geo' => ['lat' => 15.1612, 'lng' => 77.3820, 'accuracy' => 0]])['geo_lat'] === 15.1612, 'a pin set on the map was not kept');
    $u->req('POST', '/api/user-features.php?action=update_address', ['id' => $a['id'], 'phone' => '9000000000'] + $addr);
    ok($row()['geo_lat'] !== null, 'changing the phone number dropped the pin');
    $u->req('POST', '/api/user-features.php?action=update_address', ['id' => $a['id'], 'address_line1' => '9 New Street'] + $addr);
    ok($row()['geo_lat'] === null && $row()['area'] === null, 'a moved address kept the old place');
    $other = 'place_o@example.test';
    $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute([$other]);
    $oid = publicUser($pdo, $other, 'Place#Pass1');
    pubLoginClient($BASE, $other, 'Place#Pass1')->req('POST', '/api/user-features.php?action=set_address_place', ['id' => $a['id'], 'area' => 'Tilak Nagar', 'geo' => $pin]);
    ok($row()['geo_lat'] === null && $row()['area'] === null, 'another customer changed this address');
    [, , , $cart] = $u->req('GET', '/cart.php');
    ok(strpos($cart, 'id="cartAddrTitle"') !== false && strpos($cart, 'cancelCartAddrForm()') !== false, 'the New Address form is missing');
    $cp = file_get_contents(BASEPATH_T . '/assets/js/cart-page.js');
    ok(strpos($cp, 'function startNewAddress') !== false, '"Enter new address" does not open the fields');
    ok(strpos($cp, 'btn.hidden = !!(saved && curAddr.geo_lat != null)') !== false, 'a saved address with its pin still shows Fetch location');
    ok(strpos($cp, "saved && areaFrom === 'saved' ? 'none' : ''") !== false, 'a saved address with its area still asks for it');
    $map = file_get_contents(BASEPATH_T . '/assets/js/map-pick.js');
    ok(strpos($cp, "textContent = 'See on map'") !== false && strpos($cart, 'id="mapSheet"') !== false && strpos($cart, 'map-pick.js') !== false, 'the location cannot be seen on a map');
    ok(strpos($map, 'document.body.appendChild(sheet)') !== false
        && strpos(file_get_contents(BASEPATH_T . '/assets/css/fs-premium.css'), 'animation: fsFade .35s ease backwards;') !== false,
        'the header or bottom bar can cover the map');
    ok(substr_count($map, "integrity: 'sha256-") === 2 && strpos($map, 'https://tile.openstreetmap.org/') !== false, 'the map library is not pinned to a known file');
    ok(strpos($map, 'Address') === false, 'the map touches the address');
    ok(strpos(file_get_contents(BASEPATH_T . '/assets/css/fs-premium.css'), '.loc-btn[hidden]') !== false, 'the hidden button would still be drawn');
    $pdo->prepare('DELETE FROM user_addresses WHERE user_id=?')->execute([$uid]);
    $pdo->prepare('DELETE FROM public_users WHERE id IN (?,?)')->execute([$uid, $oid]);
});
t('signed-in checkout with no saved address: the address box starts empty, not filled from the last order', function () use ($BASE, $pdo) {
    $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute(['uxaddr_u@example.test']);
    $uid = publicUser($pdo, 'uxaddr_u@example.test', 'UxAddr#Pass1');
    $u = pubLoginClient($BASE, 'uxaddr_u@example.test', 'UxAddr#Pass1');
    [, , , $first] = $u->req('GET', '/cart.php');
    ok(preg_match('/id="addrAccordion"[^>]*display:none/', $first) === 1, 'the saved-address picker shows with nothing saved');
    ok(strpos($first, 'Delivery address *') !== false, 'the address box has no visible label');
    [, , $j] = $u->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000094', 'delivery_address' => '44 Prefill Road, Guntakal 515801']));
    ok(!empty($j['success']), 'could not place the order: ' . json_encode($j));
    [, , , $second] = $u->req('GET', '/cart.php');
    ok(preg_match('/id="deliveryAddress"[^>]*><\/textarea>/', $second) === 1 && strpos($second, '44 Prefill Road') === false, 'the address box does not start empty');
    $js = file_get_contents(BASEPATH_T . '/assets/js/cart-page.js');
    ok(strpos($js, 'startNewAddress();') !== false, 'a customer with nothing saved is not offered the New Address fields');
    ok(strpos($js, 'await saveCartAddress()') !== false && strpos($js, 'showCartAddrForm') === false, 'Place Order does not save an address being edited');
    $pdo->prepare('DELETE FROM orders WHERE order_id=?')->execute([$j['order_id']]);
    $pdo->prepare('DELETE FROM public_users WHERE id=?')->execute([$uid]);
});
t('route list: orders from earlier days sit in their own section; offers can be added from their page', function () use ($BASE, $pdo) {
    [, , $j] = (new Client($BASE))->withCsrf()->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000093', 'delivery_address' => '3 Late Lane, Guntakal 515801']));
    $oid = $j['order_id'];
    $pdo->prepare("UPDATE orders SET status='confirmed', delivery_date=? WHERE order_id=?")->execute([(new DateTime('-3 days', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d'), $oid]);
    $a = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345');
    [, , , $route] = $a->req('GET', '/admin/delivery.php');
    $at = strpos($route, 'class="rt-late"');
    ok($at !== false && strpos($route, 'data-order="' . $oid . '"') > $at, 'an old order is mixed into today');
    $pdo->prepare('DELETE FROM orders WHERE order_id=?')->execute([$oid]);
    $src = file_get_contents(BASEPATH_T . '/offers.php');
    ok(strpos($src, 'class="ofp-add"') !== false && strpos($src, 'Cart.set(') !== false, 'the Offers page has no Add button');
});
echo "\nGuntakal areas and time slots\n";
t('areas: a name written twice is listed once, and is added to an address only if missing', function () {
    $list = fs_area_list("# A\nV.V. Nagar | 1.5 km\nVV Nagar\nv v nagar\nTilak Nagar | soon | 15.16,77.38");
    ok(count($list) === 2 && $list[0]['km'] === 1.5 && $list[1]['km'] === null && $list[1]['lat'] === 15.16, 'list wrong: ' . json_encode($list));
    $all = array_map(fn($a) => fs_area_key($a['name']), fs_area_list(FS_DEFAULT_AREAS));
    ok(count($all) === count(array_unique($all)) && count($all) === 23, 'the built-in list is wrong');
    ok(!fs_area_find('Kuruva Geri') && !fs_area_find('Tin Line') && !fs_area_find('Old Guntakal') && fs_area_find('Valmiki Circle')['km'] === 3.3, 'removed or added area wrong');
    ok(fs_eta_minutes(0.5) === 35 && fs_eta_minutes(1.8) === 45 && fs_eta_minutes(3.3) === 60 && fs_eta_minutes(12.0) === 60 && fs_eta_minutes(0.0) === 30 && fs_eta_minutes(null) === 45, 'arrival minutes outside 30 to 60');
    ok(count(fs_slot_list(FS_DEFAULT_SLOTS)) === 14 && fs_slot_list(FS_DEFAULT_SLOTS)[0]['label'] === '6:30 AM – 7:30 AM', 'the default slots are not hourly from 6:30');
    ok(fs_address_with_area('12 Road, VV Nagar, Guntakal', 'V.V. Nagar') === '12 Road, VV Nagar, Guntakal', 'the area was added twice');
    ok(fs_address_with_area('12 Road, ', 'Tilak Nagar') === '12 Road, Tilak Nagar', 'the area was not added');
    ok(fs_slot_label('07:00-10:00') === '7 AM – 10 AM' && fs_slot_label('16:30-19:00') === '4:30 PM – 7 PM' && fs_slot_label('x') === '', 'slot label wrong');
    ok(array_column(fs_slot_list("16:00-19:00\nrubbish\n7:00-9:00\n10:00-09:00"), 'id') === ['07:00-09:00', '16:00-19:00'], 'slot lines read wrongly');
});

t('orders: area and slot are saved once; other towns, unknown slots and far pins are not accepted', function () use ($BASE, $pdo) {
    $g = (new Client($BASE))->withCsrf();
    $place = fn(array $o) => $g->req('POST', '/api/place-order.php', order($o))[2];
    $j = $place(['delivery_address' => '5 Area Test Street, Guntakal 515801', 'delivery_area' => 'tilak nagar', 'delivery_slot' => '06:30-07:30']);
    ok(!empty($j['success']) && ($j['delivery_slot'] ?? '') === '6:30 AM – 7:30 AM', 'refused: ' . json_encode($j));
    $q = $pdo->prepare('SELECT delivery_address, delivery_area, delivery_slot, geo_lat FROM orders WHERE order_id=?');
    $q->execute([$j['order_id']]); $r = $q->fetch(PDO::FETCH_ASSOC);
    ok($r['delivery_area'] === 'Tilak Nagar' && $r['delivery_slot'] === '06:30-07:30' && $r['delivery_address'] === '5 Area Test Street, Guntakal 515801, Tilak Nagar', 'saved wrongly: ' . json_encode($r));
    $sheet = fs_sheet_payload(fs_order_row($j['order_id']), 'new');
    ok(strpos($sheet['instructions'], 'Time slot: 6:30 AM') === 0, 'the sheet does not get the slot');

    foreach (['', 'Somewhere Else'] as $noArea) {
        $n = $place(['delivery_address' => 'No Area Street', 'delivery_area' => $noArea]);
        ok(empty($n['success']) && strpos((string)($n['message'] ?? ''), 'choose your area') !== false, "an order without a listed area was accepted ($noArea)");
    }
    $k = $place(['delivery_address' => 'Area Far Street', 'geo_lat' => 17.385044, 'geo_lng' => 78.486671]);
    ok(!empty($k['success']), 'the order with a far pin was refused: ' . json_encode($k));
    $q->execute([$k['order_id']]); $r2 = $q->fetch(PDO::FETCH_ASSOC);
    ok($r2['geo_lat'] === null && $r2['delivery_address'] === 'Area Far Street, Tilak Nagar', 'far pin kept: ' . json_encode($r2));

    $far = $place(['delivery_address' => '1 Road, Hyderabad 500081']);
    ok(empty($far['success']) && strpos((string)($far['message'] ?? ''), 'only in Guntakal') !== false, 'another town was accepted');
    $bad = $place(['delivery_address' => 'Slot Street', 'delivery_slot' => '01:00-02:00']);
    ok(empty($bad['success']), 'a slot that does not exist was accepted');
    $pdo->prepare('DELETE FROM orders WHERE order_id IN (?,?)')->execute([$j['order_id'], $k['order_id']]);
});

t('cart page offers the optional area and the slots; a far pin is refused and a near one names its area', function () use ($BASE) {
    [, , , $html] = (new Client($BASE))->req('GET', '/cart.php');
    ok(strpos($html, 'id="deliveryArea"') !== false && strpos($html, 'id="deliverySlot"') !== false && strpos($html, '<optgroup') === false && substr_count($html, '>Tilak Nagar</option>') === 1, 'area or slot picker missing');
    [, , $j] = (new Client($BASE))->withCsrf()->req('POST', '/api/reverse-geocode.php', ['lat' => 17.385, 'lng' => 78.486]);
    ok(!empty($j['outside']), 'a place far from town was looked up');
    ok(fs_nearest_area(15.1610, 77.3818) === 'Tilak Nagar' && fs_nearest_area(15.20, 77.30) === '', 'nearest area wrong');
});

t('rating an order: only the owner of a delivered order, and the shop sees it', function () use ($BASE, $pdo) {
    publicUser($pdo, 'rate_a@example.test', 'Rate#Pass1');
    publicUser($pdo, 'rate_b@example.test', 'Rate#Pass1');
    $a = pubLoginClient($BASE, 'rate_a@example.test', 'Rate#Pass1');
    $b = pubLoginClient($BASE, 'rate_b@example.test', 'Rate#Pass1');
    [, , $j] = $a->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000088', 'delivery_address' => 'Rating Street']));
    ok(!empty($j['success']), 'order refused: ' . json_encode($j));
    $rate = ['order_id' => $j['order_id'], 'rating' => 4, 'review' => 'Fresh <b>and</b> quick'];
    [, , $early] = $a->req('POST', '/api/user-features.php?action=rate_order', $rate);
    ok(empty($early['success']), 'an order that is not delivered was rated');
    $pdo->prepare("UPDATE orders SET status='delivered' WHERE order_id=?")->execute([$j['order_id']]);
    [, , $other] = $b->req('POST', '/api/user-features.php?action=rate_order', $rate);
    ok(empty($other['success']), 'someone else rated the order');
    [, , $mine] = $a->req('POST', '/api/user-features.php?action=rate_order', $rate);
    ok(!empty($mine['success']), 'the owner could not rate: ' . json_encode($mine));
    [, , $hist] = $a->req('GET', '/api/orders.php?action=history');
    ok((int)($hist['orders'][0]['rating'] ?? 0) === 4 && $hist['orders'][0]['rating_note'] === 'Fresh and quick', 'history lacks the rating');
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    [, , , $html] = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345')->req('GET', '/admin/orders.php?search=' . rawurlencode($j['order_id']));
    ok(strpos($html, 'Customer rating') !== false && strpos($html, 'Fresh and quick') !== false, 'the shop does not see the rating');
    $pdo->prepare('DELETE FROM orders WHERE order_id=?')->execute([$j['order_id']]);
});

t('the arrival time is counted from the order, from 6:30, and starting a delivery does not move it', function () use ($BASE, $pdo) {
    require_once BASEPATH_T . '/includes/areas.php';
    $ist = new DateTimeZone('Asia/Kolkata');
    $at = fn($d, $clock, $km) => substr(fs_promise_eta($d, $km, new DateTimeImmutable("2030-01-01 $clock", $ist)), 0, 16);
    ok($at('2030-01-01', '14:00', 3.3) === '2030-01-01 15:00', 'afternoon order: ' . $at('2030-01-01', '14:00', 3.3));
    ok($at('2030-01-01', '05:00', 0.5) === '2030-01-01 07:05', 'early order counts from 6:30: ' . $at('2030-01-01', '05:00', 0.5));
    ok($at('2030-01-02', '21:00', 1.8) === '2030-01-02 07:15', 'next day order counts from 6:30: ' . $at('2030-01-02', '21:00', 1.8));

    publicUser($pdo, 'eta_a@example.test', 'Eta#Pass12');
    $a = pubLoginClient($BASE, 'eta_a@example.test', 'Eta#Pass12');
    [, , $j] = $a->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000087', 'delivery_address' => 'Arrival Street', 'delivery_area' => 'Maniyars Colony']));
    ok(!empty($j['success']) && ($j['eta'] ?? '') === '7:30 AM', 'a later day should be promised for 7:30 AM: ' . json_encode($j));
    $q = $pdo->prepare('SELECT eta_at FROM orders WHERE order_id=?'); $q->execute([$j['order_id']]); $etaAt = (string)$q->fetchColumn();
    ok(substr($etaAt, 11, 5) === '07:30', "stored $etaAt");
    ok(strpos(fs_push_order_message($j['order_id'], 'placed')['body'], 'by 7:30 AM') !== false, 'the notification has no arrival time');
    [, , $hist] = $a->req('GET', '/api/orders.php?action=history');
    ok(($hist['orders'][0]['eta'] ?? '') === '7:30 AM', 'My Orders lacks the arrival time');
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $admin = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345')->withCsrf();
    $admin->req('POST', '/api/admin-orders.php?action=status', ['order_id' => $j['order_id'], 'status' => 'out_for_delivery']);
    $q->execute([$j['order_id']]);
    ok((string)$q->fetchColumn() === $etaAt, 'starting the delivery moved the promised time');

    [, , $k] = $a->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000087', 'delivery_address' => 'Slot Street', 'delivery_slot' => '06:30-07:30']));
    $q->execute([$k['order_id']]);
    ok(($k['eta'] ?? 'x') === '' && $q->fetchColumn() === null, 'a chosen slot also got an arrival time');
    $pdo->prepare('DELETE FROM orders WHERE order_id IN (?, ?)')->execute([$j['order_id'], $k['order_id']]);
});

t('UPI: offered only with a UPI ID, the link carries the server total, and "I have paid" never marks it paid', function () use ($BASE, $pdo) {
    $set = fn($v) => $pdo->prepare("INSERT INTO admin_settings (setting_key, setting_value) VALUES ('upi_id', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([$v]);
    $set('');
    $g = (new Client($BASE))->withCsrf();
    [, , $j] = $g->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000086', 'payment_method' => 'upi']));
    ok(!empty($j['success']) && $j['payment_method'] === 'cod' && $j['upi'] === null, 'UPI offered without a UPI ID: ' . json_encode($j));
    [, , , $html] = $g->req('GET', '/cart.php');
    ok(strpos($html, 'id="payUPI"') === false, 'the cart offers UPI without a UPI ID');
    $pdo->prepare('DELETE FROM orders WHERE order_id=?')->execute([$j['order_id']]);

    $set('not a upi id');
    [, , , $html] = $g->req('GET', '/cart.php');
    ok(strpos($html, 'id="payUPI"') === false, 'a malformed UPI ID was used');

    $set('shop.test@okbank');
    [, , , $html] = $g->req('GET', '/cart.php');
    ok(strpos($html, 'id="payUPI"') !== false && strpos($html, 'As soon as possible') !== false, 'the cart lacks the UPI choice');
    [, , $j] = $g->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000086', 'payment_method' => 'upi', 'total' => 1]));
    $link = (string)($j['upi']['link'] ?? '');
    ok($j['payment_method'] === 'upi' && strpos($link, 'upi://pay?pa=shop.test@okbank&') === 0 && strpos($link, 'am=' . number_format((float)$j['total'], 2, '.', '') . '&cu=INR') !== false, "bad link: $link");

    $stranger = (new Client($BASE))->withCsrf();
    [, , $n] = $stranger->req('POST', '/api/upi-paid.php', ['order_id' => $j['order_id'], 'phone' => '9111111111']);
    ok(empty($n['success']), 'a wrong phone number could report the payment');
    [, , $b] = $g->req('POST', '/api/upi-paid.php', ['order_id' => $j['order_id'], 'phone' => '9000000086', 'ref' => '<script>']);
    ok(empty($b['success']), 'a bad transaction ID was accepted');
    [, , $c] = $g->req('POST', '/api/upi-paid.php', ['order_id' => $j['order_id'], 'phone' => '9000000086', 'ref' => '123456789012']);
    ok(!empty($c['success']), 'the claim was refused: ' . json_encode($c));
    $q = $pdo->prepare('SELECT status, pay_mode, upi_claimed_at, upi_claim_ref FROM orders WHERE order_id=?'); $q->execute([$j['order_id']]); $r = $q->fetch(PDO::FETCH_ASSOC);
    ok($r['status'] === 'pending' && $r['pay_mode'] === null && $r['upi_claimed_at'] !== null && $r['upi_claim_ref'] === '123456789012', 'wrong record: ' . json_encode($r));
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $admin = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345')->withCsrf();
    [, , , $orders] = $admin->req('GET', '/admin/orders.php?search=' . $j['order_id']);
    ok(strpos($orders, 'UPI: check payment') !== false && strpos($orders, '123456789012') !== false, 'staff are not told to check the payment');
    $pdo->prepare('DELETE FROM orders WHERE order_id=?')->execute([$j['order_id']]);
    $set('');
});

t('staff alerts: "I have paid" and contact messages reach whoever handles orders, and the Inbox lists the messages', function () use ($BASE, $pdo) {
    require_once BASEPATH_T . '/includes/staff_push.php';
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fssink' . bin2hex(random_bytes(3)); mkdir($dir);
    $log = $dir . DIRECTORY_SEPARATOR . 'hits.log';
    file_put_contents($dir . DIRECTORY_SEPARATOR . 'router.php', '<?php file_put_contents(' . var_export($log, true) . ', "hit\n", FILE_APPEND); http_response_code(201);');
    $port = 8094;
    $proc = proc_open([PHP_BINARY, '-S', "localhost:$port", $dir . DIRECTORY_SEPARATOR . 'router.php'], [0 => ['pipe', 'r'], 1 => ['file', $dir . DIRECTORY_SEPARATOR . 'o.txt', 'w'], 2 => ['file', $dir . DIRECTORY_SEPARATOR . 'e.txt', 'w']], $pipes);
    usleep(1200000);
    $hits = fn() => is_file($log) ? substr_count((string)file_get_contents($log), 'hit') : 0;
    $waitFor = function (int $n) use ($hits) { for ($i = 0; $i < 40 && $hits() < $n; $i++) usleep(250000); return $hits(); };
    $set = fn(string $v) => $pdo->prepare('INSERT INTO admin_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')->execute(['upi_id', $v]);
    $oid = null;
    try {
        ensureAdmin($pdo, 'alert_admin', 'Alert#Test-12345');
        $a = $pdo->query("SELECT id, password_hash FROM admins WHERE username = 'alert_admin'")->fetch(PDO::FETCH_ASSOC);
        fs_ensure_push();
        $raw = fs_ec_raw(fs_ec_new());
        $pdo->prepare('INSERT INTO push_subscriptions (endpoint_hash, endpoint, p256dh, auth, admin_id, admin_mark) VALUES (?,?,?,?,?,?)')
            ->execute([hash('sha256', "http://localhost:$port/staff"), "http://localhost:$port/staff", fs_b64u($raw['pub']), fs_b64u(random_bytes(16)), $a['id'], fs_admin_password_mark($a['password_hash'])]);
        $set('shop.test@okbank');
        $g = (new Client($BASE))->withCsrf();
        [, , $j] = $g->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000083', 'payment_method' => 'upi']));
        ok(!empty($j['success']), 'setup order failed: ' . json_encode($j));
        $oid = $j['order_id'];
        ok($waitFor(1) === 1, 'the new order did not alert staff (' . $hits() . ')');
        $claim = fn(string $ref = '') => $g->req('POST', '/api/upi-paid.php', ['order_id' => $oid, 'phone' => '9000000083', 'ref' => $ref])[2];
        ok(!empty($claim()['success']) && $waitFor(2) === 2, '"I have paid" did not alert staff (' . $hits() . ')');
        $claim(); usleep(1500000);
        ok($hits() === 2, 'pressing "I have paid" again rang the staff again');
        $claim('987654321012');
        ok($waitFor(3) === 3, 'a new transaction ID did not alert staff (' . $hits() . ')');
        fs_push_staff_contact('Ravi Kumar', 'Question', str_repeat('Do you deliver on Sunday? ', 20));
        ok($waitFor(4) === 4, 'a contact message did not alert staff (' . $hits() . ')');
        ok(strpos((string)file_get_contents(BASEPATH_T . '/customer-support.php'), 'fs_push_staff_contact($name, $subject, $message)') !== false, 'the support form does not alert staff');

        (new Client($BASE))->req('GET', '/customer-support.php');   // makes the table
        $pdo->exec("DELETE FROM feedback WHERE email = 'inbox_t@example.test'");
        $pdo->exec("INSERT INTO feedback (name, email, phone, subject, message) VALUES ('Inbox <b>Tester</b>', 'inbox_t@example.test', '9000000083', 'Hello', 'Please call me')");
        $mid = (int)$pdo->lastInsertId();
        [$st] = (new Client($BASE))->req('GET', '/admin/inbox.php');
        ok($st === 302, "the inbox is open without signing in (HTTP $st)");
        $admin = adminLogin($BASE, 'alert_admin', 'Alert#Test-12345')->withCsrf();
        [$st, , , $html] = $admin->req('GET', '/admin/inbox.php');
        ok($st === 200 && strpos($html, 'Please call me') !== false && strpos($html, 'Inbox &lt;b&gt;Tester') !== false, "the inbox does not show the message safely (HTTP $st)");
        $admin->req('POST', '/admin/inbox.php', http_build_query(['do' => 'done', 'id' => $mid]), ['Content-Type: application/x-www-form-urlencoded'], false);
        ok($pdo->query("SELECT status FROM feedback WHERE id = $mid")->fetchColumn() === 'replied', 'Done did not mark the message');
    } finally {
        $pdo->prepare('DELETE FROM push_subscriptions WHERE endpoint LIKE ?')->execute(["http://localhost:$port/%"]);
        $pdo->exec("DELETE FROM feedback WHERE email = 'inbox_t@example.test'");
        $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['alert_admin']);
        if ($oid) $pdo->prepare('DELETE FROM orders WHERE order_id=?')->execute([$oid]);
        $set('');
        if (is_resource($proc)) { @proc_terminate($proc); proc_close($proc); }
    }
});

t('admin can change the vegetables on an order; money is worked out on the server', function () use ($BASE, $pdo) {
    $g = (new Client($BASE))->withCsrf();
    [, , $j] = $g->req('POST', '/api/place-order.php', order(['customer_phone' => '9000000085']));
    ok(!empty($j['success']), 'order refused: ' . json_encode($j));
    $row = function () use ($pdo, $j) { $q = $pdo->prepare('SELECT items, items_text, subtotal, transport, total, edited, status FROM orders WHERE order_id=?'); $q->execute([$j['order_id']]); return $q->fetch(PDO::FETCH_ASSOC); };
    $before = $row();
    $line = json_decode($before['items'], true)[0];
    $body = fn(array $items) => ['order_id' => $j['order_id'], 'items' => $items, 'total' => 1, 'subtotal' => 1];
    [$code, , $anon] = $g->req('POST', '/api/admin-orders.php?action=change_items', $body([['id' => $line['id'], 'qty' => 1]]));
    ok($code === 403 && $row()['items'] === $before['items'], 'a visitor could change an order');

    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    $admin = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345')->withCsrf();
    $qty = (float)$line['qty'] + 2;
    [, , $c] = $admin->req('POST', '/api/admin-orders.php?action=change_items', $body([['id' => $line['id'], 'qty' => $qty, 'price' => 0.01]]));
    $after = $row();
    $want = round((float)$line['price'] * $qty, 2);
    ok(!empty($c['success']) && abs((float)$after['subtotal'] - $want) < 0.01 && abs((float)$after['total'] - $want - (float)$after['transport']) < 0.01 && (int)$after['edited'] === 1,
       'wrong money after the change: ' . json_encode([$c, $after]));
    ok(strpos($after['items_text'], $line['name']) === 0, 'items text not rewritten');

    foreach ([[], [['id' => $line['id'], 'qty' => 0]], [['id' => $line['id'], 'qty' => 0.3]], [['id' => 'nope', 'qty' => 1]]] as $bad) {
        [, , $b] = $admin->req('POST', '/api/admin-orders.php?action=change_items', $body($bad));
        ok(empty($b['success']), 'accepted: ' . json_encode($bad));
    }
    ok($row()['items'] === $after['items'], 'a refused change altered the order');
    [, , , $html] = $admin->req('GET', '/admin/orders.php?search=' . $j['order_id']);
    ok(strpos($html, 'openChangeOrder(this)') !== false, 'no Change order button');

    $pdo->prepare("UPDATE orders SET status = 'delivered' WHERE order_id=?")->execute([$j['order_id']]);
    [, , $d] = $admin->req('POST', '/api/admin-orders.php?action=change_items', $body([['id' => $line['id'], 'qty' => 1]]));
    ok(empty($d['success']), 'a delivered order was changed');
    [, , , $faq] = $g->req('GET', '/faq.php');
    ok(strpos($faq, 'You cannot change an order yourself') !== false, 'the FAQ still promises changes');
    $pdo->prepare('DELETE FROM orders WHERE order_id=?')->execute([$j['order_id']]);
});

t('every FAQ line and built-in area name has Hindi and Telugu, and nothing still says "tomorrow"', function () use ($BASE) {
    require_once BASEPATH_T . '/includes/areas.php';
    $js = file_get_contents(BASEPATH_T . '/assets/js/i18n.js');
    preg_match_all("/^\\s*'((?:[^'\\\\]|\\\\.)*)':\\s*\\['/m", $js, $m);
    $res = array_map(function ($k) {
        $parts = preg_split('/\{\d\}/', stripslashes($k));
        return '/^' . implode('(.+?)', array_map(fn($p) => preg_quote($p, '/'), $parts)) . '$/u';
    }, $m[1]);
    $has = function (string $line) use ($res) { foreach ($res as $re) if (preg_match($re, $line)) return true; return false; };
    [, , , $html] = (new Client($BASE))->req('GET', '/faq.php');
    preg_match_all('/<(summary|p|h1)>(.*?)<\/\1>/s', substr($html, strpos($html, 'class="info-page"')), $lines);
    ok(count($lines[2]) >= 20, 'the FAQ was not read');
    foreach ($lines[2] as $line) {
        $text = trim(html_entity_decode($line, ENT_QUOTES, 'UTF-8'));
        ok($has($text), "no translation for: $text");
    }
    foreach (fs_area_list(FS_DEFAULT_AREAS) as $a) ok(in_array($a['name'], $m[1], true), 'no translation for the area ' . $a['name']);
    [, , , $login] = (new Client($BASE))->req('GET', '/login.php');
    ok(strpos($login, 'delivered tomorrow') === false && strpos(file_get_contents(BASEPATH_T . '/manifest.json'), 'next-day') === false, 'still promises next-day only');
});

t('inventory: add, remove, total, minimum and in/out work, for full admins only', function () use ($BASE, $pdo) {
    $tid = (int)$GLOBALS['tomato']['id'];
    fs_ensure_stock_columns();
    $orig = $pdo->query("SELECT veg_id, max_qty, is_available FROM vegetables WHERE id=$tid")->fetch();
    ensureAdmin($pdo, 'invpage_admin', 'InvPage#Test-12345');
    $admin = adminLogin($BASE, 'invpage_admin', 'InvPage#Test-12345');
    $form = fn(Client $c, string $do, $amount = '') => $c->req('POST', '/admin/vegetables.php', http_build_query(['do' => $do, 'id' => $orig['veg_id'], 'amount' => $amount]), ['Content-Type: application/x-www-form-urlencoded'], false);
    try {
        $pdo->exec("UPDATE vegetables SET stock_qty=NULL, low_stock_at=NULL, stock_off=0, is_available=1 WHERE id=$tid");
        // quantities change under Stock only, so that profit sees them: this page refuses
        foreach (['add', 'count', 'remove'] as $do) $form($admin, $do, 10);
        ok(stockRow($pdo, $tid)['stock_qty'] === null, 'the Vegetables page still changes quantities');
        $page = $admin->req('GET', '/admin/vegetables.php')[3];
        ok(strpos($page, 'stock.php?kind=counted&amp;veg=' . $orig['veg_id']) !== false, 'no way to Stock from a vegetable with no limit');
        ok(strpos($page, 'value="add"') === false && strpos($page, 'value="remove"') === false && strpos($page, 'value="count"') === false, 'the old quantity buttons are still there');
        fs_stock_set($orig['veg_id'], 5, '');
        $form($admin, 'min', 8);
        $row = stockRow($pdo, $tid);
        ok((float)$row['low_stock_at'] === 8.0 && (float)$row['stock_qty'] === 5.0, 'the minimum was not saved on its own');
        $page = $admin->req('GET', '/admin/vegetables.php?show=low')[3];
        ok(strpos($page, 'id="v-' . $orig['veg_id'] . '"') !== false && strpos($page, 'class="inv low"') !== false, 'a vegetable under its minimum is not listed as low');
        ok(strpos($page, 'stock.php?veg=' . $orig['veg_id']) !== false, 'no Change stock link on a limited vegetable');
        $st = $admin->req('GET', '/admin/stock.php?kind=wasted&veg=' . $orig['veg_id'])[3];
        ok(strpos($st, 'value="' . $orig['veg_id'] . '" selected') !== false && strpos($st, 'value="wasted" checked') !== false, 'Stock does not open on the vegetable that was tapped');
        fs_stock_set($orig['veg_id'], 0, 8);
        $form($admin, 'on');
        ok((int)stockRow($pdo, $tid)['is_available'] === 0, 'a vegetable with no stock was marked in stock');
        fs_stock_set($orig['veg_id'], 5, 8);
        ok((int)stockRow($pdo, $tid)['is_available'] === 1, 'adding stock did not switch it back on');
        $form($admin, 'off');
        fs_stock_set($orig['veg_id'], 6, 8);
        ok((int)stockRow($pdo, $tid)['is_available'] === 0, 'adding stock overrode "out of stock" set by hand');
        $form($admin, 'on');
        ok((int)stockRow($pdo, $tid)['is_available'] === 1, 'could not mark it in stock again');
        fs_stock_set($orig['veg_id'], 20, 8);
        // saving the price, or only the minimum, leaves the count alone
        $save = fn(array $b) => $admin->req('POST', '/api/vegetables.php?action=update', array_merge(['id' => $tid, 'name' => 'Tomato', 'price' => (float)$GLOBALS['tomato']['price'], 'unit' => 'Kg'], $b));
        $save([]);
        $save(['low_stock_at' => 2]);
        $row = stockRow($pdo, $tid);
        ok((float)$row['stock_qty'] === 20.0 && (float)$row['low_stock_at'] === 2.0, 'saving the vegetable changed the count: ' . json_encode($row));
        $form((new Client($BASE))->withCsrf(), 'uncount');
        $pdo->prepare("UPDATE admins SET role='order_manager' WHERE username=?")->execute(['invpage_admin']);
        $form($admin, 'uncount');
        ok((float)stockRow($pdo, $tid)['stock_qty'] === 20.0, 'a visitor or an order manager changed the stock');
        $pdo->prepare("UPDATE admins SET role='full_admin' WHERE username=?")->execute(['invpage_admin']);
        $page = $admin->req('GET', '/admin/vegetables.php')[3];
        ok(strpos($page, 'role="switch"') !== false && strpos($page, 'data-unlimit checked') !== false, 'a limited vegetable has no switch or no ticked limit');
        ok(strpos($page, 'Not counted') === false && strpos($page, 'To buy for tomorrow') !== false, 'the old wording is back, or the buying list is gone');
        $form($admin, 'uncount');
        ok(stockRow($pdo, $tid)['stock_qty'] === null, 'removing the limit did not work');
    } finally {
        $pdo->exec("UPDATE vegetables SET stock_qty=NULL, low_stock_at=NULL, stock_off=0, is_available=" . (int)$orig['is_available'] . ", max_qty=" . (int)$orig['max_qty'] . " WHERE id=$tid");
        $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['invpage_admin']);
    }
});

t('customer log out: the customer is signed out, an admin in the same browser stays signed in', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'both_admin', 'Both#Test-12345');
    publicUser($pdo, 'both_u@example.test', 'Both#Pass1');
    try {
        $c = adminLogin($BASE, 'both_admin', 'Both#Test-12345')->withCsrf();
        $login = fn() => $c->req('POST', '/api/public-auth.php', http_build_query(['action' => 'public_login', 'email' => 'both_u@example.test', 'password' => 'Both#Pass1']), ['Content-Type: application/x-www-form-urlencoded'], false);
        $login();
        // My Account opens for guests too: a member's page is the one carrying their details
        $member = fn(Client $x) => strpos($x->req('GET', '/my-account.php')[3], 'both_u@example.test') !== false;
        ok($member($c) && $c->req('GET', '/admin/stock.php')[0] === 200, 'setup: not signed in to both');
        $c->req('GET', '/api/public-auth.php?action=logout');
        ok(!$member($c), 'the customer is still signed in after Log out');
        ok($c->req('GET', '/admin/stock.php')[0] === 200, 'signing out as a customer also signed the admin out');
        // and someone who is only a customer is left with nothing
        $u = (new Client($BASE))->withCsrf();
        $u->req('POST', '/api/public-auth.php', http_build_query(['action' => 'public_login', 'email' => 'both_u@example.test', 'password' => 'Both#Pass1']), ['Content-Type: application/x-www-form-urlencoded'], false);
        $u->req('GET', '/api/public-auth.php?action=logout');
        ok(!$member($u) && $u->req('GET', '/admin/index.php')[0] === 302, 'a customer who logged out is still let in somewhere');
    } finally {
        $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['both_admin']);
        $pdo->prepare('DELETE FROM public_users WHERE email=?')->execute(['both_u@example.test']);
    }
});

t('admin phone layout: compact styles are in, orders has a Filters button, inventory rows open on a tap', function () use ($BASE, $pdo) {
    $css = file_get_contents(BASEPATH_T . '/assets/css/fs-admin.css');
    ok(strpos($css, 'Phone layout') !== false && strpos($css, '.orders-filters:not(.open) select') !== false, 'the phone layout styles are missing');
    ensureAdmin($pdo, 'compact_admin', 'Compact#Test-12345');
    try {
        $admin = adminLogin($BASE, 'compact_admin', 'Compact#Test-12345');
        $orders = $admin->req('GET', '/admin/orders.php')[3];
        ok(strpos($orders, 'class="of-more"') !== false && strpos($orders, 'class="orders-filters"') !== false, 'no Filters button, or the filters start open');
        ok(strpos($admin->req('GET', '/admin/orders.php?pay=cash')[3], 'class="orders-filters open"') !== false, 'a chosen filter is hidden');
        $inv = $admin->req('GET', '/admin/vegetables.php')[3];
        ok(strpos($inv, '<details class="inv-more">') !== false && strpos($inv, '<details class="inv-more" open') === false, 'inventory rows do not start closed');
    } finally {
        $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['compact_admin']);
    }
});

t('custom access: the owner ticks what each person may do, and the server holds them to it', function () use ($BASE, $pdo) {
    $names = ['acc_boss', 'acc_keeper', 'acc_desk', 'acc_price'];
    $drop = fn() => $pdo->prepare('DELETE FROM admins WHERE username IN (?,?,?,?)')->execute($names);
    ensureAdmin($pdo, 'acc_boss', 'Access#Test-12345'); $pdo->prepare('DELETE FROM admins WHERE username IN (?,?,?)')->execute(array_slice($names, 1));
    $veg = $pdo->query('SELECT * FROM vegetables WHERE id=' . (int)$GLOBALS['tomato']['id'])->fetch(PDO::FETCH_ASSOC);
    try {
        $boss = adminLogin($BASE, 'acc_boss', 'Access#Test-12345');
        $team = fn(array $f) => $boss->req('POST', '/admin/team.php', http_build_query($f), ['Content-Type: application/x-www-form-urlencoded'], false);
        $row = fn(string $u) => $pdo->query("SELECT id, role, access FROM admins WHERE username=" . $pdo->quote($u))->fetch(PDO::FETCH_ASSOC);
        $team(['do' => 'create', 'username' => 'acc_keeper', 'password' => 'Longenough-123', 'access' => ['stock', 'prices', 'team', 'owner']]);
        $k = $row('acc_keeper');
        ok($k && $k['access'] === 'stock,prices' && $k['role'] === 'delivery', 'the stock keeper was not saved with just stock and prices: ' . json_encode($k));
        ownPasswordSet($pdo, 'acc_keeper');
        $keeper = adminLogin($BASE, 'acc_keeper', 'Longenough-123');
        foreach (['/admin/inventory.php', '/admin/vegetables.php', '/admin/security.php'] as $p) { [$s] = $keeper->req('GET', $p); ok($s === 200, "$p HTTP $s for the stock keeper"); }
        foreach (['/admin/orders.php', '/admin/delivery.php', '/admin/customers.php', '/admin/settings.php', '/admin/reports.php', '/admin/team.php', '/admin/activity.php', '/admin/offers.php', '/admin/carts.php'] as $p) { [$s] = $keeper->req('GET', $p); ok($s === 403, "$p HTTP $s for the stock keeper"); }
        [$s, , , $home] = $keeper->req('GET', '/admin/index.php');
        ok($s === 200 && strpos($home, 'Prices and stock') !== false && strpos($home, 'href="orders.php') === false && strpos($home, 'Latest orders') === false && strpos($home, 'Delivered sales') === false && strpos($home, 'href="settings.php') === false, 'the home screen shows things the stock keeper may not use');
        foreach (['list', 'dashboard_stats', 'export_csv'] as $act) { [$s] = $keeper->req('GET', '/api/admin-orders.php?action=' . $act); ok($s === 403, "admin-orders $act HTTP $s for the stock keeper"); }

        // prices without stock: the count cannot be changed
        $team(['do' => 'create', 'username' => 'acc_price', 'password' => 'Longenough-123', 'access' => ['prices']]);
        ownPasswordSet($pdo, 'acc_price');
        $pricer = adminLogin($BASE, 'acc_price', 'Longenough-123');
        [, , $r] = $pricer->req('POST', '/api/vegetables.php?action=update', ['id' => (int)$veg['id'], 'name' => $veg['name'], 'price' => (float)$veg['price'], 'unit' => $veg['unit'], 'image_url' => (string)$veg['image_url'], 'stock_qty' => 777]);
        ok(!empty($r['success']) && (string)$pdo->query('SELECT stock_qty FROM vegetables WHERE id=' . (int)$veg['id'])->fetchColumn() === (string)$veg['stock_qty'], 'someone without stock access changed a stock count');

        // a change of access applies at the next request
        $team(['do' => 'access', 'id' => (int)$k['id'], 'access' => ['orders']]);
        [$s] = $keeper->req('GET', '/admin/orders.php'); ok($s === 200, "new access not applied (orders HTTP $s)");
        [$s] = $keeper->req('GET', '/admin/inventory.php'); ok($s === 403, "old access not removed (inventory HTTP $s)");
        [$s] = $keeper->req('POST', '/api/vegetables.php?action=toggle', ['id' => (int)$veg['id']]); ok($s === 403, "vegetable switched without access (HTTP $s)");
        $team(['do' => 'access', 'id' => (int)$k['id']]);
        ok($row('acc_keeper')['access'] === 'orders', 'saving nothing ticked changed the access');

        // refunds and revenue are separate permissions
        $team(['do' => 'create', 'username' => 'acc_desk', 'password' => 'Longenough-123', 'role' => 'order_manager']);
        ownPasswordSet($pdo, 'acc_desk');
        $desk = adminLogin($BASE, 'acc_desk', 'Longenough-123');
        [$s] = $desk->req('POST', '/api/admin-orders.php?action=refund', ['order_id' => 'ORD-NONE', 'amount' => 1, 'reason' => 'x', 'method' => 'cash']); ok($s === 403, "an order manager reached refunds (HTTP $s)");
        [, , $st] = $desk->req('GET', '/api/admin-orders.php?action=dashboard_stats'); ok(array_key_exists('total_revenue', $st) && $st['total_revenue'] === null, 'revenue is shown without the reports permission');
        $team(['do' => 'access', 'id' => (int)$row('acc_desk')['id'], 'access' => ['orders', 'refunds']]);
        [$s] = $desk->req('POST', '/api/admin-orders.php?action=refund', ['order_id' => 'ORD-NONE', 'amount' => 1, 'reason' => 'x', 'method' => 'cash']); ok($s === 200, "refund permission not honoured (HTTP $s)");

        // the shop switch belongs to shop settings
        [$s] = adminForm($desk, '/admin/index.php', ['do' => 'close_shop']); ok($s === 403, "someone without settings closed the shop (HTTP $s)");
    } finally {
        $pdo->prepare('UPDATE vegetables SET is_available=?, stock_qty=? WHERE id=?')->execute([$veg['is_available'], $veg['stock_qty'], $veg['id']]);
        $drop();
    }
});
t('my account: each person can change their own password, only with the current one', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'pw_admin', 'Pass#Test-12345');
    try {
        $a = adminLogin($BASE, 'pw_admin', 'Pass#Test-12345');
        $a->req('GET', '/admin/security.php');
        adminForm($a, '/admin/security.php', ['act' => 'password', 'password' => 'wrong-password', 'new_password' => 'Newer#Test-12345']);
        ok(adminLogin($BASE, 'pw_admin', 'Pass#Test-12345')->req('GET', '/admin/index.php')[0] === 200, 'the password changed without the current one');
        adminForm($a, '/admin/security.php', ['act' => 'password', 'password' => 'Pass#Test-12345', 'new_password' => 'Newer#Test-12345']);
        ok(adminLogin($BASE, 'pw_admin', 'Newer#Test-12345')->req('GET', '/admin/index.php')[0] === 200, 'the new password does not work');
    } finally {
        $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['pw_admin']);
    }
});

t('team: a new or reset password must be replaced by the person, a reset signs them out, and only admins reset by email', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'first_boss', 'First#Test-12345');
    $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['first_staff']);
    try {
        $boss = adminLogin($BASE, 'first_boss', 'First#Test-12345');
        adminForm($boss, '/admin/team.php', ['do' => 'create', 'username' => 'first_staff', 'password' => 'Given-pass-123', 'role' => 'order_manager']);
        $row = fn() => $pdo->query("SELECT id, role, access, must_change, password_hash, reset_hash FROM admins WHERE username='first_staff'")->fetch(PDO::FETCH_ASSOC);
        ok($row() && (int)$row()['must_change'] === 1 && $row()['access'] === null, 'a new person was not asked to set a password: ' . json_encode($row()));
        $staff = adminLogin($BASE, 'first_staff', 'Given-pass-123');
        foreach (['/admin/orders.php', '/admin/index.php', '/admin/security.php', '/admin/phone-order.php'] as $path) {
            [$s, $h] = $staff->req('GET', $path);
            ok($s === 302 && stripos($h, 'new-password.php') !== false, "$path opened before the password was set (HTTP $s)");
        }
        [$s] = $staff->req('GET', '/api/admin-orders.php?action=list'); ok($s === 403, "the orders API answered before the password was set (HTTP $s)");
        $set = fn(string $a, string $b) => adminForm($staff, '/admin/new-password.php', ['password' => $a, 'confirm' => $b]);
        $set('Given-pass-123', 'Given-pass-123'); ok((int)$row()['must_change'] === 1, 'the given password was accepted again');
        $set('My-own-pass-123', 'My-own-pass-124'); ok((int)$row()['must_change'] === 1, 'two different passwords were accepted');
        [$s, $h] = $set('My-own-pass-123', 'My-own-pass-123');
        ok($s === 302 && stripos($h, 'index.php') !== false && (int)$row()['must_change'] === 0, "the new password was not saved (HTTP $s)");
        [$s] = $staff->req('GET', '/admin/orders.php'); ok($s === 200, "orders HTTP $s after setting the password");
        fs_admin_request_reset('first_staff');
        ok($row()['reset_hash'] === null, 'a staff account got a reset link by email');
        adminForm($boss, '/admin/team.php', ['do' => 'password', 'id' => (int)$row()['id'], 'password' => 'Reset-pass-123']);
        ok((int)$row()['must_change'] === 1 && password_verify('Reset-pass-123', $row()['password_hash']), 'the admin reset did not work');
        [$s, $h] = $staff->req('GET', '/admin/orders.php');
        ok($s === 302 && stripos($h, 'login.php') !== false, "the old sign-in survived a password reset (HTTP $s)");
        adminForm($boss, '/admin/team.php', ['do' => 'access', 'id' => (int)$row()['id'], 'role' => 'full_admin']);
        ok($row()['role'] === 'full_admin' && $row()['access'] === null, 'a person could not be made an admin');
    } finally {
        $pdo->prepare('DELETE FROM admins WHERE username IN (?,?)')->execute(['first_boss', 'first_staff']);
    }
});
t('phone order: needs an admin sign-in with orders, is never put on a customer account, and is logged', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'phone_boss', 'Phone#Test-12345');
    try {
        $body = order(['customer_phone' => '9000000093', 'phone_order' => true]);
        [$s, , $j] = (new Client($BASE))->withCsrf()->req('POST', '/api/place-order.php', $body);
        ok($s === 403 && empty($j['success']), "a visitor placed a phone order (HTTP $s)");
        publicUser($pdo, 'phone_both@example.test', 'Phone#Own-12345');
        $admin = adminLogin($BASE, 'phone_boss', 'Phone#Test-12345');
        $admin->req('POST', '/api/public-auth.php', 'action=public_login&email=phone_both%40example.test&password=Phone%23Own-12345', ['Content-Type: application/x-www-form-urlencoded'], false);
        [, , $j] = $admin->req('POST', '/api/place-order.php', $body);
        ok(!empty($j['success']), 'the phone order failed: ' . json_encode($j));
        ok(strpos(orderOwner($pdo, $j['order_id']), 'GUEST-') === 0, 'the phone order went to a customer account');
        $q = $pdo->prepare("SELECT actor FROM audit_log WHERE action='order.phone' AND target=?"); $q->execute([$j['order_id']]);
        ok($q->fetchColumn() === 'phone_boss', 'the phone order was not logged under the staff name');
        [, , , $html] = $admin->req('GET', '/admin/phone-order.php');
        ok(strpos($html, 'id="poForm"') !== false, 'the phone order screen is missing');
        [, , $who] = $admin->req('GET', '/admin/phone-order.php?lookup=9000000093');
        ok(!empty($who['found']) && $who['name'] === 'Sec Test' && $who['area'] === 'Tilak Nagar', 'a returning caller was not found: ' . json_encode($who));
        $pdo->prepare("UPDATE admins SET role='delivery' WHERE username=?")->execute(['phone_boss']);
        [$s] = $admin->req('POST', '/api/place-order.php', $body);
        ok($s === 403, "a delivery person placed a phone order (HTTP $s)");
    } finally {
        $pdo->exec("DELETE FROM orders WHERE contact='9000000093'");
        $pdo->exec("DELETE FROM public_users WHERE email='phone_both@example.test'");
        $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['phone_boss']);
    }
});
t('vegetables: the price saves on its own and the admin sets the order customers see', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'order_boss', 'Order#Test-12345');
    $before = $pdo->query('SELECT id, price, sort_order, name FROM vegetables ORDER BY sort_order, id')->fetchAll(PDO::FETCH_ASSOC);
    try {
        $admin = adminLogin($BASE, 'order_boss', 'Order#Test-12345');
        $first = $before[0];
        [, , $r] = $admin->req('POST', '/api/vegetables.php?action=price', ['id' => (int)$first['id'], 'price' => 47.5]);
        $now = $pdo->query('SELECT price, name FROM vegetables WHERE id=' . (int)$first['id'])->fetch(PDO::FETCH_ASSOC);
        ok(!empty($r['success']) && (float)$now['price'] === 47.5 && $now['name'] === $first['name'], 'the price was not saved: ' . json_encode($r));
        [, , $r] = $admin->req('POST', '/api/vegetables.php?action=price', ['id' => (int)$first['id'], 'price' => 0]);
        ok(empty($r['success']), 'a price of zero was accepted');
        $ids = array_reverse(array_map(fn($v) => (int)$v['id'], $before));
        $order = array_map(fn($id, $i) => ['id' => $id, 'sort_order' => $i + 1], $ids, array_keys($ids));
        [, , $r] = $admin->req('POST', '/api/vegetables.php?action=reorder', ['order' => $order]);
        [, , $list] = (new Client($BASE))->req('GET', '/api/vegetables.php?action=list');
        ok(!empty($r['success']) && array_map(fn($v) => (int)$v['id'], $list['vegetables']) === $ids, 'the shop does not show the new order');
        [$s] = (new Client($BASE))->withCsrf()->req('POST', '/api/vegetables.php?action=reorder', ['order' => $order]);
        ok($s === 403, "a visitor reordered the shop (HTTP $s)");
        [, , , $html] = $admin->req('GET', '/admin/vegetables.php');
        ok(strpos($html, 'id="arrList"') !== false && strpos($html, 'data-price-form') !== false, 'the screen has no arrange list or price boxes');
    } finally {
        foreach ($before as $v) $pdo->prepare('UPDATE vegetables SET price=?, sort_order=? WHERE id=?')->execute([$v['price'], $v['sort_order'], $v['id']]);
        $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['order_boss']);
    }
});

t('10 kg is the most of one Kg vegetable in an order: new, renamed lines, changed orders and the admin limit', function () use ($BASE, $pdo, $tomato) {
    ensureAdmin($pdo, 'kg_boss', 'Kilo#Test-12345');
    $row = $pdo->query('SELECT * FROM vegetables WHERE id=' . (int)$tomato['id'])->fetch(PDO::FETCH_ASSOC);
    try {
        $admin = adminLogin($BASE, 'kg_boss', 'Kilo#Test-12345');
        $pdo->exec('UPDATE vegetables SET max_qty=100, stock_qty=NULL, is_available=1 WHERE id=' . (int)$row['id']);
        $line = fn($id, $qty) => ['id' => $id, 'name' => 'Tomato', 'qty' => $qty, 'unit' => 'Kg', 'price' => 40];
        $place = fn(array $items) => (new Client($BASE))->withCsrf()->req('POST', '/api/place-order.php', order(['items' => $items, 'customer_phone' => '9000000092']))[2];
        $r = $place([$line((int)$row['id'], 11)]); ok(empty($r['success']), '11 kg was accepted: ' . json_encode($r));
        $r = $place([$line((int)$row['id'], 6), $line($row['veg_id'], 6)]); ok(empty($r['success']), '12 kg in two differently named lines was accepted');
        $r = $place([$line($row['veg_id'], 10)]); ok(!empty($r['success']), '10 kg was refused: ' . json_encode($r));
        $change = fn(array $items) => $admin->req('POST', '/api/admin-orders.php?action=change_items', ['order_id' => $r['order_id'], 'items' => $items])[2];
        $c = $change([['id' => $row['veg_id'], 'qty' => 15]]); ok(empty($c['success']), 'a changed order took 15 kg');
        $c = $change([['id' => $row['veg_id'], 'qty' => 8], ['id' => (string)$row['id'], 'qty' => 8]]); ok(empty($c['success']), 'a changed order took 16 kg as two lines');
        $c = $change([['id' => $row['veg_id'], 'qty' => 9]]); ok(!empty($c['success']), 'a normal change failed: ' . json_encode($c));
        [, , $list] = (new Client($BASE))->req('GET', '/api/vegetables.php?action=list');
        $shown = array_values(array_filter($list['vegetables'], fn($v) => (int)$v['id'] === (int)$row['id']))[0]['max_qty'];
        ok((int)$shown === 10, "the shop was told the limit is $shown");
        $admin->req('POST', '/api/vegetables.php?action=update', ['id' => (int)$row['id'], 'name' => $row['name'], 'price' => (float)$row['price'], 'unit' => 'Kg', 'max_qty' => 25]);
        ok((int)$pdo->query('SELECT max_qty FROM vegetables WHERE id=' . (int)$row['id'])->fetchColumn() === 10, 'the admin could save a Kg limit above 10');
    } finally {
        $pdo->prepare('UPDATE vegetables SET name=?, price=?, unit=?, max_qty=?, stock_qty=?, is_available=? WHERE id=?')
            ->execute([$row['name'], $row['price'], $row['unit'], $row['max_qty'], $row['stock_qty'], $row['is_available'], $row['id']]);
        $pdo->exec("DELETE FROM orders WHERE contact='9000000092'");
        $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['kg_boss']);
    }
});

t('admin Home shows the newest unconfirmed order first', function () use ($BASE, $pdo) {
    ensureAdmin($pdo, 'sectest_admin', 'Sec#Test-12345');
    ownPasswordSet($pdo, 'sectest_admin');
    $guest = (new Client($BASE))->withCsrf();
    [, , $older] = $guest->req('POST', '/api/place-order.php', order());
    sleep(1);
    [, , $newer] = $guest->req('POST', '/api/place-order.php', order());
    ok(!empty($older['success']) && !empty($newer['success']), 'setup orders failed: ' . json_encode([$older, $newer]));
    [, , , $html] = adminLogin($BASE, 'sectest_admin', 'Sec#Test-12345')->req('GET', '/admin/index.php');
    preg_match_all('/<li data-order="([^"]+)"/', $html, $cards);
    ok(($cards[1][0] ?? '') === $newer['order_id'] && ($cards[1][1] ?? '') === $older['order_id'], 'Home starts with ' . json_encode($cards[1] ?? []));
    $pdo->prepare('DELETE FROM orders WHERE order_id IN (?, ?)')->execute([$older['order_id'], $newer['order_id']]);
});

t('staff alerts: only a signed-in admin can sign a phone up, and each role gets its own alerts', function () use ($BASE, $pdo) {
    require_once BASEPATH_T . '/includes/staff_push.php';
    $key = ['p256dh' => 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4', 'auth' => 'BTBZMqHH6r4Tts7J_aSIgg'];
    $ends = [];
    foreach (['boss', 'rider', 'guest'] as $who) $ends[$who] = 'https://fcm.googleapis.com/fcm/send/staff-' . $who . '-' . bin2hex(random_bytes(4));
    $sub = fn(Client $c, string $who) => $c->req('POST', '/api/push.php?action=subscribe', ['endpoint' => $ends[$who], 'keys' => $key, 'staff' => true]);
    $phones = function (string $kind, int $except = 0) use ($ends) {
        $mine = array_values(array_filter(array_column(fs_staff_phones(fs_staff_wants($kind), $except), 'endpoint'), fn($e) => in_array($e, $ends, true)));
        return array_map(fn($e) => array_search($e, $ends, true), $mine);
    };
    try {
        ensureAdmin($pdo, 'push_boss', 'Sec#Test-12345'); ensureAdmin($pdo, 'push_rider', 'Sec#Test-12345');
        $pdo->exec("UPDATE admins SET role='delivery', access=NULL WHERE username='push_rider'");
        ownPasswordSet($pdo, 'push_boss', 'push_rider');
        [$s] = $sub((new Client($BASE))->withCsrf(), 'guest'); ok($s === 403, "a visitor signed up for staff alerts (HTTP $s)");
        $boss = adminLogin($BASE, 'push_boss', 'Sec#Test-12345'); $rider = adminLogin($BASE, 'push_rider', 'Sec#Test-12345');
        [$s1, , $j1] = $sub($boss, 'boss'); [$s2, , $j2] = $sub($rider, 'rider');
        ok(!empty($j1['success']) && !empty($j2['success']), "staff could not sign up (HTTP $s1, $s2)");
        ok($phones('staff-order') === ['boss'], 'order alerts went to ' . json_encode($phones('staff-order')));
        ok($phones('staff-delivery') === ['rider'], 'stop alerts went to ' . json_encode($phones('staff-delivery')));
        $bossId = (int)$pdo->query("SELECT id FROM admins WHERE username='push_boss'")->fetchColumn();
        ok($phones('staff-order', $bossId) === [], 'the person who did it was alerted about it');
        $pdo->prepare('UPDATE admins SET password_hash=? WHERE username=?')->execute([password_hash('Changed#Pass-1', PASSWORD_BCRYPT), 'push_rider']);
        ok($phones('staff-delivery') === [], 'a phone kept getting alerts after its password was reset');
        $boss->req('POST', '/api/push.php?action=staff_off', ['endpoint' => $ends['boss']]);
        ok($phones('staff-order') === [], 'a signed-out phone still gets alerts');
        $msg = fs_staff_message(['order_id' => 'ORD-1', 'hotel_name' => 'A', 'contact' => '1', 'delivery_area' => 'Tilak Nagar', 'total' => '265.00', 'delivery_date' => '2026-12-24', 'items_text' => 'Onion 7kg'], 'new');
        ok($msg['title'] === 'New order Rs 265' && $msg['kind'] === 'staff-order' && strpos($msg['body'], 'Onion 7kg') !== false, 'the new order alert reads ' . json_encode($msg));
        [, , , $home] = $boss->req('GET', '/admin/index.php');
        ok(strpos($home, 'assets/js/admin-push.js') !== false && strpos($home, 'id="staffAlertBar"') !== false && strpos($home, '"kind":"orders"') !== false, 'admin Home does not offer alerts');
    } finally {
        foreach ($ends as $e) $pdo->prepare('DELETE FROM push_subscriptions WHERE endpoint_hash=?')->execute([hash('sha256', $e)]);
        $pdo->prepare("DELETE FROM admins WHERE username IN ('push_boss','push_rider')")->execute();
    }
});

t('the admin installs as its own app, apart from the shop', function () use ($BASE) {
    $shop = json_decode(file_get_contents(BASEPATH_T . '/manifest.json'), true);
    $app = json_decode(file_get_contents(BASEPATH_T . '/admin/manifest.json'), true);
    ok($app && $app['id'] === '/admin/' && $app['scope'] === './' && $app['name'] !== $shop['name'] && $app['short_name'] !== $shop['short_name'], 'the admin app is not told apart from the shop');
    foreach ($app['icons'] as $i) {
        $file = BASEPATH_T . '/admin/' . strtok($i['src'], '?');
        $size = is_file($file) ? getimagesize($file) : false;
        ok($size && $size[0] . 'x' . $size[1] === $i['sizes'] && strpos($i['src'], 'admin-') !== false, 'an admin icon is missing or the wrong size: ' . $i['src']);
    }
    [$st, , , $login] = (new Client($BASE))->req('GET', '/admin/login.php');
    ok($st === 200 && strpos($login, 'admin/manifest.json') !== false && strpos($login, 'data-admin-install-btn') !== false && strpos($login, 'admin-apple-touch-icon.png') !== false, 'the sign-in page does not offer the admin app');
    [, , , $home] = (new Client($BASE))->req('GET', '/index.php');
    ok(strpos($home, 'admin/manifest.json') === false, 'the shop page points at the admin app');
    ok((new Client($BASE))->req('GET', '/admin/manifest.json')[0] === 200, 'the admin manifest is not served');
});

t('stock book: buying prices give the average, wastage, counts, undo and the profit', function () use ($BASE, $pdo) {
    require_once BASEPATH_T . '/includes/costing.php';
    require_once BASEPATH_T . '/includes/delivery.php';
    // vegetable codes are 10 letters at most
    $id = 'zz' . bin2hex(random_bytes(3)); $name = 'Cost Test ' . substr($id, -6); $oid = 'ORD-COST-' . strtoupper(bin2hex(random_bytes(3)));
    $pdo->prepare("INSERT INTO vegetables (veg_id, name, price, unit, is_available, sort_order) VALUES (?, ?, 40, 'Kg', 1, 999)")->execute([$id, $name]);
    $veg = fn() => $pdo->query("SELECT price, stock_qty FROM vegetables WHERE veg_id = " . $pdo->quote($id))->fetch();
    $rec = fn(string $kind, ?float $qty, ?float $cost = null, ?float $price = null) => fs_stock_record($id, $kind, $qty, $cost, $price, true, '', 'tester');
    $today = fs_today_ist();
    try {
        ok(!$rec('bought', 5.0)[0], 'a purchase without a buying price was accepted');
        $first = $rec('bought', 10.0, 30.0, 45.0);
        ok($first[0] && (float)$veg()['stock_qty'] === 10.0 && (float)$veg()['price'] === 45.0, 'the first purchase did not set stock and selling price: ' . json_encode([$first, $veg()]));
        ok($rec('bought', 10.0, 20.0)[0] && abs(fs_cost_map()[$id] - 25.0) < 0.001, 'the average buying price is wrong');
        $before = fs_profit($today, $today);
        $rec('wasted', 2.0); $rec('counted', 17.0);
        $after = fs_profit($today, $today);
        ok(abs(($after['wasted'] - $before['wasted']) - 50.0) < 0.001 && abs(($after['short'] - $before['short']) - 25.0) < 0.001, 'wastage or the shortage is valued wrong');
        $ids = $pdo->query("SELECT id FROM stock_entries WHERE veg_id = " . $pdo->quote($id) . " ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        ok(!fs_stock_undo((int)$ids[0])[0], 'an older entry was undone out of order');
        ok(fs_stock_undo((int)end($ids))[0] && (float)$veg()['stock_qty'] === 18.0, 'undo did not put the stock back');

        $pdo->prepare("INSERT INTO orders (order_id,hotel_id,hotel_name,contact,delivery_date,delivery_address,items,items_text,subtotal,transport,total,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,'out_for_delivery')")
            ->execute([$oid, 'GUEST-COST', 'Cost Test', '9000000098', $today, 'x', json_encode([['id' => $id, 'name' => $name, 'qty' => 2, 'unit' => 'Kg', 'price' => 45]]), 'x', 90, 10, 100]);
        ok(fs_confirm_delivery($oid, 'cash', '', null, 'tester')[0], 'the order could not be delivered');
        $p = fs_profit($today, $today);
        ok(isset($p['veg'][$name]) && abs($p['veg'][$name]['costed'] - 90) < 0.001 && abs($p['veg'][$name]['cost'] - 50) < 0.001, 'the profit on a delivered order is wrong: ' . json_encode($p['veg'][$name] ?? null));

        // a deleted vegetable's code is not handed to a new one, and a new unit drops the old buying price
        ensureAdmin($pdo, 'code_admin', 'Code#Test-12345');
        $boss = adminLogin($BASE, 'code_admin', 'Code#Test-12345')->withCsrf();
        $make = fn(string $n) => $boss->req('POST', '/api/vegetables.php?action=add', ['name' => $n, 'price' => 40, 'unit' => 'Kg'])[2];
        $one = $make('Code One ' . $id);
        ok(!empty($one['veg_id']), 'could not add a vegetable: ' . json_encode($one));
        fs_stock_record($one['veg_id'], 'bought', 5.0, 30.0, null, false, '', 'tester');
        $boss->req('POST', '/api/vegetables.php?action=update', ['id' => $one['id'], 'name' => 'Code One ' . $id, 'price' => 40, 'unit' => 'Piece', 'image_url' => '']);
        ok(!isset(fs_cost_map()[$one['veg_id']]), 'the price per kg stayed after the unit became Piece');
        $last = (int)$pdo->query('SELECT MAX(id) FROM stock_entries WHERE veg_id = ' . $pdo->quote($one['veg_id']))->fetchColumn();
        ok(!fs_stock_undo($last)[0], 'an entry in kg was undone after the unit changed');
        $boss->req('POST', '/api/vegetables.php?action=delete', ['id' => $one['id']]);
        $two = $make('Code Two ' . $id);
        ok(!empty($two['veg_id']) && $two['veg_id'] !== $one['veg_id'], 'a new vegetable was given the deleted one\'s code and stock history');
        $pdo->prepare('DELETE FROM vegetables WHERE id = ?')->execute([$two['id']]);
        foreach (['veg_costs', 'stock_entries'] as $t) $pdo->prepare("DELETE FROM $t WHERE veg_id = ?")->execute([$one['veg_id']]);
        $pdo->prepare('DELETE FROM admins WHERE username=?')->execute(['code_admin']);

        $id2 = 'zy' . substr($id, 2);
        $pdo->prepare("INSERT INTO vegetables (veg_id, name, price, unit, is_available, sort_order) VALUES (?, ?, 40, 'Kg', 1, 999)")->execute([$id2, 'Undo ' . $name]);
        $state = fn() => $pdo->query('SELECT stock_qty, is_available FROM vegetables WHERE veg_id = ' . $pdo->quote($id2))->fetch(PDO::FETCH_NUM);
        fs_stock_record($id2, 'counted', 0.0, null, null, true, '', 'tester');
        $off = $state();
        fs_stock_undo((int)$pdo->query('SELECT MAX(id) FROM stock_entries WHERE veg_id = ' . $pdo->quote($id2))->fetchColumn());
        ok(!(int)$off[1] && $state()[0] === null && (int)$state()[1] === 1, 'undoing the entry that started a count left the vegetable sold out: ' . json_encode([$off, $state()]));
        foreach (['vegetables', 'veg_costs', 'stock_entries'] as $t) $pdo->prepare("DELETE FROM $t WHERE veg_id = ?")->execute([$id2]);

        [, , , $public] = (new Client($BASE))->req('GET', '/api/vegetables.php?action=list');
        // field names only: the vegetable's own name begins with "Cost"
        ok(strpos($public, $name) !== false && !preg_match('/"[a-z_]*cost[a-z_]*"\s*:/i', $public), 'the public price list carries a buying price');
        [$st] = (new Client($BASE))->req('GET', '/admin/stock.php');
        ok($st === 302, "the stock book opened without signing in (HTTP $st)");
        ensureAdmin($pdo, 'stock_om', 'Sec#Test-12345');
        $pdo->exec("UPDATE admins SET role='order_manager', access=NULL WHERE username='stock_om'"); ownPasswordSet($pdo, 'stock_om');
        [$st2] = adminLogin($BASE, 'stock_om', 'Sec#Test-12345')->req('GET', '/admin/stock.php');
        ok($st2 === 403, "an order manager opened the stock book (HTTP $st2)");
        ensureAdmin($pdo, 'stock_boss', 'Sec#Test-12345'); ownPasswordSet($pdo, 'stock_boss');
        $boss = adminLogin($BASE, 'stock_boss', 'Sec#Test-12345');
        [$s3, , , $page] = $boss->req('GET', '/admin/stock.php');
        ok($s3 === 200 && strpos($page, $name) !== false && strpos($page, 'id="stForm"') !== false, "the stock book did not load (HTTP $s3)");
        [$s4, , , $rep] = $boss->req('GET', '/admin/reports.php');
        ok($s4 === 200 && strpos($rep, 'Profit by vegetable') !== false, "the report has no profit (HTTP $s4)");
    } finally {
        foreach (['vegetables', 'veg_costs', 'stock_entries'] as $t) $pdo->prepare("DELETE FROM $t WHERE veg_id = ?")->execute([$id]);
        $pdo->prepare('DELETE FROM order_costs WHERE order_id = ?')->execute([$oid]);
        $pdo->prepare('DELETE FROM orders WHERE order_id = ?')->execute([$oid]);
        $pdo->exec("DELETE FROM admins WHERE username IN ('stock_om','stock_boss')");
    }
});

echo "\n$passed passed, $failed failed\n";
if ($failed) { echo "Failing: " . implode('; ', $failures) . "\n"; }
exit($failed);
