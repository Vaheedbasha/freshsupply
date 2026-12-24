<?php
/**
 * FreshSupply - costing.php
 * What stock cost to buy, so that profit can be worked out.
 * Buying prices live in tables of their own, never in the vegetables or orders tables, so nothing the shop or a
 * customer asks for can carry them.
 *   veg_costs     the average buying price of each vegetable's stock now
 *   stock_entries every purchase, wastage and count, with what it was worth
 *   order_costs   the buying price of each line of an order, fixed when the order is delivered
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/stock.php';

const FS_STOCK_KINDS = ['bought', 'wasted', 'counted'];

function fs_ensure_costing(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        fs_ensure_stock_columns();
        db()->exec('CREATE TABLE IF NOT EXISTS veg_costs (
            veg_id VARCHAR(64) NOT NULL PRIMARY KEY, cost DECIMAL(12,4) NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        db()->exec('CREATE TABLE IF NOT EXISTS stock_entries (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            veg_id VARCHAR(64) NOT NULL, veg_name VARCHAR(120) NOT NULL, unit VARCHAR(20) NOT NULL,
            kind VARCHAR(10) NOT NULL, qty DECIMAL(10,2) NOT NULL, unit_cost DECIMAL(12,4) NULL,
            loss DECIMAL(12,2) NOT NULL DEFAULT 0, opening TINYINT(1) NOT NULL DEFAULT 0,
            counted TINYINT(1) NOT NULL DEFAULT 0, qty_change DECIMAL(10,2) NOT NULL DEFAULT 0,
            prev_qty DECIMAL(10,2) NULL, prev_cost DECIMAL(12,4) NULL,
            prev_price DECIMAL(10,2) NULL, new_price DECIMAL(10,2) NULL,
            note VARCHAR(200) NOT NULL DEFAULT "", actor VARCHAR(80) NOT NULL DEFAULT "",
            entry_date DATE NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            undone TINYINT(1) NOT NULL DEFAULT 0,
            KEY idx_date (entry_date), KEY idx_veg (veg_id, undone, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        db()->exec('CREATE TABLE IF NOT EXISTS order_costs (
            order_id VARCHAR(64) NOT NULL, veg_id VARCHAR(64) NOT NULL, unit_cost DECIMAL(12,4) NOT NULL,
            PRIMARY KEY (order_id, veg_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('[FreshSupply] costing tables failed: ' . $e->getMessage());
        return $ok = false;
    }
}

function fs_today_ist(): string { return (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d'); }

/** veg_id => average buying price per unit */
function fs_cost_map(): array {
    if (!fs_ensure_costing()) return [];
    $out = [];
    foreach (db()->query('SELECT veg_id, cost FROM veg_costs')->fetchAll() as $r) $out[$r['veg_id']] = (float)$r['cost'];
    return $out;
}

/** The highest "v12" style number the stock book still knows, so a deleted vegetable's code is not given to a new one. */
function fs_costing_last_veg_number(): int {
    if (!fs_ensure_costing()) return 0;
    return (int)db()->query('SELECT COALESCE(MAX(CAST(SUBSTRING(veg_id, 2) AS UNSIGNED)), 0) FROM stock_entries')->fetchColumn();
}

/** A buying price is per unit: once the unit changes (kg to piece) the old one would give a wrong profit. */
function fs_cost_forget(string $vegId): bool {
    if (!fs_ensure_costing()) return false;
    $q = db()->prepare('DELETE FROM veg_costs WHERE veg_id = ?');
    $q->execute([$vegId]);
    return $q->rowCount() > 0;
}

/** How much of a vegetable is ordered for today or later and not delivered yet. */
function fs_open_ordered(string $vegId): float {
    $q = db()->prepare("SELECT items FROM orders WHERE status IN ('pending','confirmed','processing','out_for_delivery') AND delivery_date >= ?");
    $q->execute([fs_today_ist()]);
    $sum = 0.0;
    foreach ($q->fetchAll() as $o) {
        foreach (fs_stock_lines(json_decode((string)$o['items'], true) ?: []) as $l) if ($l['veg_id'] === $vegId) $sum += $l['qty'];
    }
    return round($sum, 2);
}

