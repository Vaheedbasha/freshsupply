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

/**
 * Turn the answer of OpenStreetMap's reverse lookup into the pieces of an address.
 * Pure function (no network) so it can be tested.
 */
function fs_parse_reverse_geocode(array $j): ?array {
    $a = $j['address'] ?? null;
    if (!is_array($a)) return null;
    $street = array_filter([
        $a['house_number'] ?? '', $a['building'] ?? '',
        $a['road'] ?? ($a['pedestrian'] ?? ($a['footway'] ?? '')),
    ]);
    // The map labels all of Guntakal with its revenue village and "Urban": those are not the customer's area
    $area = '';
    foreach (['neighbourhood', 'suburb', 'quarter', 'residential', 'hamlet'] as $k) {
        $v = trim((string)($a[$k] ?? ''));
        if ($v !== '' && !preg_match('/^(guntakal( urban| mandal)?|timm?an[a]?ch[ae]rla)$/i', $v)) { $area = $v; break; }
    }
    $city = $a['city'] ?? ($a['town'] ?? ($a['village'] ?? ($a['municipality'] ?? ($a['county'] ?? ''))));
    $state = $a['state'] ?? '';
    $pin = preg_match('/^\d{6}$/', (string)($a['postcode'] ?? '')) ? $a['postcode'] : '';
    if (($a['county'] ?? '') === 'Guntakal Mandal' && in_array($pin, ['515801', '515803'], true)) $city = 'Guntakal';
    $line = trim(implode(', ', array_filter([implode(' ', $street), $area])), ' ,');
    if ($line === '' && $city === '') return null;
    $full = trim(implode(', ', array_filter([$line, $city, $state])) . ($pin ? ' - ' . $pin : ''));
    return [
        'line'    => mb_substr($line, 0, 255),
        'city'    => mb_substr((string)$city, 0, 100),
        'state'   => mb_substr((string)$state, 0, 100),
        'pincode' => $pin,
        'address' => mb_substr($full, 0, 300),
    ];
}
