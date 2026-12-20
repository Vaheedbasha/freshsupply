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
    // The "was" price (shown struck through, with the saving) came later
    if (!db()->query("SHOW COLUMNS FROM offers LIKE 'was_price'")->fetch()) {
        db()->exec('ALTER TABLE offers ADD COLUMN was_price DECIMAL(8,2) NULL AFTER price');
    }
}

/** "Save 20%" for a was price and an offer price; 0 when there is no real saving. */
function fs_offer_save_percent($was, $price): int {
    if ($was === null || $was === '' || $price === null || $price === '') return 0;
    $was = (float)$was; $price = (float)$price;
    if ($was <= 0 || $price <= 0 || $price >= $was) return 0;
    return (int)floor(($was - $price) / $was * 100);
}

/** How long an offer has left, in words customers read at a glance. '' when it has no last day. */
function fs_offer_countdown(?string $endsOn, ?DateTime $now = null): string {
    if (!$endsOn) return '';
    $now = $now ?: new DateTime('now', new DateTimeZone('Asia/Kolkata'));
    $d = DateTime::createFromFormat('Y-m-d', $endsOn, new DateTimeZone('Asia/Kolkata'));
    if (!$d) return '';
    $days = (int)(new DateTime($now->format('Y-m-d')))->diff(new DateTime($d->format('Y-m-d')))->format('%r%a');
    if ($days < 0)  return '';
    if ($days === 0) return 'Ends tonight';
    if ($days === 1) return 'Ends tomorrow';
    if ($days <= 6) return 'Ends in ' . $days . ' days';
    return 'Until ' . $d->format('j M');
}

/** The picture for an offer: the vegetable's own photo, else the one that ships with the site, else none. */
function fs_offer_photo(?array $veg): string {
    if (!$veg) return '';
    $img = trim((string)($veg['image_url'] ?? ''));
    if ($img !== '' && !preg_match('/placeholder/i', $img)) return $img;
    $first = strtolower(preg_split('/[^a-z]+/i', strtolower((string)($veg['name'] ?? '')))[0] ?? '');
    return in_array($first, ['cabbage', 'capsicum', 'carrot', 'cauliflower', 'onion', 'potato', 'spinach', 'tomato'], true)
        ? 'assets/images/vegetables/' . $first . '.jpg' : '';
}

/** "12" or "12.50" without a pointless ".00". */
function fs_offer_price_text($price): string {
    if ($price === null || $price === '') return '';
    $n = rtrim(rtrim(number_format((float)$price, 2, '.', ''), '0'), '.');
    return "\u{20B9}" . $n;
}

/** The offer unit that matches a vegetable's unit ('' when none does, e.g. Gram or 250g). */
function fs_offer_unit_for_veg_unit(string $vegUnit): string {
    return ['kg' => 'kg', 'piece' => 'pc', 'bunch' => 'bunch', 'dozen' => 'dozen'][strtolower(trim($vegUnit))] ?? '';
}

/**
 * Why an offer price cannot be charged in the cart, or '' when it can. Used when an offer is added
 * and when the admin lists offers.
 */
function fs_offer_price_problem($offerPrice, string $offerUnit, ?array $veg): string {
    if ($offerPrice === null || $offerPrice === '' || !$veg) return '';
    $vegUnit = fs_offer_unit_for_veg_unit((string)$veg['unit']);
    if ($vegUnit === '') return 'its unit (' . $veg['unit'] . ') cannot be used for an offer price';
    if ($offerUnit !== '' && $offerUnit !== $vegUnit) return 'the offer is per ' . $offerUnit . ' but ' . $veg['name'] . ' is sold per ' . $vegUnit;
    if ((float)$offerPrice >= (float)$veg['price']) return 'the offer price must be below the usual price of ' . fs_offer_price_text($veg['price']);
    return '';
}