/**
 * Write one entry in the stock book and move the stock, the average buying price and the selling price with it.
 *   bought   $qty added at $cost each (needed). $price, when given, becomes the selling price.
 *   wasted   $qty thrown away, valued at the average buying price.
 *   counted  $qty is what is free to sell now. With $cost it is opening stock at that price; without it the
 *            difference from the books is a shortage (a loss) or a surplus.
 * $limit: a vegetable with no count yet starts one, so orders stop when the stock runs out.
 * Returns [true, 'what happened'] or [false, 'why not'].
 */
function fs_stock_record(string $vegId, string $kind, ?float $qty, ?float $cost, ?float $price, bool $limit, string $note, string $actor): array {
    if (!fs_ensure_costing()) return [false, 'The stock book could not be opened. Please try again.'];
    if (!in_array($kind, FS_STOCK_KINDS, true)) return [false, 'Choose what happened.'];
    if ($qty === null || $qty < 0 || $qty > 100000 || ($kind !== 'counted' && $qty <= 0)) return [false, 'Type the quantity first.'];
    if ($cost !== null && ($cost < 0 || $cost > 100000)) return [false, 'Check the buying price.'];
    if ($price !== null && ($price <= 0 || $price > 100000)) return [false, 'The selling price must be above zero.'];
    if ($kind === 'bought' && $cost === null) return [false, 'Type the buying price first.'];
    if ($kind === 'wasted') { $cost = null; $price = null; }
    $qty = round($qty, 2);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $f = $pdo->prepare('SELECT veg_id, name, unit, price, stock_qty FROM vegetables WHERE veg_id = ? FOR UPDATE');
        $f->execute([$vegId]);
        $v = $f->fetch();
        if (!$v) { $pdo->rollBack(); return [false, 'Choose a vegetable.']; }
        $c = $pdo->prepare('SELECT cost FROM veg_costs WHERE veg_id = ? FOR UPDATE');
        $c->execute([$vegId]);
        $avg = $c->fetchColumn();
        $avg = $avg === false ? null : (float)$avg;
        $had = $v['stock_qty'] === null ? null : (float)$v['stock_qty'];
        $unit = (string)$v['unit'];
        $text = fn($n) => fs_stock_text($n, $unit);
        $starts = $had === null && ($kind === 'counted' || ($kind === 'bought' && $limit));
        $newCost = $avg; $loss = 0.0; $opening = 0; $aside = 0.0;

        if ($kind === 'bought') {
            $left = max(0.0, (float)$had);
            $newCost = $avg === null || $left <= 0 ? $cost : ($left * $avg + $qty * $cost) / ($left + $qty);
            if ($starts) $aside = min($qty, fs_open_ordered($vegId));   // already promised: not free to sell again
            $new = $had === null ? ($starts ? $qty - $aside : null) : $had + $qty;
            $value = $cost;
            $done = 'Bought ' . $text($qty) . ' at Rs ' . fs_plain($cost) . '.';
        } elseif ($kind === 'wasted') {
            $new = $had === null ? null : max(0.0, $had - $qty);
            $value = $avg;
            $loss = $avg === null ? 0.0 : round($qty * $avg, 2);
            $done = 'Wasted ' . $text($qty) . ($loss > 0 ? ', Rs ' . fs_plain($loss) . ' lost.' : '.');
        } else {
            $new = $qty;
            if ($cost !== null) { $newCost = $cost; $value = $cost; $opening = 1; $done = 'Opening stock ' . $text($qty) . ' at Rs ' . fs_plain($cost) . '.'; }
            else {
                $value = $avg;
                $diff = $had === null ? 0.0 : round($qty - $had, 2);
                $loss = $avg === null ? 0.0 : round(-$diff * $avg, 2);
                $done = 'Counted ' . $text($qty) . ($diff < 0 ? ', ' . $text(-$diff) . ' short.' : ($diff > 0 ? ', ' . $text($diff) . ' extra.' : '.'));
            }
        }
        if ($new !== null) $new = round(min(100000.0, $new), 2);

        $prevPrice = null; $newPrice = null;
        if ($price !== null && abs($price - (float)$v['price']) >= 0.005) {
            $prevPrice = (float)$v['price']; $newPrice = round($price, 2);
            $pdo->prepare('UPDATE vegetables SET price = ? WHERE veg_id = ?')->execute([$newPrice, $vegId]);
            $done .= ' Now selling at Rs ' . fs_plain($newPrice) . '.';
        }
        if ($new !== $had) {
            $pdo->prepare('UPDATE vegetables SET stock_qty = ? WHERE veg_id = ?')->execute([$new, $vegId]);
            fs_stock_sync($vegId, $new);
        }
        if ($newCost !== null) {
            $pdo->prepare('INSERT INTO veg_costs (veg_id, cost) VALUES (?, ?) ON DUPLICATE KEY UPDATE cost = VALUES(cost)')->execute([$vegId, round($newCost, 4)]);
        }
        $change = $new === null ? 0.0 : round($new - (float)$had, 2);
        $pdo->prepare('INSERT INTO stock_entries (veg_id, veg_name, unit, kind, qty, unit_cost, loss, opening, counted, qty_change, prev_qty, prev_cost, prev_price, new_price, note, actor, entry_date)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$vegId, $v['name'], $unit, $kind, $qty, $value, $loss, $opening, $new === null ? 0 : 1, $change, $had, $avg, $prevPrice, $newPrice,
                       mb_substr(trim($note), 0, 200), mb_substr($actor, 0, 80), fs_today_ist()]);
        $pdo->commit();
        if ($aside > 0) $done .= ' ' . $text($aside) . ' already ordered was set aside.';
        if ($new !== null && $new <= 0 && $kind === 'bought') $done .= ' Nothing is left to sell, so it shows as sold out.';
        return [true, $v['name'] . ': ' . $done];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[FreshSupply] stock entry failed: ' . $e->getMessage());
        return [false, 'That could not be saved. Please try again.'];
    }
}

