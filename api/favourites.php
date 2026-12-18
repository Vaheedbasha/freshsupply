<?php
/**
 * FreshSupply — api/favourites.php
 * GET  -> {success, ids:[veg_id,...]}   the signed-in customer's favourites, most recent first
 * POST {ids:[...]} -> replaces the list (only real vegetables, at most 40)
 */
header('Content-Type: application/json');
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/favourites.php';

if (!isPublicLoggedIn()) { echo json_encode(['success' => false]); exit; }   // guests keep hearts on the phone
$userId = (int)currentPublicUser()['id'];

try {
    fs_ensure_favourites_table();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!fs_rate_limit('favourites', (string)$userId, 120, 600)) { http_response_code(429); echo json_encode(['success' => false]); exit; }
        $data = json_decode((string)file_get_contents('php://input'), true);
        $ids = [];
        foreach (is_array($data['ids'] ?? null) ? $data['ids'] : [] as $id) {
            if (is_string($id) && $id !== '' && strlen($id) <= 20 && !in_array($id, $ids, true)) $ids[] = $id;
            if (count($ids) >= FS_MAX_FAVOURITES) break;
        }
        if ($ids) {   // keep only real vegetables
            $q = db()->prepare('SELECT veg_id FROM vegetables WHERE veg_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $q->execute($ids);
            $real = array_flip($q->fetchAll(PDO::FETCH_COLUMN));
            $ids = array_values(array_filter($ids, fn($i) => isset($real[$i])));
        }
        db()->beginTransaction();
        db()->prepare('DELETE FROM user_favourites WHERE user_id = ?')->execute([$userId]);
        $ins = db()->prepare('INSERT INTO user_favourites (user_id, veg_id, pos) VALUES (?, ?, ?)');
        foreach ($ids as $pos => $id) $ins->execute([$userId, $id, $pos]);
        db()->commit();
        echo json_encode(['success' => true, 'ids' => $ids]);
        exit;
    }
    $q = db()->prepare('SELECT veg_id FROM user_favourites WHERE user_id = ? ORDER BY pos');
    $q->execute([$userId]);
    echo json_encode(['success' => true, 'ids' => $q->fetchAll(PDO::FETCH_COLUMN)]);
} catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('[FreshSupply] favourites failed: ' . $e->getMessage());
    echo json_encode(['success' => false]);
}
