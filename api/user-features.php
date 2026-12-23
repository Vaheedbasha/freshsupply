<?php
/**
 * FreshSupply — api/user-features.php
 * Handles: Saved Addresses, Reviews & Ratings
 */
header('Content-Type: application/json');
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/areas.php';
require_once BASEPATH . '/includes/ratings.php';
require_once BASEPATH . '/includes/geo.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// ── Require login for all actions ───────────────────────────
if (!isPublicLoggedIn()) {
    // Return 200 with success:false so unauthenticated requests don't trigger console errors
    echo json_encode(['success' => false, 'message' => 'Login required.']);
    exit;
}

$user   = currentPublicUser();
$userId = (int)$user['id'];

// ══════════════════════════════════════════════════════════════
// USER PROFILE
// ══════════════════════════════════════════════════════════════

// ── Helpers for the account actions below ───────────────────
function acctJson(array $o, int $code = 200): void {
    http_response_code($code);
    echo json_encode($o);
    exit;
}
/** Password attempts on account actions are limited, so a borrowed phone cannot be used to guess it. */
function acctCheckPassword(int $userId, string $password): array {
    if (!fs_rate_limit('acct_pw', $userId . '|' . fs_client_ip(), 8, 900)) fs_too_many(900);
    $q = db()->prepare('SELECT * FROM public_users WHERE id = ? LIMIT 1');
    $q->execute([$userId]);
    $row = $q->fetch();
    return ($row && $password !== '' && password_verify($password, $row['password'])) ? $row : [];
}

// ── Update user profile (name, email, phone) ────────────────
if ($method === 'POST' && $action === 'update_profile') {
    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];

    $name  = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string)($data['name'] ?? '')))), 0, 100);
    $email = strtolower(trim((string)($data['email'] ?? '')));
    $phone = preg_replace('/\D/', '', (string)($data['phone'] ?? ''));

    if ($name === '' || $email === '') acctJson(['success' => false, 'message' => 'Name and email are required.']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) acctJson(['success' => false, 'message' => 'Invalid email address.']);
    if (strlen($phone) < 10 || strlen($phone) > 15) acctJson(['success' => false, 'message' => 'Enter a valid 10-digit phone number.']);

    try {
        $cur = db()->prepare('SELECT email FROM public_users WHERE id = ?');
        $cur->execute([$userId]);
        $oldEmail = (string)$cur->fetchColumn();

        $stmt = db()->prepare('SELECT email, phone FROM public_users WHERE (email = ? OR phone = ?) AND id != ? LIMIT 1');
        $stmt->execute([$email, $phone, $userId]);
        if ($hit = $stmt->fetch()) {
            acctJson(['success' => false, 'message' => $hit['email'] === $email ? 'Email already in use by another account.' : 'That phone number is already used by another account.']);
        }

        // The email is where password-reset links go, so changing it needs the current password.
        $row = null;
        if ($email !== $oldEmail) {
            $given = (string)($data['current_password'] ?? '');
            $row = acctCheckPassword($userId, $given);
            if (!$row) acctJson(['success' => false, 'need_password' => true, 'message' => $given === '' ? 'Enter your current password to change your email.' : 'Your current password is not right.']);
        }

        db()->prepare('UPDATE public_users SET name = ?, email = ?, phone = ? WHERE id = ?')->execute([$name, $email, $phone, $userId]);

        if ($row) { // the saved-login cookie is tied to the email, so give this device a fresh one
            $fresh = db()->prepare('SELECT * FROM public_users WHERE id = ?'); $fresh->execute([$userId]);
            loginPublicUser($fresh->fetch(), !empty($_COOKIE[REMEMBER_COOKIE]));
        } else {
            $_SESSION['pub_user_name']  = $name;
            $_SESSION['pub_user_email'] = $email;
            $_SESSION['pub_user_phone'] = $phone;
        }
        acctJson(['success' => true, 'name' => $name, 'email' => $email, 'phone' => $phone]);
    } catch (Throwable $e) {
        error_log('[FreshSupply] profile update failed: ' . $e->getMessage());
        acctJson(['success' => false, 'message' => 'Could not update profile.']);
    }
}