/** A number without needless zeros: 30, 27.5 */
function fs_plain($n): string { return rtrim(rtrim(number_format((float)$n, 2, '.', ''), '0'), '.'); }

/** Take back a mistaken entry. Only the newest one of a vegetable, so the average price stays right. */
function fs_stock_undo(int $id): array {
    if (!fs_ensure_costing()) return [false, 'The stock book could not be opened. Please try again.'];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT * FROM stock_entries WHERE id = ? AND undone = 0 FOR UPDATE');
        $q->execute([$id]);
        $e = $q->fetch();
        $last = $e ? $pdo->prepare('SELECT MAX(id) FROM stock_entries WHERE veg_id = ? AND undone = 0') : null;
        if ($last) $last->execute([$e['veg_id']]);
        if (!$e || (int)$last->fetchColumn() !== $id) { $pdo->rollBack(); return [false, 'Only the newest entry of a vegetable can be undone.']; }
        $f = $pdo->prepare('SELECT price, stock_qty, unit FROM vegetables WHERE veg_id = ? FOR UPDATE');
        $f->execute([$e['veg_id']]);
        $v = $f->fetch();
        if ($v && strcasecmp((string)$v['unit'], (string)$e['unit']) !== 0) {
            $pdo->rollBack();
            return [false, 'The unit of ' . $e['veg_name'] . ' has changed since. Record a new entry instead.'];
        }
        if ($v) {
            if ((int)$e['counted'] && $v['stock_qty'] !== null) {
                // if this entry started the count, the vegetable goes back to having none
                $new = $e['prev_qty'] === null ? null : max(0.0, round((float)$v['stock_qty'] - (float)$e['qty_change'], 2));
                $pdo->prepare('UPDATE vegetables SET stock_qty = ? WHERE veg_id = ?')->execute([$new, $e['veg_id']]);
                // with the count gone, what the count had switched off goes back on sale
                if ($new === null) $pdo->prepare('UPDATE vegetables SET is_available = 1 WHERE veg_id = ? AND stock_off = 1')->execute([$e['veg_id']]);
                fs_stock_sync($e['veg_id'], $new);
            }
            if ($e['new_price'] !== null && abs((float)$v['price'] - (float)$e['new_price']) < 0.005) {
                $pdo->prepare('UPDATE vegetables SET price = ? WHERE veg_id = ?')->execute([$e['prev_price'], $e['veg_id']]);
            }
        }
        if ($e['prev_cost'] === null) $pdo->prepare('DELETE FROM veg_costs WHERE veg_id = ?')->execute([$e['veg_id']]);
        else $pdo->prepare('INSERT INTO veg_costs (veg_id, cost) VALUES (?, ?) ON DUPLICATE KEY UPDATE cost = VALUES(cost)')->execute([$e['veg_id'], $e['prev_cost']]);
        $pdo->prepare('UPDATE stock_entries SET undone = 1 WHERE id = ?')->execute([$id]);
        $pdo->commit();
        return [true, $e['veg_name'] . ': the entry was undone.'];
    } catch (Throwable $e2) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[FreshSupply] stock undo failed: ' . $e2->getMessage());
        return [false, 'That could not be undone. Please try again.'];
    }
}

