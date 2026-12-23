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
