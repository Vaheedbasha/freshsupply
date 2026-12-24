<?php
/**
 * FreshSupply - api/push.php
 * Lets a browser turn notifications on or off.
 *   GET  ?action=key          the public key the browser needs to subscribe
 *   POST ?action=subscribe    {endpoint, keys:{p256dh, auth}}  (linked to the customer when signed in)
 *   POST ?action=unsubscribe  {endpoint}
 *   POST ?action=test         {endpoint}  sends one test notification to that phone only, so sound and delivery can be checked
 *   POST ?action=staff_off    {endpoint}  stops staff alerts on that phone (used when signing out of the admin)
 * With {staff: true} and a signed-in admin, subscribe and test are for the staff alerts.
 * The endpoint is a web address WE will post to later, so only the known browser push services are accepted.
 */
header('Content-Type: application/json');
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/push.php';

function fs_push_reply(array $d, int $code = 200): void { http_response_code($code); echo json_encode($d); exit; }

/** Only the push services of the major browsers. */
function fs_push_endpoint_ok(string $e): bool {
    if (strlen($e) > 700 || !preg_match('#^https://#', $e)) return false;
    $host = strtolower((string)parse_url($e, PHP_URL_HOST));
    if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)) return false;
    foreach (['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com', 'push.microsoft.com'] as $ok) {
        if ($host === $ok || substr($host, -strlen('.' . $ok)) === '.' . $ok) return true;
    }
    return false;
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

if ($method === 'GET' && $action === 'key') {
    $k = fs_vapid_keys();
    if (!$k) fs_push_reply(['success' => false, 'message' => 'Notifications are not available.'], 503);
    fs_push_reply(['success' => true, 'key' => $k['public']]);
}

