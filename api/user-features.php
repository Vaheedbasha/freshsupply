<?php
/**
 * FreshSupply — api/user-features.php
 * Handles: Saved Addresses, Reviews & Ratings
 */
header('Content-Type: application/json');
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';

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

// ── Update user profile (name, email, phone) ────────────────
if ($method === 'POST' && $action === 'update_profile') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    $name  = htmlspecialchars(strip_tags(trim($data['name']  ?? '')), ENT_QUOTES);
    $email = htmlspecialchars(strip_tags(trim($data['email'] ?? '')), ENT_QUOTES);
    $phone = htmlspecialchars(strip_tags(trim($data['phone'] ?? '')), ENT_QUOTES);

    if (!$name || !$email) {
        echo json_encode(['success' => false, 'message' => 'Name and email are required.']);
        exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email address.']);
        exit;
    }

    try {
        // Check if email already taken by another user
        $stmt = db()->prepare('SELECT id FROM public_users WHERE email = ? AND id != ? LIMIT 1');
        $stmt->execute([$email, $userId]);
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Email already in use by another account.']);
            exit;
        }

        $stmt = db()->prepare('UPDATE public_users SET name = ?, email = ?, phone = ? WHERE id = ?');
        $stmt->execute([$name, $email, $phone, $userId]);

        // Update session
        $_SESSION['pub_user_name']  = $name;
        $_SESSION['pub_user_email'] = $email;
        $_SESSION['pub_user_phone'] = $phone;

        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Could not update profile.']);
    }
    exit;
}

// ══════════════════════════════════════════════════════════════
// SAVED ADDRESSES
// ══════════════════════════════════════════════════════════════

// ── List saved addresses ─────────────────────────────────────
if ($method === 'GET' && $action === 'list_addresses') {
    try {
        $stmt = db()->prepare(
            'SELECT id, label, full_name, address_line1, address_line2, city, state, pincode, phone, is_default, created_at
             FROM user_addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC'
        );
        $stmt->execute([$userId]);
        $addresses = $stmt->fetchAll();
        // Add a computed 'address' field for backward compatibility
        foreach ($addresses as &$a) {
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

    $label       = htmlspecialchars(strip_tags(trim($data['label']        ?? 'Home')), ENT_QUOTES);
    $fullName    = htmlspecialchars(strip_tags(trim($data['full_name']     ?? '')), ENT_QUOTES);
    $addressLine1 = htmlspecialchars(strip_tags(trim($data['address_line1'] ?? '')), ENT_QUOTES);
    $addressLine2 = htmlspecialchars(strip_tags(trim($data['address_line2'] ?? '')), ENT_QUOTES);
    $city        = htmlspecialchars(strip_tags(trim($data['city']          ?? '')), ENT_QUOTES);
    $state       = htmlspecialchars(strip_tags(trim($data['state']         ?? '')), ENT_QUOTES);
    $pincode     = htmlspecialchars(strip_tags(trim($data['pincode']       ?? '')), ENT_QUOTES);
    $phone       = htmlspecialchars(strip_tags(trim($data['phone']         ?? '')), ENT_QUOTES);
    $default     = !empty($data['is_default']);

    if (!$fullName || !$addressLine1 || !$city || !$state || !$pincode) {
        echo json_encode(['success' => false, 'message' => 'Full name, address, city, state and pincode are required.']);
        exit;
    }
    if (!preg_match('/^\d{6}$/', $pincode)) {
        echo json_encode(['success' => false, 'message' => 'Enter a valid 6-digit pincode.']);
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
        echo json_encode(['success' => true, 'id' => db()->lastInsertId()]);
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
    $label       = htmlspecialchars(strip_tags(trim($data['label']        ?? 'Home')), ENT_QUOTES);
    $fullName    = htmlspecialchars(strip_tags(trim($data['full_name']     ?? '')), ENT_QUOTES);
    $addressLine1 = htmlspecialchars(strip_tags(trim($data['address_line1'] ?? '')), ENT_QUOTES);
    $addressLine2 = htmlspecialchars(strip_tags(trim($data['address_line2'] ?? '')), ENT_QUOTES);
    $city        = htmlspecialchars(strip_tags(trim($data['city']          ?? '')), ENT_QUOTES);
    $state       = htmlspecialchars(strip_tags(trim($data['state']         ?? '')), ENT_QUOTES);
    $pincode     = htmlspecialchars(strip_tags(trim($data['pincode']       ?? '')), ENT_QUOTES);
    $phone       = htmlspecialchars(strip_tags(trim($data['phone']         ?? '')), ENT_QUOTES);
    $default     = !empty($data['is_default']);

    if (!$id || !$fullName || !$addressLine1 || !$city || !$state || !$pincode) {
        echo json_encode(['success' => false, 'message' => 'Invalid request. All required fields must be filled.']);
        exit;
    }
    if (!preg_match('/^\d{6}$/', $pincode)) {
        echo json_encode(['success' => false, 'message' => 'Enter a valid 6-digit pincode.']);
        exit;
    }

    try {
        if ($default) {
            db()->prepare('UPDATE user_addresses SET is_default = 0 WHERE user_id = ?')
               ->execute([$userId]);
        }
        $stmt = db()->prepare(
            'UPDATE user_addresses SET label=?, full_name=?, address_line1=?, address_line2=?, city=?, state=?, pincode=?, phone=?, is_default=?
             WHERE id=? AND user_id=?'
        );
        $stmt->execute([$label, $fullName, $addressLine1, $addressLine2, $city, $state, $pincode, $phone, $default ? 1 : 0, $id, $userId]);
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
