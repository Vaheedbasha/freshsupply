<?php
/**
 * FreshSupply - stock.php
 * Optional stock counts per vegetable. A vegetable with a count is "tracked": every order takes its quantity
 * off the count, a cancelled order gives it back, and when the count reaches zero the vegetable is switched off
 * by itself (and back on when the admin adds stock). A vegetable with no count is never limited, as before.
 * The alert line (low_stock_at, or the shop-wide default) drives the red badge and the dashboard card.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/store.php';

const FS_LOW_STOCK_DEFAULT = 5;

function fs_ensure_stock_columns(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $have = array_column(db()->query('SHOW COLUMNS FROM vegetables')->fetchAll(), 'Field');
        if (!in_array('stock_qty', $have, true))    db()->exec('ALTER TABLE vegetables ADD COLUMN stock_qty DECIMAL(10,2) NULL DEFAULT NULL');
        if (!in_array('low_stock_at', $have, true)) db()->exec('ALTER TABLE vegetables ADD COLUMN low_stock_at DECIMAL(10,2) NULL DEFAULT NULL');
        if (!in_array('stock_off', $have, true))    db()->exec('ALTER TABLE vegetables ADD COLUMN stock_off TINYINT(1) NOT NULL DEFAULT 0');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('[FreshSupply] stock columns failed: ' . $e->getMessage());
        return $ok = false;
    }
}

function fs_low_stock_default(): float {
    $v = function_exists('getStoreSetting') ? getStoreSetting('low_stock_default', (string)FS_LOW_STOCK_DEFAULT) : (string)FS_LOW_STOCK_DEFAULT;
    return is_numeric($v) && (float)$v >= 0 ? (float)$v : (float)FS_LOW_STOCK_DEFAULT;
}

/** "12 kg", "30 pc" */
function fs_stock_text($qty, string $unit): string {
    $n = rtrim(rtrim(number_format((float)$qty, 2, '.', ''), '0'), '.');
    $u = strcasecmp($unit, 'Kg') === 0 ? 'kg' : (strcasecmp($unit, 'Piece') === 0 ? 'pc' : strtolower($unit));
    return $n . ' ' . $u;
}

/** Vegetables whose count is at or under their alert line, emptiest first. Each row gets 'out' (true at zero) and 'line'. */
function fs_stock_alerts(): array {
    if (!fs_ensure_stock_columns()) return [];
    try {
        $def = fs_low_stock_default();
        $rows = db()->query('SELECT id, veg_id, name, unit, stock_qty, low_stock_at, is_available FROM vegetables WHERE stock_qty IS NOT NULL ORDER BY stock_qty ASC')->fetchAll();
    } catch (Throwable $e) { return []; }
    $out = [];
    foreach ($rows as $r) {
        $line = $r['low_stock_at'] !== null ? (float)$r['low_stock_at'] : $def;
        if ((float)$r['stock_qty'] <= $line) { $r['line'] = $line; $r['out'] = (float)$r['stock_qty'] <= 0; $out[] = $r; }
    }
    return $out;
}
function fs_stock_alert_count(): int { return count(fs_stock_alerts()); }

/** Lines of an order's items JSON as [veg_id, qty, name, unit]. */
function fs_stock_lines(array $items): array {
    $out = [];
    foreach ($items as $it) {
        if (!is_array($it)) continue;
        $id = (string)($it['id'] ?? $it['veg_id'] ?? '');
        $q  = (float)($it['qty'] ?? 0);
        if ($id !== '' && $q > 0) $out[] = ['veg_id' => $id, 'qty' => $q, 'name' => (string)($it['name'] ?? $id), 'unit' => (string)($it['unit'] ?? '')];
    }
    return $out;
}

/**
 * Take the quantities off the counts, all or nothing. Untracked vegetables are ignored.
 * Returns [true, ''] or [false, "Only 3 kg of Tomato is left."]. Needs to run inside the caller's transaction or alone.
 */
function fs_stock_take(array $lines): array {
    if (!$lines || !fs_ensure_stock_columns()) return [true, ''];
    $taken = [];
    try {
        $upd = db()->prepare('UPDATE vegetables SET stock_qty = stock_qty - ? WHERE veg_id = ? AND stock_qty IS NOT NULL AND stock_qty >= ?');
        foreach ($lines as $l) {
            $upd->execute([$l['qty'], $l['veg_id'], $l['qty']]);
            if ($upd->rowCount() === 1) { $taken[] = $l; continue; }
            $q = db()->prepare('SELECT stock_qty FROM vegetables WHERE veg_id = ?'); $q->execute([$l['veg_id']]);
            $left = $q->fetchColumn();
            if ($left === false || $left === null) continue;   // not tracked (or gone): no limit
            fs_stock_give($taken);
            $n = (float)$left;
            return [false, $n <= 0 ? $l['name'] . ' is out of stock.' : 'Only ' . fs_stock_text($n, $l['unit']) . ' of ' . $l['name'] . ' is left.'];
        }
        // anything that reached zero is switched off until the admin adds stock
        $off = db()->prepare('UPDATE vegetables SET is_available = 0, stock_off = 1 WHERE veg_id = ? AND stock_qty IS NOT NULL AND stock_qty <= 0 AND is_available = 1');
        foreach ($taken as $l) $off->execute([$l['veg_id']]);
        return [true, ''];
    } catch (Throwable $e) {
        error_log('[FreshSupply] stock take failed: ' . $e->getMessage());
        fs_stock_give($taken);
        return [true, ''];   // a counting problem must not block orders
    }
}