// ── Change password ─────────────────────────────────────────
// Every other device is signed out (their login is tied to the old password); this one stays signed in.
if ($method === 'POST' && $action === 'change_password') {
    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $old  = (string)($data['current'] ?? '');
    $new  = (string)($data['new'] ?? '');

    if ($old === '' || $new === '') acctJson(['success' => false, 'message' => 'Enter your current and new password.']);
    if (strlen($new) < 8)  acctJson(['success' => false, 'message' => 'New password must be at least 8 characters.']);
    if (strlen($new) > 72) acctJson(['success' => false, 'message' => 'New password can be at most 72 characters.']);
    if ($new === $old)     acctJson(['success' => false, 'message' => 'Choose a password different from your current one.']);

    try {
        if (!acctCheckPassword($userId, $old)) acctJson(['success' => false, 'message' => 'Your current password is not right.']);
        db()->prepare('UPDATE public_users SET password = ?, reset_token = NULL, reset_token_expires = NULL WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_BCRYPT), $userId]);
        $fresh = db()->prepare('SELECT * FROM public_users WHERE id = ?'); $fresh->execute([$userId]);
        loginPublicUser($fresh->fetch(), !empty($_COOKIE[REMEMBER_COOKIE]));
        acctJson(['success' => true, 'message' => 'Password changed. Your other devices have been signed out.']);
    } catch (Throwable $e) {
        error_log('[FreshSupply] sign-in details update failed: ' . $e->getMessage());
        acctJson(['success' => false, 'message' => 'Could not change the password. Please try again.']);
    }
}

// ── Delete account ──────────────────────────────────────────
// Removes the profile, saved addresses and reviews. Past orders stay as shop records (delivery and tax
// history) but are detached from the account, so nothing can sign in to them any more.
if ($method === 'POST' && $action === 'delete_account') {
    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
    try {
        if (!acctCheckPassword($userId, (string)($data['password'] ?? ''))) acctJson(['success' => false, 'message' => 'That password is not right.']);

        $open = db()->prepare("SELECT COUNT(*) FROM orders WHERE hotel_id = ? AND status IN ('pending','confirmed','processing','out_for_delivery')");
        $open->execute([publicOrderKey($userId)]);
        if ((int)$open->fetchColumn() > 0) {
            acctJson(['success' => false, 'message' => 'You have an order that is not delivered yet. Please delete your account after it arrives, or contact us if you need it sooner.']);
        }

        require_once BASEPATH . '/includes/saved_carts.php';
        fs_forget_saved_cart($userId);   // before the transaction: creating the table would end it early
        $rated = fs_ensure_order_rating_columns();   // same reason
        try { db()->prepare('DELETE FROM user_favourites WHERE user_id = ?')->execute([$userId]); } catch (Throwable $e) { /* the old favourites table is gone or never existed */ }
        db()->beginTransaction();
        db()->prepare('DELETE FROM vegetable_reviews WHERE user_id = ?')->execute([$userId]);
        db()->prepare('DELETE FROM user_addresses WHERE user_id = ?')->execute([$userId]);
        if ($rated) db()->prepare('UPDATE orders SET rating = NULL, rating_note = NULL, rated_at = NULL WHERE hotel_id = ?')->execute([publicOrderKey($userId)]);
        db()->prepare("UPDATE orders SET hotel_id = CONCAT('DELETED-', order_id) WHERE hotel_id = ?")->execute([publicOrderKey($userId)]);
        db()->prepare('DELETE FROM public_users WHERE id = ?')->execute([$userId]);
        db()->commit();

        logoutPublicUser();
        session_regenerate_id(true);
        acctJson(['success' => true]);
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('[FreshSupply] account delete failed: ' . $e->getMessage());
        acctJson(['success' => false, 'message' => 'Could not delete the account. Please try again or contact us.']);
    }
}

// ══════════════════════════════════════════════════════════════
// SAVED ADDRESSES
// ══════════════════════════════════════════════════════════════

// ── List saved addresses ─────────────────────────────────────
if ($method === 'GET' && $action === 'list_addresses') {
    try {
        fs_ensure_address_place_columns();
        $stmt = db()->prepare(
            'SELECT *
             FROM user_addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC'
        );
        $stmt->execute([$userId]);
        $addresses = $stmt->fetchAll();
        // Add a computed 'address' field for backward compatibility
        foreach ($addresses as &$a) {
            unset($a['user_id']);
            // older rows were stored with HTML codes; the pages escape the text themselves
            foreach (['label', 'full_name', 'address_line1', 'address_line2', 'city', 'state', 'phone'] as $k) $a[$k] = html_entity_decode((string)$a[$k], ENT_QUOTES);
            $parts = array_filter([$a['address_line1'], $a['address_line2'], $a['city'] . ', ' . $a['state'] . ' - ' . $a['pincode']]);
            $a['address'] = implode(', ', $parts);
        }
        unset($a);
        echo json_encode(['success' => true, 'addresses' => $addresses]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Could not load addresses.']);
    }
    exit;
}

// ── Save a new address (structured format) ────────────────────
if ($method === 'POST' && $action === 'save_address') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    $label       = strip_tags(trim($data['label']        ?? 'Home'));
    $fullName    = strip_tags(trim($data['full_name']     ?? ''));
    $addressLine1 = strip_tags(trim($data['address_line1'] ?? ''));
    $addressLine2 = strip_tags(trim($data['address_line2'] ?? ''));
    $city        = strip_tags(trim($data['city']          ?? ''));
    $state       = strip_tags(trim($data['state']         ?? ''));
    $pincode     = strip_tags(trim($data['pincode']       ?? ''));
    $phone       = strip_tags(trim($data['phone']         ?? ''));
    $default     = !empty($data['is_default']);

    if (!$fullName || !$addressLine1 || !$city || !$state || !$pincode) {
        echo json_encode(['success' => false, 'message' => 'Full name, address, city, state and pincode are required.']);
        exit;
    }
    if (!preg_match('/^\d{6}$/', $pincode)) {
        echo json_encode(['success' => false, 'message' => 'Enter a valid 6-digit pincode.']);
        exit;
    }
    if (!in_array($pincode, fs_allowed_pins(), true)) {
        echo json_encode(['success' => false, 'message' => fs_outside_town_message()]);
        exit;
    }

    try {
        if ($default) {
            db()->prepare('UPDATE user_addresses SET is_default = 0 WHERE user_id = ?')
               ->execute([$userId]);
        }
        $stmt = db()->prepare(
            'INSERT INTO user_addresses (user_id, label, full_name, address_line1, address_line2, city, state, pincode, phone, is_default)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $label, $fullName, $addressLine1, $addressLine2, $city, $state, $pincode, $phone, $default ? 1 : 0]);
        $newId = (int)db()->lastInsertId();
        fs_set_address_place($userId, $newId, (array)$data);
        echo json_encode(['success' => true, 'id' => $newId]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Could not save address.']);
    }
    exit;
}

// ── Update an address (structured format) ─────────────────────
if ($method === 'POST' && $action === 'update_address') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    $id           = (int)($data['id'] ?? 0);
    $label       = strip_tags(trim($data['label']        ?? 'Home'));
    $fullName    = strip_tags(trim($data['full_name']     ?? ''));
    $addressLine1 = strip_tags(trim($data['address_line1'] ?? ''));
    $addressLine2 = strip_tags(trim($data['address_line2'] ?? ''));
    $city        = strip_tags(trim($data['city']          ?? ''));
    $state       = strip_tags(trim($data['state']         ?? ''));
    $pincode     = strip_tags(trim($data['pincode']       ?? ''));
    $phone       = strip_tags(trim($data['phone']         ?? ''));
    $default     = !empty($data['is_default']);

    if (!$id || !$fullName || !$addressLine1 || !$city || !$state || !$pincode) {
        echo json_encode(['success' => false, 'message' => 'Invalid request. All required fields must be filled.']);
        exit;
    }
    if (!preg_match('/^\d{6}$/', $pincode)) {
        echo json_encode(['success' => false, 'message' => 'Enter a valid 6-digit pincode.']);
        exit;
    }
    if (!in_array($pincode, fs_allowed_pins(), true)) {
        echo json_encode(['success' => false, 'message' => fs_outside_town_message()]);
        exit;
    }

    try {
        if ($default) {
            db()->prepare('UPDATE user_addresses SET is_default = 0 WHERE user_id = ?')
               ->execute([$userId]);
        }
        // A different house or street: the old area and pin belong to where it was
        $old = db()->prepare('SELECT address_line1, address_line2, pincode FROM user_addresses WHERE id=? AND user_id=?');
        $old->execute([$id, $userId]);
        $was = $old->fetch();
        if ($was && fs_ensure_address_place_columns()
            && array_map(fn($v) => html_entity_decode((string)$v, ENT_QUOTES), array_values($was)) !== [$addressLine1, $addressLine2, $pincode]) {
            db()->prepare('UPDATE user_addresses SET area = NULL, geo_lat = NULL, geo_lng = NULL, geo_accuracy = NULL, geo_off = 0 WHERE id=? AND user_id=?')->execute([$id, $userId]);
        }
        $stmt = db()->prepare(
            'UPDATE user_addresses SET label=?, full_name=?, address_line1=?, address_line2=?, city=?, state=?, pincode=?, phone=?, is_default=?
             WHERE id=? AND user_id=?'
        );
        $stmt->execute([$label, $fullName, $addressLine1, $addressLine2, $city, $state, $pincode, $phone, $default ? 1 : 0, $id, $userId]);
        fs_set_address_place($userId, $id, (array)$data);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Could not update address.']);
    }
    exit;
}

// ── Keep the area or location pin of a saved address ─────────
if ($method === 'POST' && $action === 'set_address_place') {
    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
    try {
        fs_set_address_place($userId, (int)($data['id'] ?? 0), $data);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Could not update address.']);
    }
    exit;
}

// ── Delete an address ────────────────────────────────────────
if ($method === 'POST' && $action === 'delete_address') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);
    $id   = (int)($data['id'] ?? 0);

    if (!$id) {
        echo json_encode(['success' => false, 'message' => 'Invalid request.']);
        exit;
    }

    try {
        db()->prepare('DELETE FROM user_addresses WHERE id=? AND user_id=?')
           ->execute([$id, $userId]);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Could not delete address.']);
    }
    exit;
}

