<?php
/**
 * FreshSupply - geo.php
 *
 * The optional "use my current location" pin on an order. The pin is only the
 * customer's coordinates (and how exact the phone says they are); the typed
 * address stays the main thing. Columns are added on first use, like the other
 * small schema changes in this project.
 */
require_once __DIR__ . '/db.php';

/** Make sure orders has geo_lat, geo_lng and geo_accuracy (once per request). */
function fs_ensure_order_geo_columns(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $have = [];
        foreach (db()->query("SHOW COLUMNS FROM orders")->fetchAll(PDO::FETCH_COLUMN) as $c) $have[$c] = true;
        if (empty($have['geo_lat'])) db()->exec('ALTER TABLE orders ADD COLUMN geo_lat DECIMAL(9,6) NULL DEFAULT NULL');
        if (empty($have['geo_lng'])) db()->exec('ALTER TABLE orders ADD COLUMN geo_lng DECIMAL(9,6) NULL DEFAULT NULL');
        if (empty($have['geo_accuracy'])) db()->exec('ALTER TABLE orders ADD COLUMN geo_accuracy INT UNSIGNED NULL DEFAULT NULL');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('order geo column check failed: ' . $e->getMessage());
        return $ok = false;
    }
}

/** A pin wider than this is not kept with a saved address: it would mislead every later delivery. */
const FS_ADDRESS_PIN_M = 100;

/** Make sure a saved address can keep its area and location pin (once per request). */
function fs_ensure_address_place_columns(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $have = [];
        foreach (db()->query('SHOW COLUMNS FROM user_addresses')->fetchAll(PDO::FETCH_COLUMN) as $c) $have[$c] = true;
        $add = ['area' => 'VARCHAR(80) NULL DEFAULT NULL', 'geo_lat' => 'DECIMAL(9,6) NULL DEFAULT NULL',
                'geo_lng' => 'DECIMAL(9,6) NULL DEFAULT NULL', 'geo_accuracy' => 'INT UNSIGNED NULL DEFAULT NULL',
                'geo_off' => 'TINYINT(1) NOT NULL DEFAULT 0'];   // geo_off: the customer removed the pin
        foreach ($add as $col => $def) if (empty($have[$col])) db()->exec("ALTER TABLE user_addresses ADD COLUMN $col $def");
        return $ok = true;
    } catch (Throwable $e) {
        error_log('address place column check failed: ' . $e->getMessage());
        return $ok = false;
    }
}

/**
 * Keep the area and pin sent for one of this customer's addresses. 'area' is stored when it is a listed one; 'geo'
 * ({lat, lng, accuracy}) when it is exact and in town; 'remove_pin' drops the pin and stops it being taken again.
 */
function fs_set_address_place(int $userId, int $id, array $data): void {
    if (!fs_ensure_address_place_columns()) return;
    $set = []; $args = [];
    $area = (string)($data['area'] ?? '');
    if ($area !== '' && in_array($area, array_column(fs_area_list(), 'name'), true)) { $set[] = 'area = ?'; $args[] = $area; }
    if (!empty($data['remove_pin'])) {
        $set[] = 'geo_lat = NULL, geo_lng = NULL, geo_accuracy = NULL, geo_off = 1';
    } elseif (is_array($data['geo'] ?? null)) {
        $pin = fs_clean_geo($data['geo']['lat'] ?? null, $data['geo']['lng'] ?? null, $data['geo']['accuracy'] ?? null);
        if ($pin && $pin[2] !== null && $pin[2] <= FS_ADDRESS_PIN_M && fs_geo_in_town($pin[0], $pin[1])) {
            $set[] = 'geo_lat = ?, geo_lng = ?, geo_accuracy = ?, geo_off = 0';
            array_push($args, $pin[0], $pin[1], $pin[2]);
        }
    }
    if (!$set) return;
    array_push($args, $id, $userId);
    db()->prepare('UPDATE user_addresses SET ' . implode(', ', $set) . ' WHERE id = ? AND user_id = ?')->execute($args);
}

/**
 * Clean coordinates from a request. Returns [lat, lng, accuracyMetres|null],
 * or null when they are missing or not real coordinates.
 */
function fs_clean_geo($lat, $lng, $accuracy = null): ?array {
    if (!is_numeric($lat) || !is_numeric($lng)) return null;
    $lat = (float)$lat; $lng = (float)$lng;
    if (!is_finite($lat) || !is_finite($lng)) return null;
    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) return null;
    if (abs($lat) < 0.0001 && abs($lng) < 0.0001) return null;   // (0,0) is what broken GPS reports
    $acc = null;
    if (is_numeric($accuracy) && (float)$accuracy >= 0) $acc = (int)min(100000, round((float)$accuracy));
    return [round($lat, 6), round($lng, 6), $acc];
}

/** A Google Maps link that drops a pin on the coordinates. */
function fs_maps_url(float $lat, float $lng): string {
    return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(number_format($lat, 6, '.', '') . ',' . number_format($lng, 6, '.', ''));
}
