<?php
/**
 * FreshSupply — offers.php
 * The small offer strip above the vegetables ("Sweet corn ₹12/pc"). The admin adds and switches
 * them on the Offers page; the shop page reads the live ones here.
 */

/** Units an offer price can be quoted in. */
const FS_OFFER_UNITS = ['pc', 'kg', 'bunch', 'dozen'];

/** Create the table the first time the admin opens the Offers page. */
function fs_ensure_offers_table(): void {
    db()->exec('CREATE TABLE IF NOT EXISTS offers (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(80) NOT NULL,
        price DECIMAL(8,2) NULL,
        unit VARCHAR(12) NOT NULL DEFAULT \'\',
        veg_id VARCHAR(20) NULL,
        ends_on DATE NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    // Offers made before the "+ button" existed get the column here
    if (!db()->query("SHOW COLUMNS FROM offers LIKE 'veg_id'")->fetch()) {
        db()->exec('ALTER TABLE offers ADD COLUMN veg_id VARCHAR(20) NULL AFTER unit');
    }
}

/** "12" or "12.50" without a pointless ".00". */
function fs_offer_price_text($price): string {
    if ($price === null || $price === '') return '';
    $n = rtrim(rtrim(number_format((float)$price, 2, '.', ''), '0'), '.');
    return "\u{20B9}" . $n;
}

/** The offers customers should see now: switched on and not past their last day, newest first. */
function fs_active_offers(int $limit = 8): array {
    $where = 'o.is_active = 1 AND (o.ends_on IS NULL OR o.ends_on >= CURDATE())';
    try {
        require_once BASEPATH . '/includes/db.php';
        try {
            $rows = db()->query("SELECT o.id, o.title, o.price, o.unit, o.veg_id FROM offers o
                WHERE $where ORDER BY o.id DESC LIMIT " . (int)$limit)->fetchAll();
        } catch (Throwable $e) {
            // the table is from before the "+ button" column: show the offers without it
            $rows = db()->query("SELECT o.id, o.title, o.price, o.unit, NULL AS veg_id FROM offers o
                WHERE $where ORDER BY o.id DESC LIMIT " . (int)$limit)->fetchAll();
        }
        // An offer linked to a vegetable that is on sale gets a "+" button; any other offer has veg_id cleared.
        // (Two queries, not a JOIN: the two tables can use different text collations.)
        $ids = array_values(array_unique(array_filter(array_column($rows, 'veg_id'))));
        $onSale = [];
        if ($ids) {
            $q = db()->prepare('SELECT veg_id FROM vegetables WHERE is_available = 1 AND veg_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $q->execute($ids);
            $onSale = array_flip($q->fetchAll(PDO::FETCH_COLUMN));
        }
        foreach ($rows as &$r) { if (empty($r['veg_id']) || !isset($onSale[$r['veg_id']])) $r['veg_id'] = null; }
        unset($r);
        return $rows;
    } catch (Throwable $e) {
        return [];   // no table yet, or no database: the shop simply shows no strip
    }
}