/** Fix what an order's vegetables cost, at the moment it is delivered. Never gets in the way of the delivery. */
function fs_record_order_costs(string $orderId): void {
    try {
        if (!fs_ensure_costing()) return;
        $q = db()->prepare('SELECT items FROM orders WHERE order_id = ?');
        $q->execute([$orderId]);
        $items = $q->fetchColumn();
        if ($items === false) return;
        $costs = fs_cost_map();
        db()->prepare('DELETE FROM order_costs WHERE order_id = ?')->execute([$orderId]);
        $add = db()->prepare('INSERT IGNORE INTO order_costs (order_id, veg_id, unit_cost) VALUES (?, ?, ?)');
        foreach (fs_stock_lines(json_decode((string)$items, true) ?: []) as $l) {
            if (isset($costs[$l['veg_id']])) $add->execute([$orderId, $l['veg_id'], $costs[$l['veg_id']]]);
        }
    } catch (Throwable $e) {
        error_log('[FreshSupply] order cost failed: ' . $e->getMessage());
    }
}

/**
 * Profit for delivered orders between two delivery dates, with the losses booked in the same days.
 * Sales of vegetables with no buying price are reported apart and kept out of the profit: their cost is unknown.
 */
function fs_profit(string $from, string $to, float $refunds = 0.0): array {
    $p = ['sales' => 0.0, 'costed' => 0.0, 'cost' => 0.0, 'uncosted' => 0.0, 'fees' => 0.0, 'wasted' => 0.0, 'short' => 0.0,
          'bought' => 0.0, 'refunds' => $refunds, 'profit' => 0.0, 'veg' => []];
    if (!fs_ensure_costing()) return $p;
    $q = db()->prepare("SELECT order_id, items, transport FROM orders WHERE status = 'delivered' AND delivery_date BETWEEN ? AND ?");
    $q->execute([$from, $to]);
    $orders = $q->fetchAll();
    $costs = [];
    foreach (array_chunk(array_column($orders, 'order_id'), 500) as $ids) {
        $c = db()->prepare('SELECT order_id, veg_id, unit_cost FROM order_costs WHERE order_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $c->execute($ids);
        foreach ($c->fetchAll() as $r) $costs[$r['order_id']][$r['veg_id']] = (float)$r['unit_cost'];
    }
    foreach ($orders as $o) {
        $p['fees'] += (float)$o['transport'];
        foreach (json_decode((string)$o['items'], true) ?: [] as $it) {
            $id = (string)($it['id'] ?? $it['veg_id'] ?? '');
            $qty = (float)($it['qty'] ?? 0);
            $sale = $qty * (float)($it['price'] ?? 0);
            $name = trim((string)($it['name'] ?? $id));
            if ($qty <= 0 || $name === '') continue;
            $v = &$p['veg'][$name];
            $v = $v ?? ['unit' => (string)($it['unit'] ?? ''), 'qty' => 0.0, 'sales' => 0.0, 'costed' => 0.0, 'cost' => 0.0];
            $v['qty'] += $qty; $v['sales'] += $sale; $p['sales'] += $sale;
            if (isset($costs[$o['order_id']][$id])) {
                $cost = $qty * $costs[$o['order_id']][$id];
                $v['costed'] += $sale; $v['cost'] += $cost; $p['costed'] += $sale; $p['cost'] += $cost;
            } else $p['uncosted'] += $sale;
            unset($v);
        }
    }
    $s = db()->prepare('SELECT kind, qty, unit_cost, loss FROM stock_entries WHERE undone = 0 AND entry_date BETWEEN ? AND ?');
    $s->execute([$from, $to]);
    foreach ($s->fetchAll() as $e) {
        if ($e['kind'] === 'wasted') $p['wasted'] += (float)$e['loss'];
        elseif ($e['kind'] === 'counted') $p['short'] += (float)$e['loss'];
        else $p['bought'] += (float)$e['qty'] * (float)$e['unit_cost'];
    }
    $p['profit'] = round($p['costed'] - $p['cost'] + $p['fees'] - $p['wasted'] - $p['short'] - $refunds, 2);
    uasort($p['veg'], fn($a, $b) => ($b['costed'] - $b['cost']) <=> ($a['costed'] - $a['cost']));
    return $p;
}
