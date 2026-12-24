<?php
/**
 * FreshSupply - push.php
 * Web push: phone and computer notifications for order updates, offers and announcements.
 * No outside service or library: the keys, the signing (VAPID, RFC 8292) and the encryption (RFC 8291, aes128gcm)
 * are done here with PHP's openssl. The keys are made on first use and kept in admin_settings.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/areas.php';
require_once __DIR__ . '/store.php';

function fs_b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function fs_b64u_dec(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }

function fs_ensure_push(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS push_subscriptions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            endpoint_hash CHAR(64) NOT NULL,
            endpoint TEXT NOT NULL,
            p256dh VARCHAR(120) NOT NULL,
            auth VARCHAR(40) NOT NULL,
            user_id INT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_ok TIMESTAMP NULL DEFAULT NULL,
            UNIQUE KEY uq_endpoint (endpoint_hash), KEY idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // a phone can belong to a customer, to a signed-in staff member, or both
        if (!db()->query("SHOW COLUMNS FROM push_subscriptions LIKE 'admin_id'")->fetch()) {
            db()->exec('ALTER TABLE push_subscriptions ADD COLUMN admin_id INT UNSIGNED NULL, ADD COLUMN admin_mark VARCHAR(24) NULL');
        }
        // a guest has no account: their phone follows the order number instead (no joins with orders)
        db()->exec('CREATE TABLE IF NOT EXISTS push_orders (
            order_id VARCHAR(30) NOT NULL,
            endpoint_hash CHAR(64) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (order_id, endpoint_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('[FreshSupply] push table failed: ' . $e->getMessage());
        return $ok = false;
    }
}

/** Raw 65-byte public point and 32-byte private scalar of a P-256 key resource. */
function fs_ec_raw($key): array {
    $d = openssl_pkey_get_details($key)['ec'];
    return ['pub' => "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT), 'priv' => str_pad($d['d'], 32, "\0", STR_PAD_LEFT)];
}
/** A P-256 public key resource from the raw 65-byte point. */
function fs_ec_public_from_raw(string $point) {
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $point;
    return openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n");
}
/** A P-256 private key resource from the raw scalar and point. */
function fs_ec_private_from_raw(string $d, string $point) {
    $der = hex2bin('30770201010420') . $d . hex2bin('a00a06082a8648ce3d030107a144034200') . $point;
    return openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n");
}
function fs_ec_new() {
    $opts = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
    $k = @openssl_pkey_new($opts);
    if ($k) return $k;
    // Some Windows PHP builds (XAMPP) cannot find openssl.cnf; try the usual places. Hosting servers do not need this.
    foreach (['C:/xampp/apache/conf/openssl.cnf', 'C:/xampp/php/extras/ssl/openssl.cnf', 'C:/xampp/php/extras/openssl/openssl.cnf'] as $cnf) {
        if (is_file($cnf) && ($k = @openssl_pkey_new($opts + ['config' => $cnf]))) return $k;
    }
    return null;
}

/** The server's VAPID keys, made on first use: ['public' => base64url point, 'private' => base64url scalar]. */
function fs_vapid_keys(): ?array {
    $pub = (string)getStoreSetting('vapid_public', '');
    $prv = (string)getStoreSetting('vapid_private', '');
    if ($pub !== '' && $prv !== '') return ['public' => $pub, 'private' => $prv];
    if (!function_exists('openssl_pkey_new')) return null;
    $k = fs_ec_new();
    if (!$k) return null;
    $raw = fs_ec_raw($k);
    $pub = fs_b64u($raw['pub']); $prv = fs_b64u($raw['priv']);
    try {
        $st = db()->prepare('INSERT INTO admin_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        $st->execute(['vapid_public', $pub]); $st->execute(['vapid_private', $prv]);
    } catch (Throwable $e) { return null; }
    return ['public' => $pub, 'private' => $prv];
}

/** DER ECDSA signature to the raw 64 bytes JWT wants. */
function fs_ecdsa_der_to_raw(string $der): string {
    // SEQUENCE { INTEGER r, INTEGER s }: 0x30 len 0x02 rlen r 0x02 slen s (len may take two bytes)
    $o = 2; if (ord($der[1]) & 0x80) $o += ord($der[1]) & 0x7f;
    $rl = ord($der[$o + 1]); $r = substr($der, $o + 2, $rl); $o += 2 + $rl;
    $sl = ord($der[$o + 1]); $s = substr($der, $o + 2, $sl);
    return str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT) . str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
}

/** The Authorization header value for a push service at $endpoint. */
function fs_vapid_header(string $endpoint, array $keys, ?int $now = null): ?string {
    $p = parse_url($endpoint);
    if (empty($p['scheme']) || empty($p['host'])) return null;
    $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $site = (string)(defined('APP_URL') ? APP_URL : '');
    $sub = preg_match('#^https://#', $site) ? $site : 'mailto:' . (defined('SMTP_FROM') && SMTP_FROM ? SMTP_FROM : 'admin@example.com');
    $head = fs_b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $body = fs_b64u(json_encode(['aud' => $aud, 'exp' => ($now ?? time()) + 43200, 'sub' => $sub]));
    $priv = fs_ec_private_from_raw(fs_b64u_dec($keys['private']), fs_b64u_dec($keys['public']));
    if (!$priv || !openssl_sign($head . '.' . $body, $der, $priv, OPENSSL_ALGO_SHA256)) return null;
    return 'vapid t=' . $head . '.' . $body . '.' . fs_b64u(fs_ecdsa_der_to_raw($der)) . ', k=' . $keys['public'];
}

/**
 * Encrypt a payload for one subscription (aes128gcm, RFC 8291). $fixed (tests only) = ['priv' => raw, 'pub' => raw, 'salt' => raw].
 * Returns the request body, or null.
 */
function fs_webpush_encrypt(string $payload, string $uaPublic, string $authSecret, ?array $fixed = null): ?string {
    if (strlen($uaPublic) !== 65 || strlen($authSecret) < 8) return null;
    if ($fixed) { $asPub = $fixed['pub']; $asKey = fs_ec_private_from_raw($fixed['priv'], $fixed['pub']); $salt = $fixed['salt']; }
    else { $asKey = fs_ec_new(); if (!$asKey) return null; $asPub = fs_ec_raw($asKey)['pub']; $salt = random_bytes(16); }
    $uaKey = fs_ec_public_from_raw($uaPublic);
    if (!$uaKey || !$asKey) return null;
    $secret = openssl_pkey_derive($uaKey, $asKey, 32);
    if ($secret === false) return null;
    $prk = hash_hkdf('sha256', $secret, 32, "WebPush: info\0" . $uaPublic . $asPub, $authSecret);
    $cek = hash_hkdf('sha256', $prk, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $prk, 12, "Content-Encoding: nonce\0", $salt);
    $tag = '';
    $ct = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($ct === false) return null;
    return $salt . pack('N', 4096) . chr(65) . $asPub . $ct . $tag;
}

/** Send one notification. Returns the HTTP status (201 = accepted), 0 when it could not be sent. A 404/410 means the subscription is gone. */
function fs_webpush_send(array $sub, array $message, int $ttl = 86400): int {
    $keys = fs_vapid_keys();
    if (!$keys || !function_exists('curl_init')) return 0;
    $body = fs_webpush_encrypt(json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), fs_b64u_dec($sub['p256dh']), fs_b64u_dec($sub['auth']));
    $auth = fs_vapid_header($sub['endpoint'], $keys);
    if ($body === null || $auth === null) return 0;
    $ch = curl_init($sub['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'Content-Length: ' . strlen($body), 'TTL: ' . $ttl, 'Urgency: high', 'Authorization: ' . $auth],
    ]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code;
}

/** Send a notification to subscriptions: all, or only those of the given customers. Dead subscriptions are removed. Returns [sent, failed]. */
function fs_push_notify(array $message, ?array $userIds = null, int $limit = 2000): array {
    if (!fs_ensure_push()) return [0, 0];
    try {
        if ($userIds === null) { $rows = db()->query('SELECT id, endpoint, p256dh, auth FROM push_subscriptions ORDER BY id DESC LIMIT ' . (int)$limit)->fetchAll(); }
        else {
            $userIds = array_values(array_unique(array_map('intval', $userIds)));
            if (!$userIds) return [0, 0];
            $q = db()->prepare('SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE user_id IN (' . implode(',', array_fill(0, count($userIds), '?')) . ') LIMIT ' . (int)$limit);
            $q->execute($userIds); $rows = $q->fetchAll();
        }
    } catch (Throwable $e) { return [0, 0]; }
    return fs_push_send_rows($rows, $message);
}

/** Send one message to these subscription rows. Dead subscriptions are removed. Returns [sent, failed]. */
function fs_push_send_rows(array $rows, array $message): array {
    $sent = 0; $failed = 0;
    foreach ($rows as $r) {
        $code = fs_webpush_send($r, $message);
        if ($code >= 200 && $code < 300) { $sent++; db()->prepare('UPDATE push_subscriptions SET last_ok = NOW() WHERE id = ?')->execute([$r['id']]); }
        else { $failed++; if ($code === 404 || $code === 410) db()->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([$r['id']]); }
    }
    return [$sent, $failed];
}

/** The words for an order update. Returns null for statuses customers are not told about. */
function fs_push_order_message(string $orderId, string $status): ?array {
    if ($status === 'processing') $status = 'confirmed';   // one stage
    $text = [
        'placed'           => ['Order received', 'We have received order ' . $orderId . '. We will confirm it shortly.' . (($due = $status === 'placed' ? fs_order_eta($orderId) : '') !== '' ? ' It should reach you by ' . $due . '.' : '')],
        'confirmed'        => ['Order confirmed', 'We have confirmed order ' . $orderId . ' and will start packing it.'],
        'out_for_delivery' => ['Out for delivery', 'Order ' . $orderId . ' is on its way to you.' . (($eta = $status === 'out_for_delivery' ? fs_order_eta($orderId) : '') !== '' ? ' It should reach you by ' . $eta . '.' : '')],
        'delivered'        => ['Delivered', 'Order ' . $orderId . ' has been delivered. Thank you!'],
        'cancelled'        => ['Order cancelled', 'Order ' . $orderId . ' was cancelled.'],
        'failed'           => ['Order not completed', 'We could not complete order ' . $orderId . '. Please contact us for help.'],
    ][$status] ?? null;
    if (!$text) return null;
    return ['title' => $text[0], 'body' => $text[1], 'url' => 'my-account.php#acc-orders', 'tag' => 'order-' . $orderId, 'kind' => 'order'];
}

/** The words for a refund on an order. */
function fs_push_refund_message(string $orderId, float $amount): array {
    return ['title' => 'Refund issued', 'body' => 'A refund of Rs ' . rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.') . ' for order ' . $orderId . ' has been issued.', 'url' => 'my-account.php#acc-orders', 'tag' => 'refund-' . $orderId, 'kind' => 'order'];
}

/** The phones to tell about one order: the owner's account, and any phone that asked to follow it. */
function fs_push_order_phones(string $orderId, int $userId): array {
    if (!fs_ensure_push()) return [];
    $q = db()->prepare('SELECT endpoint_hash FROM push_orders WHERE order_id = ? LIMIT 20');
    $q->execute([$orderId]);
    $hashes = $q->fetchAll(PDO::FETCH_COLUMN);
    $where = []; $args = [];
    if ($userId > 0) { $where[] = 'user_id = ?'; $args[] = $userId; }
    if ($hashes) { $where[] = 'endpoint_hash IN (' . implode(',', array_fill(0, count($hashes), '?')) . ')'; $args = array_merge($args, $hashes); }
    if (!$where) return [];
    $q = db()->prepare('SELECT id, endpoint, p256dh, auth, user_id FROM push_subscriptions WHERE ' . implode(' OR ', $where) . ' LIMIT 50');
    $q->execute($args);
    return $q->fetchAll();
}

/** Tell the customer about this order: the account that owns it, or the guest phones following it. Safe to call after the response. */
function fs_push_order_update(string $orderId, string $status, ?array $custom = null): void {
    try {
        $msg = $custom ?: fs_push_order_message($orderId, $status);
        if (!$msg) return;
        $q = db()->prepare('SELECT hotel_id FROM orders WHERE order_id = ?'); $q->execute([$orderId]);
        $owner = preg_match('/^PUB(\d+)$/', (string)$q->fetchColumn(), $m) ? (int)$m[1] : 0;
        $phones = fs_push_order_phones($orderId, $owner);
        // The result is written to Admin > Activity so "no notification came" can be traced to its reason
        if (!$phones) {
            fs_push_note($orderId, $msg, $owner ? 'not sent: the customer has no phone with notifications on that is linked to the account'
                                                : 'not sent: a guest order with notifications not turned on');
            return;
        }
        $sent = 0; $failed = 0;
        foreach ($phones as $p) {
            // a guest has no account page: their phone opens Track Order
            $mine = $owner > 0 && (int)$p['user_id'] === $owner;
            [$ok, $bad] = fs_push_send_rows([$p], $mine ? $msg : ['url' => 'track-order.php?order_id=' . rawurlencode($orderId)] + $msg);
            $sent += $ok; $failed += $bad;
        }
        fs_push_note($orderId, $msg, 'sent to ' . $sent . ' phone' . ($sent === 1 ? '' : 's') . ($failed ? ', ' . $failed . ' refused or gone' : ''));
    } catch (Throwable $e) {
        error_log('[FreshSupply] order push failed: ' . $e->getMessage());
    }
}

/** One line in the activity log about a customer notification. */
function fs_push_note(string $orderId, array $msg, string $result): void {
    if (!is_file(__DIR__ . '/audit.php')) return;
    require_once __DIR__ . '/audit.php';
    fs_audit('push.order', $orderId, '"' . ($msg['title'] ?? '') . '" ' . $result, 'system');
}