/**
 * The live offer prices the cart really charges: veg_id => ['price' => float, 'title' => string, 'ends_on' => ?string].
 * Only an offer that is switched on, not past its last day, linked to a vegetable that is on sale, with a price
 * below the vegetable's usual price and in the same unit. If several qualify, the lowest wins.
 * (Two queries, not a JOIN: the two tables can use different text collations.)
 */
function fs_offer_price_map(): array {
    $map = [];
    try {
        require_once BASEPATH . '/includes/db.php';
        $today = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
        $q = db()->prepare('SELECT title, price, unit, veg_id, ends_on FROM offers WHERE is_active = 1 AND price IS NOT NULL AND veg_id IS NOT NULL AND (ends_on IS NULL OR ends_on >= ?)');
        $q->execute([$today]);
        $rows = $q->fetchAll();
        if (!$rows) return [];
        $ids = array_values(array_unique(array_column($rows, 'veg_id')));
        $vq = db()->prepare('SELECT veg_id, name, price, unit, is_available FROM vegetables WHERE veg_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $vq->execute($ids);
        $vegs = [];
        foreach ($vq->fetchAll() as $v) $vegs[$v['veg_id']] = $v;
        foreach ($rows as $r) {
            $v = $vegs[$r['veg_id']] ?? null;
            if (!$v || !(int)$v['is_available']) continue;
            if (fs_offer_price_problem($r['price'], (string)$r['unit'], $v) !== '') continue;
            $p = round((float)$r['price'], 2);
            if (!isset($map[$r['veg_id']]) || $p < $map[$r['veg_id']]['price']) {
                $map[$r['veg_id']] = ['price' => $p, 'title' => $r['title'], 'ends_on' => $r['ends_on']];
            }
        }
    } catch (Throwable $e) {
        return [];   // no table yet, or no database: no offer prices apply
    }
    return $map;
}

/** The offers customers should see now: switched on and not past their last day, the ones ending soonest first. */
function fs_active_offers(int $limit = 8): array {
    $today = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    $where = 'o.is_active = 1 AND (o.ends_on IS NULL OR o.ends_on >= ?)';
    $order = 'ORDER BY (o.ends_on IS NULL), o.ends_on ASC, o.id DESC';
    try {
        require_once BASEPATH . '/includes/db.php';
        try {
            fs_ensure_offers_table();
            $q = db()->prepare("SELECT o.id, o.title, o.price, o.was_price, o.unit, o.veg_id, o.ends_on FROM offers o WHERE $where $order LIMIT " . (int)$limit);
            $q->execute([$today]);
            $rows = $q->fetchAll();
        } catch (Throwable $e) {
            // an older table the update could not change: show the offers without the new parts
            $q = db()->prepare("SELECT o.id, o.title, o.price, NULL AS was_price, o.unit, NULL AS veg_id, o.ends_on FROM offers o WHERE $where $order LIMIT " . (int)$limit);
            $q->execute([$today]);
            $rows = $q->fetchAll();
        }
        // An offer linked to a vegetable that is on sale gets a "+" button; any other offer has veg_id cleared.
        // The linked vegetable also lends its photo. (Two queries, not a JOIN: the two tables can use different text collations.)
        $ids = array_values(array_unique(array_filter(array_column($rows, 'veg_id'))));
        $vegs = [];
        if ($ids) {
            $q = db()->prepare('SELECT veg_id, name, image_url, is_available FROM vegetables WHERE veg_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $q->execute($ids);
            foreach ($q->fetchAll() as $v) $vegs[$v['veg_id']] = $v;
        }
        $now = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
        foreach ($rows as &$r) {
            $v = $vegs[$r['veg_id'] ?? ''] ?? null;
            $r['photo'] = fs_offer_photo($v);
            $r['save']  = fs_offer_save_percent($r['was_price'] ?? null, $r['price']);
            $r['left']  = fs_offer_countdown($r['ends_on'] ?? null, $now);
            if (!$v || !(int)$v['is_available']) $r['veg_id'] = null;
        }
        unset($r);
        return $rows;
    } catch (Throwable $e) {
        return [];   // no table yet, or no database: the shop simply shows no strip
    }
}
