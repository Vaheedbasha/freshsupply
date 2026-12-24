<?php
/**
 * FreshSupply — api/vegetables.php
 * GET  ?action=list           — public, returns all vegetables (available + unavailable)
 * GET  ?action=active         — public, returns only available vegetables for ordering
 * POST ?action=add            — admin only
 * POST ?action=update         — admin only
 * POST ?action=price          — admin only (only the price, as typed on the list)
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
require_once BASEPATH . '/includes/stock.php';
require_once BASEPATH . '/includes/audit.php';
require_once BASEPATH . '/includes/costing.php';
require_once BASEPATH . '/includes/offers.php';

if (session_status() === PHP_SESSION_NONE) session_start();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$isAdmin = isAdminLoggedIn() && adminCan('prices');   // changing the catalogue needs that access (the list below is public)

// ── PUBLIC: Fetch vegetables for ordering page ─────────────────
if ($method === 'GET' && in_array($action, ['list', 'active', ''])) {
    try {
        fs_ensure_veg_limit_column();
        $sql = 'SELECT * FROM vegetables ORDER BY sort_order ASC, id ASC';
        fs_ensure_stock_columns();
        $vegetables = db()->query($sql)->fetchAll();
        if ($action === 'active') {
            $vegetables = array_values(array_filter($vegetables, fn($v) => (int)$v['is_available'] === 1));
        }
        // A live offer on a vegetable is its price in the shop and the cart; the usual price stays in list_price.
        // The admin pages ask for ?raw=1 to get the usual prices they edit (anyone else asking is ignored).
        if (!($isAdmin && ($_GET['raw'] ?? '') === '1')) {
            $offerPrices = fs_offer_price_map();
            foreach ($vegetables as &$v) {
                $o = $offerPrices[$v['veg_id'] ?? ''] ?? null;
                if ($o && $o['price'] < (float)$v['price']) {
                    $v['list_price'] = $v['price'];
                    $v['price'] = number_format($o['price'], 2, '.', '');
                    $v['offer_ends'] = $o['ends_on'];
                }
            }
            unset($v);
        }
        // A limit saved before the Kg ceiling existed is never handed out above it.
        foreach ($vegetables as &$v) {
            if (isset($v['max_qty'])) $v['max_qty'] = (string)min((int)$v['max_qty'], fs_unit_ceiling((string)($v['unit'] ?? '')));
        }
        unset($v);
        if (!$isAdmin) {
            // Customers never see the counts. A counted vegetable can only be ordered up to what is left.
            foreach ($vegetables as &$v) {
                if (isset($v['stock_qty']) && $v['stock_qty'] !== null) $v['max_qty'] = (string)max(0, min((float)$v['max_qty'], (float)$v['stock_qty']));
                unset($v['stock_qty'], $v['low_stock_at'], $v['stock_off']);
            }
            unset($v);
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
    if (!adminCan('stock')) unset($data['stock_qty'], $data['low_stock_at']);   // counting is its own job

    $name      = trim($data['name']      ?? '');
    $price     = (float)($data['price']  ?? 0);
    $unit      = trim($data['unit']      ?? 'Kg');
    $imageUrl  = trim($data['image_url'] ?? '');
    $available = isset($data['is_available']) ? (int)$data['is_available'] : 1;
    $maxQty    = fs_clean_max_qty($data['max_qty'] ?? FS_DEFAULT_MAX_QTY, $unit);

    if (!$name || $price <= 0) {
        echo json_encode(['success' => false, 'message' => 'Name and price are required.']);
        exit;
    }

    try {
        fs_ensure_veg_limit_column();
        // Auto-generate veg_id
        $maxId = max((int)db()->query("SELECT MAX(CAST(SUBSTRING(veg_id,2) AS UNSIGNED)) FROM vegetables")->fetchColumn(), fs_costing_last_veg_number());
        $newNum = str_pad((int)$maxId + 1, 2, '0', STR_PAD_LEFT);
        $vegId  = 'v' . $newNum;

        // Sort at end
        $maxSort = db()->query("SELECT MAX(sort_order) FROM vegetables")->fetchColumn();

        $stmt = db()->prepare(
            'INSERT INTO vegetables (veg_id, name, price, unit, image_url, sort_order, is_available, max_qty)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$vegId, $name, $price, $unit, $imageUrl, (int)$maxSort + 1, $available, $maxQty]);

        $newId = db()->lastInsertId();
        if (array_key_exists('stock_qty', $data) && $data['stock_qty'] !== '') fs_stock_set($vegId, $data['stock_qty'], $data['low_stock_at'] ?? '');
        fs_audit('veg.add', $name, 'Added at ' . fs_money($price) . ' per ' . $unit . '.');
        echo json_encode(['success' => true, 'veg_id' => $vegId, 'id' => $newId]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── UPDATE vegetable ──────────────────────────────────────────
if ($method === 'POST' && $action === 'update') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true) ?: $_POST;
    if (!adminCan('stock')) unset($data['stock_qty'], $data['low_stock_at']);   // counting is its own job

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
        fs_ensure_stock_columns();
        $oldQ = db()->prepare('SELECT veg_id, name, price, unit, max_qty, stock_qty, low_stock_at FROM vegetables WHERE id = ?'); $oldQ->execute([$id]);
        $old = $oldQ->fetch();
        $stmt = db()->prepare(
            'UPDATE vegetables SET name=?, price=?, unit=?, image_url=? WHERE id=?'
        );
        $stmt->execute([$name, $price, $unit, $imageUrl, $id]);
        if ($old && strcasecmp((string)$old['unit'], $unit) !== 0 && fs_cost_forget((string)$old['veg_id'])) {
            fs_audit('stock.cost', $name, 'The buying price was cleared because the unit changed. Record a new one under Stock.');
        }
        if (array_key_exists('max_qty', $data)) {   // older screens do not send it; leave the limit alone then
            db()->prepare('UPDATE vegetables SET max_qty=? WHERE id=?')->execute([fs_clean_max_qty($data['max_qty'], $unit), $id]);
        }
        // The screen sends the count and the minimum only when the admin typed them, so a count shown a while ago
        // cannot undo the orders placed since. Blank count = not counted; blank minimum = shop default.
        $line = array_key_exists('low_stock_at', $data) ? $data['low_stock_at'] : ($old['low_stock_at'] ?? '');
        if ($old && !array_key_exists('stock_qty', $data) && array_key_exists('low_stock_at', $data)) fs_stock_set_line((string)$old['veg_id'], $line);
        if ($old && array_key_exists('stock_qty', $data)) {
            $newStock = fs_stock_set((string)$old['veg_id'], $data['stock_qty'], $line);
            $was = $old['stock_qty'] === null ? null : (float)$old['stock_qty'];
            if ($was !== $newStock) fs_audit('stock.set', $name, 'Stock ' . ($was === null ? 'not counted' : fs_stock_text($was, $unit)) . ' to ' . ($newStock === null ? 'not counted' : fs_stock_text($newStock, $unit)) . '.');
        }
        if ($old) {
            $chg = [];
            if ((float)$old['price'] !== $price) $chg[] = 'price ' . fs_money($old['price']) . ' to ' . fs_money($price);
            if ($old['name'] !== $name) $chg[] = 'name "' . $old['name'] . '" to "' . $name . '"';
            if ($old['unit'] !== $unit) $chg[] = 'unit ' . $old['unit'] . ' to ' . $unit;
            if (array_key_exists('max_qty', $data) && (int)$old['max_qty'] !== fs_clean_max_qty($data['max_qty'], $unit)) $chg[] = 'max per order ' . (int)$old['max_qty'] . ' to ' . fs_clean_max_qty($data['max_qty'], $unit);
            if ($chg) fs_audit('veg.update', $name, ucfirst(implode('; ', $chg)) . '.');
        }
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── PRICE only ────────────────────────────────────────────────
if ($method === 'POST' && $action === 'price') {
    $data  = json_decode(file_get_contents('php://input'), true) ?: [];
    $id    = (int)($data['id'] ?? 0);
    $price = is_numeric($data['price'] ?? null) ? round((float)$data['price'], 2) : 0.0;

    try {
        $q = db()->prepare('SELECT name, price FROM vegetables WHERE id = ?'); $q->execute([$id]);
        $old = $q->fetch();
        if (!$old || $price <= 0 || $price > 100000) {
            echo json_encode(['success' => false, 'message' => 'Enter a price above zero.']);
            exit;
        }
        db()->prepare('UPDATE vegetables SET price = ? WHERE id = ?')->execute([$price, $id]);
        if ((float)$old['price'] !== $price) fs_audit('veg.update', (string)$old['name'], 'Price ' . fs_money($old['price']) . ' to ' . fs_money($price) . '.');
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        error_log('[FreshSupply] price change failed: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Not saved. Please try again.']);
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
        $nm = db()->prepare('SELECT name FROM vegetables WHERE id = ?'); $nm->execute([$id]);
        db()->prepare('UPDATE vegetables SET stock_off = 0 WHERE id = ?')->execute([$id]);   // switched by hand: the count no longer decides
        fs_audit('veg.toggle', (string)$nm->fetchColumn(), (int)$val ? 'Switched on.' : 'Switched off.');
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
        if (!is_array($order) || !$order || count($order) > 1000) {
            echo json_encode(['success' => false, 'message' => 'Nothing to save.']);
            exit;
        }
        $stmt = db()->prepare('UPDATE vegetables SET sort_order = ? WHERE id = ?');
        db()->beginTransaction();
        foreach ($order as $item) {
            $stmt->execute([(int)($item['sort_order'] ?? 0), (int)($item['id'] ?? 0)]);
        }
        db()->commit();
        fs_audit('veg.order', 'Shop order', 'Changed the order vegetables show in.');
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('[FreshSupply] reorder failed: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Order not saved. Please try again.']);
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
        $nm = db()->prepare('SELECT name FROM vegetables WHERE id = ?'); $nm->execute([$id]);
        $gone = (string)$nm->fetchColumn();
        db()->prepare('DELETE FROM vegetables WHERE id = ?')->execute([$id]);
        fs_audit('veg.delete', $gone, 'Deleted.');
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request.']);