<?php
/**
 * FreshSupply - veg_limits.php
 *
 * The most a customer may order of one vegetable in a single order ("max per order").
 * Stored per vegetable (vegetables.max_qty) so the admin can allow 25 kg of potatoes
 * but only 5 cauliflowers. The column is added on first use, like the other small
 * schema changes in this project, and existing vegetables start at the default.
 */
require_once __DIR__ . '/db.php';

const FS_DEFAULT_MAX_QTY = 10;
const FS_ABSOLUTE_MAX_QTY = 100;   // the ceiling no setting may go above

/** Make sure vegetables.max_qty exists (once per request; harmless if it already does). */
function fs_ensure_veg_limit_column(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $has = db()->query("SHOW COLUMNS FROM vegetables LIKE 'max_qty'")->fetch();
        if (!$has) {
            db()->exec('ALTER TABLE vegetables ADD COLUMN max_qty INT UNSIGNED NOT NULL DEFAULT ' . FS_DEFAULT_MAX_QTY);
        }
    } catch (Throwable $e) {
        error_log('veg limit column check failed: ' . $e->getMessage());
    }
}

/** Clean a limit typed by an admin: a whole number from 1 to 100, else the default. */
function fs_clean_max_qty($value): int {
    if (!is_numeric($value)) return FS_DEFAULT_MAX_QTY;
    $n = (int)floor((float)$value);
    return max(1, min(FS_ABSOLUTE_MAX_QTY, $n));
}

/** "10 kg", "5 pc", "10 bunch" for messages. */
function fs_qty_text(float $qty, string $unit): string {
    $n = rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');
    $u = strcasecmp($unit, 'Kg') === 0 ? 'kg' : (strcasecmp($unit, 'Piece') === 0 ? 'pc' : strtolower($unit));
    return $n . ' ' . $u;
}
