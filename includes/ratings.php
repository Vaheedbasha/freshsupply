<?php
/**
 * FreshSupply - ratings.php
 * A customer's stars (and optional words) for a delivered order, kept on the order so the shop sees them there.
 */
require_once __DIR__ . '/db.php';

/** Make sure orders has rating, rating_note and rated_at (once per request). */
function fs_ensure_order_rating_columns(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $have = [];
        foreach (db()->query("SHOW COLUMNS FROM orders")->fetchAll(PDO::FETCH_COLUMN) as $c) $have[$c] = true;
        if (empty($have['rating'])) db()->exec('ALTER TABLE orders ADD COLUMN rating TINYINT UNSIGNED NULL DEFAULT NULL');
        if (empty($have['rating_note'])) db()->exec('ALTER TABLE orders ADD COLUMN rating_note VARCHAR(500) NULL DEFAULT NULL');
        if (empty($have['rated_at'])) db()->exec('ALTER TABLE orders ADD COLUMN rated_at DATETIME NULL DEFAULT NULL');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('order rating column check failed: ' . $e->getMessage());
        return $ok = false;
    }
}