/** Put quantities back (order cancelled or edited down). Switches a vegetable back on if the count had switched it off. */
function fs_stock_give(array $lines): void {
    if (!$lines || !fs_ensure_stock_columns()) return;
    try {
        $upd = db()->prepare('UPDATE vegetables SET stock_qty = stock_qty + ? WHERE veg_id = ? AND stock_qty IS NOT NULL');
        $on  = db()->prepare('UPDATE vegetables SET is_available = 1, stock_off = 0 WHERE veg_id = ? AND stock_off = 1 AND stock_qty > 0');
        foreach ($lines as $l) { $upd->execute([$l['qty'], $l['veg_id']]); $on->execute([$l['veg_id']]); }
    } catch (Throwable $e) {
        error_log('[FreshSupply] stock give failed: ' . $e->getMessage());
    }
}

/** An order moves between active and cancelled/failed: keep the counts right. $old and $new are order statuses. */
function fs_stock_on_status(array $order, string $old, string $new): void {
    $dead = fn($s) => in_array($s, ['cancelled', 'failed'], true);
    if ($dead($old) === $dead($new)) return;
    $lines = fs_stock_lines(json_decode((string)($order['items'] ?? '[]'), true) ?: []);
    if ($dead($new)) fs_stock_give($lines); else fs_stock_take($lines);
}

/** Set the count and alert line for one vegetable ('' clears it = not tracked). Returns the new count (or null). */
function fs_stock_set(string $vegId, $qty, $line): ?float {
    fs_ensure_stock_columns();
    $q = ($qty === '' || $qty === null || !is_numeric($qty)) ? null : max(0.0, min(100000.0, round((float)$qty, 2)));
    $l = ($line === '' || $line === null || !is_numeric($line)) ? null : max(0.0, min(100000.0, round((float)$line, 2)));
    db()->prepare('UPDATE vegetables SET stock_qty = ?, low_stock_at = ? WHERE veg_id = ?')->execute([$q, $l, $vegId]);
    fs_stock_sync($vegId, $q);
    return $q;
}

/** Adding stock switches back on what the count switched off; a count of zero switches it off. */
function fs_stock_sync(string $vegId, ?float $q): void {
    if ($q !== null && $q > 0) db()->prepare('UPDATE vegetables SET is_available = 1, stock_off = 0 WHERE veg_id = ? AND stock_off = 1')->execute([$vegId]);
    if ($q !== null && $q <= 0) db()->prepare('UPDATE vegetables SET is_available = 0, stock_off = 1 WHERE veg_id = ? AND is_available = 1')->execute([$vegId]);
    if ($q === null) db()->prepare('UPDATE vegetables SET stock_off = 0 WHERE veg_id = ?')->execute([$vegId]);
}

/**
 * Add (+) or remove (-) from a count, with the row locked so an order placed at the same moment is not lost.
 * Adding to a vegetable that is not counted starts its count. Returns [old, new], or null when there is nothing to change.
 */
function fs_stock_adjust(string $vegId, float $delta): ?array {
    if (!fs_ensure_stock_columns()) return null;
    $delta = max(-100000.0, min(100000.0, round($delta, 2)));
    if ($delta == 0.0) return null;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT stock_qty FROM vegetables WHERE veg_id = ? FOR UPDATE');
        $q->execute([$vegId]);
        $old = $q->fetchColumn();
        if ($old === false || ($old === null && $delta < 0)) { $pdo->rollBack(); return null; }
        $new = max(0.0, min(100000.0, round((float)$old + $delta, 2)));
        $pdo->prepare('UPDATE vegetables SET stock_qty = ? WHERE veg_id = ?')->execute([$new, $vegId]);
        fs_stock_sync($vegId, $new);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return [$old === null ? null : (float)$old, $new];
}

/** Only the minimum (the low-stock alert line). '' goes back to the shop default. The count is not touched. */
function fs_stock_set_line(string $vegId, $line): void {
    fs_ensure_stock_columns();
    $l = ($line === '' || $line === null || !is_numeric($line)) ? null : max(0.0, min(100000.0, round((float)$line, 2)));
    db()->prepare('UPDATE vegetables SET low_stock_at = ? WHERE veg_id = ?')->execute([$l, $vegId]);
}

/** Switched by hand: the count no longer decides. */
function fs_stock_available(string $vegId, bool $on): void {
    db()->prepare('UPDATE vegetables SET is_available = ?, stock_off = 0 WHERE veg_id = ?')->execute([$on ? 1 : 0, $vegId]);
}

/** 'out' (switched off, or counted at zero), 'low' (at or under the minimum) or 'ok'. */
function fs_stock_state(array $v, float $default): string {
    $counted = $v['stock_qty'] !== null;
    if (!(int)$v['is_available'] || ($counted && (float)$v['stock_qty'] <= 0)) return 'out';
    $line = $v['low_stock_at'] !== null ? (float)$v['low_stock_at'] : $default;
    return $counted && (float)$v['stock_qty'] <= $line ? 'low' : 'ok';
}