if ($method === 'POST' && in_array($action, ['subscribe', 'unsubscribe', 'test', 'staff_off'], true)) {
    if (!fs_rate_limit('push', fs_client_ip(), 30, 900)) fs_too_many(900);
    $d = json_decode(file_get_contents('php://input'), true) ?: [];
    $endpoint = (string)($d['endpoint'] ?? '');
    if (!fs_push_endpoint_ok($endpoint)) fs_push_reply(['success' => false, 'message' => 'That browser cannot be used for notifications.'], 400);
    if (!fs_ensure_push()) fs_push_reply(['success' => false, 'message' => 'Notifications are not available.'], 503);
    $hash = hash('sha256', $endpoint);
    // Staff alerts are only ever tied to the admin who is signed in right now; the browser cannot name one.
    $staff = null;
    if (!empty($d['staff']) || $action === 'staff_off') {
        $admin = currentAdmin();
        if (!$admin || fs_admin_must_change() || (int)$admin['id'] < 1) fs_push_reply(['success' => false, 'message' => 'Please sign in to the admin again.'], 403);
        $staff = ['id' => (int)$admin['id'], 'mark' => (string)($_SESSION['admin_pwmark'] ?? ''), 'kind' => adminCan('orders') ? 'staff-order' : 'staff-delivery'];
    }
    if ($action === 'staff_off') {
        db()->prepare('UPDATE push_subscriptions SET admin_id = NULL, admin_mark = NULL WHERE endpoint_hash = ?')->execute([$hash]);
        fs_push_reply(['success' => true]);
    }
    if ($action === 'test') {
        if (!fs_rate_limit('push_test', fs_client_ip(), 6, 600)) fs_too_many(600);
        try {
            $q = db()->prepare('SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE endpoint_hash = ?'); $q->execute([$hash]);
            $sub = $q->fetch();
            if (!$sub) fs_push_reply(['success' => false, 'renew' => true, 'message' => 'This phone is not signed up for notifications on our server yet. Send the test once more.']);
            if ($staff) {
                $code = fs_webpush_send($sub, ['title' => 'Test alert', 'body' => 'This is how an alert will reach this phone.', 'url' => 'admin/index.php', 'tag' => 'staff-test', 'kind' => $staff['kind']], 300);
                if ($code >= 200 && $code < 300) fs_push_reply(['success' => true]);
                fs_push_reply(['success' => false, 'message' => 'The phone company\'s notification service did not accept the message (code ' . $code . '). Try again in a minute.']);
            }
            $signedIn = isPublicLoggedIn();
            if ($signedIn) db()->prepare('UPDATE push_subscriptions SET user_id = ? WHERE id = ?')->execute([(int)currentPublicUser()['id'], $sub['id']]);   // link this phone to the customer now
            $code = fs_webpush_send($sub, ['title' => 'Test notification', 'body' => 'If you can see and hear this, order updates will reach you.', 'url' => 'my-account.php', 'tag' => 'test', 'kind' => 'test', 'force' => true], 300);
            if ($code === 404 || $code === 410) { db()->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([$sub['id']]); fs_push_reply(['success' => false, 'renew' => true, 'message' => 'This phone had to be signed up again. Send the test once more.']); }
            if ($code >= 200 && $code < 300) fs_push_reply(['success' => true, 'signed_in' => $signedIn]);
            fs_push_reply(['success' => false, 'message' => 'The phone company\'s notification service did not accept the message (code ' . $code . '). Try again in a minute.']);
        } catch (Throwable $e) {
            error_log('[FreshSupply] push test failed: ' . $e->getMessage());
            fs_push_reply(['success' => false, 'message' => 'Could not send a test. Please try again.'], 500);
        }
    }
    try {
        if ($action === 'unsubscribe') {
            db()->prepare('DELETE FROM push_subscriptions WHERE endpoint_hash = ?')->execute([$hash]);
            fs_push_reply(['success' => true]);
        }
        $p256 = (string)($d['keys']['p256dh'] ?? ''); $auth = (string)($d['keys']['auth'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_\-]{80,120}$/', $p256) || !preg_match('/^[A-Za-z0-9_\-]{16,40}$/', $auth) || strlen(fs_b64u_dec($p256)) !== 65) {
            fs_push_reply(['success' => false, 'message' => 'The notification keys are not valid.'], 400);
        }
        $uid = isPublicLoggedIn() ? (int)currentPublicUser()['id'] : null;
        db()->prepare('INSERT INTO push_subscriptions (endpoint_hash, endpoint, p256dh, auth, user_id, admin_id, admin_mark) VALUES (?,?,?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE endpoint = VALUES(endpoint), p256dh = VALUES(p256dh), auth = VALUES(auth), user_id = COALESCE(VALUES(user_id), user_id),
                       admin_id = COALESCE(VALUES(admin_id), admin_id), admin_mark = COALESCE(VALUES(admin_mark), admin_mark)')
            ->execute([$hash, $endpoint, $p256, $auth, $uid, $staff['id'] ?? null, $staff['mark'] ?? null]);
        // A guest may follow one order: the order number and the phone number it was placed with, as on Track Order
        $following = false;
        if (is_array($d['order'] ?? null)) {
            $oid = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($d['order']['id'] ?? ''));
            $tel = trim((string)($d['order']['phone'] ?? ''));
            if ($oid !== '' && $tel !== '') {
                $q = db()->prepare('SELECT order_id FROM orders WHERE order_id = ? AND contact = ? LIMIT 1');
                $q->execute([$oid, $tel]);
                if (($real = $q->fetchColumn()) !== false) {
                    db()->prepare('INSERT IGNORE INTO push_orders (order_id, endpoint_hash) VALUES (?, ?)')->execute([$real, $hash]);
                    $following = true;
                }
            }
        }
        fs_push_reply(['success' => true, 'following' => $following]);
    } catch (Throwable $e) {
        error_log('[FreshSupply] push subscribe failed: ' . $e->getMessage());
        fs_push_reply(['success' => false, 'message' => 'Could not save that. Please try again.'], 500);
    }
}
fs_push_reply(['success' => false, 'message' => 'Invalid request.'], 400);
