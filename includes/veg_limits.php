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
const FS_KG_MAX_QTY = 10;          // one order never takes more than this of a vegetable sold by Kg (assets/js/cart.js has the same number)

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

/** The highest "max per order" a vegetable sold in this unit can have. */
function fs_unit_ceiling(string $unit): int {
    return strcasecmp($unit, 'Kg') === 0 ? FS_KG_MAX_QTY : FS_ABSOLUTE_MAX_QTY;
}

/** The most one order may take of this vegetable row. */
function fs_order_limit(array $veg): int {
    return min(fs_unit_ceiling((string)($veg['unit'] ?? '')), max(1, (int)($veg['max_qty'] ?? FS_DEFAULT_MAX_QTY)));
}

/** Clean a limit typed by an admin: a whole number from 1 to the unit's ceiling, else the default. */
function fs_clean_max_qty($value, string $unit = ''): int {
    if (!is_numeric($value)) return FS_DEFAULT_MAX_QTY;
    $n = (int)floor((float)$value);
    return max(1, min(fs_unit_ceiling($unit), $n));
}

/**
 * For an order being changed: the name of the first Kg vegetable that would go past the ceiling AND past what
 * the order already had, or ''. Lines are ['veg_id', 'qty', 'name', 'unit'] (see fs_stock_lines).
 */
function fs_kg_over(array $before, array $after): string {
    $sum = function (array $ls) { $m = []; foreach ($ls as $l) $m[$l['veg_id']] = ($m[$l['veg_id']] ?? 0) + $l['qty']; return $m; };
    $was = $sum($before); $now = $sum($after);
    foreach ($after as $l) {
        if (strcasecmp($l['unit'], 'Kg') === 0 && $now[$l['veg_id']] > max(FS_KG_MAX_QTY, $was[$l['veg_id']] ?? 0) + 0.001) return $l['name'];
    }
    return '';
}

/** "10 kg", "5 pc", "10 bunch" for messages. */
function fs_qty_text(float $qty, string $unit): string {
    $n = rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');
    $u = strcasecmp($unit, 'Kg') === 0 ? 'kg' : (strcasecmp($unit, 'Piece') === 0 ? 'pc' : strtolower($unit));
    return $n . ' ' . $u;
}
