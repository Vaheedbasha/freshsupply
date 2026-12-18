<?php
/**
 * FreshSupply — api/vegetables.php
 * GET  ?action=list           — public, returns all vegetables (available + unavailable)
 * GET  ?action=active         — public, returns only available vegetables for ordering
 * POST ?action=add            — admin only
 * POST ?action=update         — admin only
 * POST ?action=toggle         — admin only (toggle is_available)
 * POST ?action=reorder        — admin only (update sort_order)
 * POST ?action=delete         — admin only (hard delete — use with care)
 * POST ?action=upload_image   — admin only (file upload)
 */
header('Content-Type: application/json');
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/veg_photos.php';
require_once BASEPATH . '/includes/veg_limits.php';

if (session_status() === PHP_SESSION_NONE) session_start();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$isAdmin = isAdminLoggedIn();

// ── PUBLIC: Fetch vegetables for ordering page ─────────────────
if ($method === 'GET' && in_array($action, ['list', 'active', ''])) {
    try {
        fs_ensure_veg_limit_column();
        $sql = 'SELECT * FROM vegetables ORDER BY sort_order ASC, id ASC';
        $vegetables = db()->query($sql)->fetchAll();
        if ($action === 'active') {
            $vegetables = array_values(array_filter($vegetables, fn($v) => (int)$v['is_available'] === 1));
        }
        echo json_encode(['success' => true, 'vegetables' => $vegetables]);
    } catch (Exception $e) {
        $demoFile = BASEPATH . '/assets/data/vegetables_demo.json';
        if (is_file($demoFile)) {
            $demo = json_decode(file_get_contents($demoFile), true);
            $vegetables = $demo['vegetables'] ?? [];
            if ($action === 'active') {
                $vegetables = array_values(array_filter($vegetables, fn($v) => (int)($v['is_available'] ?? 1) === 1));
            }
            echo json_encode(['success' => true, 'vegetables' => $vegetables, 'demo' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Could not load catalogue.']);
        }
    }
    exit;
}

// ── All actions below require admin ───────────────────────────
if (!$isAdmin) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
    exit;
}

// ── ADD vegetable ─────────────────────────────────────────────
if ($method === 'POST' && $action === 'add') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true) ?: $_POST;

    $name      = trim($data['name']      ?? '');
    $price     = (float)($data['price']  ?? 0);
    $unit      = trim($data['unit']      ?? 'Kg');
    $imageUrl  = trim($data['image_url'] ?? '');
    $available = isset($data['is_available']) ? (int)$data['is_available'] : 1;
    $maxQty    = fs_clean_max_qty($data['max_qty'] ?? FS_DEFAULT_MAX_QTY);

    if (!$name || $price <= 0) {
        echo json_encode(['success' => false, 'message' => 'Name and price are required.']);
        exit;
    }

    try {
        fs_ensure_veg_limit_column();
        // Auto-generate veg_id
        $maxId = db()->query("SELECT MAX(CAST(SUBSTRING(veg_id,2) AS UNSIGNED)) FROM vegetables")->fetchColumn();
        $newNum = str_pad((int)$maxId + 1, 2, '0', STR_PAD_LEFT);
        $vegId  = 'v' . $newNum;

        // Sort at end
        $maxSort = db()->query("SELECT MAX(sort_order) FROM vegetables")->fetchColumn();

        $stmt = db()->prepare(
            'INSERT INTO vegetables (veg_id, name, price, unit, image_url, sort_order, is_available, max_qty)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$vegId, $name, $price, $unit, $imageUrl, (int)$maxSort + 1, $available, $maxQty]);

        echo json_encode(['success' => true, 'veg_id' => $vegId, 'id' => db()->lastInsertId()]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── UPDATE vegetable ──────────────────────────────────────────
if ($method === 'POST' && $action === 'update') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true) ?: $_POST;

    $id       = (int)($data['id']        ?? 0);
    $name     = trim($data['name']       ?? '');
    $price    = (float)($data['price']   ?? 0);
    $unit     = trim($data['unit']       ?? 'Kg');
    $imageUrl = trim($data['image_url']  ?? '');

    if (!$id || !$name || $price <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid data.']);
        exit;
    }

    try {
        fs_ensure_veg_limit_column();
        $stmt = db()->prepare(
            'UPDATE vegetables SET name=?, price=?, unit=?, image_url=? WHERE id=?'
        );
        $stmt->execute([$name, $price, $unit, $imageUrl, $id]);
        if (array_key_exists('max_qty', $data)) {   // older screens do not send it; leave the limit alone then
            db()->prepare('UPDATE vegetables SET max_qty=? WHERE id=?')->execute([fs_clean_max_qty($data['max_qty']), $id]);
        }
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── TOGGLE availability ───────────────────────────────────────
if ($method === 'POST' && $action === 'toggle') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);
    $id   = (int)($data['id'] ?? 0);

    if (!$id) {
        echo json_encode(['success' => false, 'message' => 'Invalid ID.']);
        exit;
    }

    try {
        $stmt = db()->prepare(
            'UPDATE vegetables SET is_available = 1 - is_available WHERE id = ?'
        );
        $stmt->execute([$id]);
        $new = db()->prepare('SELECT is_available FROM vegetables WHERE id = ?');
        $new->execute([$id]);
        $val = $new->fetchColumn();
        echo json_encode(['success' => true, 'is_available' => (int)$val]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── REORDER ───────────────────────────────────────────────────
if ($method === 'POST' && $action === 'reorder') {
    $raw   = file_get_contents('php://input');
    $data  = json_decode($raw, true);
    $order = $data['order'] ?? []; // array of {id, sort_order}

    try {
        $stmt = db()->prepare('UPDATE vegetables SET sort_order = ? WHERE id = ?');
        foreach ($order as $item) {
            $stmt->execute([(int)$item['sort_order'], (int)$item['id']]);
        }
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── UPLOAD IMAGE ──────────────────────────────────────────────
if ($method === 'POST' && $action === 'upload_image') {
    if (empty($_FILES['image'])) {
        echo json_encode(['success' => false, 'message' => 'No file uploaded.']);
        exit;
    }

    $file    = $_FILES['image'];
    $maxSize = 2 * 1024 * 1024; // 2MB
    // Decide the type from the file itself. The name and the MIME type the browser sends are user input.
    $extByMime = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        echo json_encode(['success' => false, 'message' => 'Upload failed. Please try again.']);
        exit;
    }
    if ($file['size'] > $maxSize) {
        echo json_encode(['success' => false, 'message' => 'Max file size is 2MB.']);
        exit;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($extByMime[$mime]) || @getimagesize($file['tmp_name']) === false) {
        echo json_encode(['success' => false, 'message' => 'Only JPG, PNG or WebP pictures are allowed.']);
        exit;
    }

    try {
        [$photoBytes, $photoExt] = fs_photo_shrink((string)file_get_contents($file['tmp_name']), $extByMime[$mime]);
        $relPath = fs_photo_save($photoBytes, $photoExt);
    } catch (Throwable $e) {
        error_log('photo upload: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Could not save the photo. Try a smaller one.']);
        exit;
    }

    // Update vegetable image_url if id provided
    $vegId = (int)($_POST['veg_db_id'] ?? 0);
    if ($vegId) {
        $stmt = db()->prepare('UPDATE vegetables SET image_url = ? WHERE id = ?');
        $stmt->execute([$relPath, $vegId]);
    }

    echo json_encode(['success' => true, 'image_url' => $relPath]);
    exit;
}

// ── DELETE ────────────────────────────────────────────────────
if ($method === 'POST' && $action === 'delete') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);
    $id   = (int)($data['id'] ?? 0);

    if (!$id) {
        echo json_encode(['success' => false, 'message' => 'Invalid ID.']);
        exit;
    }

    try {
        db()->prepare('DELETE FROM vegetables WHERE id = ?')->execute([$id]);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request.']);