// ══════════════════════════════════════════════════════════════
// REVIEWS & RATINGS
// ══════════════════════════════════════════════════════════════

// ── List reviews for a vegetable ─────────────────────────────
if ($method === 'GET' && $action === 'get_reviews') {
    $vegId = trim($_GET['veg_id'] ?? '');
    if (!$vegId) {
        echo json_encode(['success' => false, 'message' => 'Vegetable ID required.']);
        exit;
    }
    try {
        $stmt = db()->prepare(
            'SELECT r.rating, r.review, r.created_at, u.name AS user_name
             FROM vegetable_reviews r
             JOIN public_users u ON u.id = r.user_id
             WHERE r.veg_id = ?
             ORDER BY r.created_at DESC LIMIT 20'
        );
        $stmt->execute([$vegId]);
        $reviews = $stmt->fetchAll();

        // Get average rating
        $avg = db()->prepare('SELECT AVG(rating) as avg_rating, COUNT(*) as total
                               FROM vegetable_reviews WHERE veg_id = ?');
        $avg->execute([$vegId]);
        $stats = $avg->fetch();

        echo json_encode([
            'success' => true,
            'reviews' => $reviews,
            'avg_rating' => round((float)$stats['avg_rating'], 1),
            'total_reviews' => (int)$stats['total'],
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Could not load reviews.']);
    }
    exit;
}

// ── Rate a delivered order ───────────────────────────────────
if ($method === 'POST' && $action === 'rate_order') {
    $data    = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $orderId = trim((string)($data['order_id'] ?? ''));
    $rating  = (int)($data['rating'] ?? 0);
    $note    = mb_substr(trim(strip_tags((string)($data['review'] ?? ''))), 0, 500);
    if ($orderId === '' || $rating < 1 || $rating > 5) {
        echo json_encode(['success' => false, 'message' => 'Please tap a star to rate your delivery.']);
        exit;
    }
    try {
        if (!fs_ensure_order_rating_columns()) throw new RuntimeException('no rating columns');
        $own = db()->prepare("SELECT 1 FROM orders WHERE order_id = ? AND hotel_id = ? AND status = 'delivered' LIMIT 1");
        $own->execute([$orderId, publicOrderKey($userId)]);
        if (!$own->fetchColumn()) {
            echo json_encode(['success' => false, 'message' => 'You can rate only your own delivered orders.']);
            exit;
        }
        db()->prepare('UPDATE orders SET rating = ?, rating_note = ?, rated_at = NOW() WHERE order_id = ? AND hotel_id = ?')
            ->execute([$rating, $note !== '' ? $note : null, $orderId, publicOrderKey($userId)]);
        echo json_encode(['success' => true]);
    } catch (Throwable $e) {
        error_log('[FreshSupply] rating failed: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Could not submit rating.']);
    }
    exit;
}

// ── Submit a review ──────────────────────────────────────────
if ($method === 'POST' && $action === 'submit_review') {
    $raw   = file_get_contents('php://input');
    $data  = json_decode($raw, true);

    $vegId    = trim($data['veg_id']   ?? '');
    $orderId  = trim($data['order_id'] ?? '');
    $rating   = (int)($data['rating']  ?? 5);
    $review   = htmlspecialchars(strip_tags(trim($data['review'] ?? '')), ENT_QUOTES);

    if (!$vegId || $rating < 1 || $rating > 5) {
        echo json_encode(['success' => false, 'message' => 'Invalid review data.']);
        exit;
    }

    try {
        // The order must be yours, already confirmed/delivered, and must contain this vegetable.
        $own = db()->prepare('SELECT items_text FROM orders WHERE order_id = ? AND hotel_id = ? AND status IN ("delivered","confirmed") LIMIT 1');
        $own->execute([$orderId, publicOrderKey($userId)]);
        $ownRow = $own->fetch();
        $vn = db()->prepare('SELECT name FROM vegetables WHERE veg_id = ? LIMIT 1');
        $vn->execute([$vegId]);
        $vegName = (string)$vn->fetchColumn();
        if (!$ownRow || $vegName === '' || stripos($ownRow['items_text'], $vegName) === false) {
            echo json_encode(['success' => false, 'message' => 'You can only review items from your own delivered orders.']);
            exit;
        }
        // Check if already reviewed this vegetable in this order
        $stmt = db()->prepare(
            'SELECT id FROM vegetable_reviews WHERE user_id=? AND veg_id=? AND order_id=?'
        );
        $stmt->execute([$userId, $vegId, $orderId]);
        if ($stmt->fetch()) {
            // Update existing review
            db()->prepare(
                'UPDATE vegetable_reviews SET rating=?, review=? WHERE user_id=? AND veg_id=? AND order_id=?'
            )->execute([$rating, $review, $userId, $vegId, $orderId]);
        } else {
            db()->prepare(
                'INSERT INTO vegetable_reviews (user_id, veg_id, order_id, rating, review)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$userId, $vegId, $orderId, $rating, $review]);
        }
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Could not submit review.']);
    }
    exit;
}

// ── Get user's reviewed orders ──────────────────────────────
if ($method === 'GET' && $action === 'reviewable_orders') {
    try {
        $ownerKey = publicOrderKey($userId);
        $stmt = db()->prepare(
            'SELECT order_id, items_text, delivery_date, status
             FROM orders WHERE hotel_id = ? AND status IN ("delivered","confirmed")
             ORDER BY created_at DESC LIMIT 20'
        );
        $stmt->execute([$ownerKey]);
        $orders = $stmt->fetchAll();

        // Get existing reviews
        $revStmt = db()->prepare(
            'SELECT veg_id, rating, review FROM vegetable_reviews WHERE user_id = ?'
        );
        $revStmt->execute([$userId]);
        $existing = [];
        while ($r = $revStmt->fetch()) {
            $existing[$r['veg_id']] = $r;
        }

        foreach ($orders as &$order) {
            $items = [];
            foreach (explode(',', $order['items_text']) as $chunk) {
                $m = [];
                if (preg_match('/^(.+?)\s*-\s*(\d+)\s*(.+)$/', trim($chunk), $m)) {
                    $vegName = trim($m[1]);
                    // Find veg_id by name
                    $vStmt = db()->prepare('SELECT veg_id FROM vegetables WHERE name = ? LIMIT 1');
                    $vStmt->execute([$vegName]);
                    $v = $vStmt->fetch();
                    $vegId = $v ? $v['veg_id'] : '';
                    $items[] = [
                        'name' => $vegName,
                        'veg_id' => $vegId,
                        'reviewed' => isset($existing[$vegId]),
                        'rating' => $existing[$vegId]['rating'] ?? 0,
                        'review_text' => $existing[$vegId]['review'] ?? '',
                    ];
                }
            }
            $order['items'] = $items;
        }
        echo json_encode(['success' => true, 'orders' => $orders]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Could not load orders.']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action.']);
