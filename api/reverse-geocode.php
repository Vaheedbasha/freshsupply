<?php
/**
 * FreshSupply - Reverse geocode API
 * POST JSON {lat, lng}: turns the customer's current coordinates into address pieces
 * to pre-fill the delivery address.
 *
 * Privacy: the browser never talks to the map service; this server does, so the
 * customer's IP address is not shared with it. Only the two coordinates are sent,
 * nothing else, and nothing is stored here. The customer starts it by tapping
 * "Use my current location" and allowing the browser's location prompt.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/geo.php';
require_once BASEPATH . '/includes/areas.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required.']);
    exit;
}

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
if (!fs_rate_limit('reverse_geocode', $ip, 20, 600)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many location lookups. Please type your address.']);
    exit;
}

$data = json_decode((string)file_get_contents('php://input'), true);
$geo  = is_array($data) ? fs_clean_geo($data['lat'] ?? null, $data['lng'] ?? null) : null;
if (!$geo) {
    echo json_encode(['success' => false, 'message' => 'That does not look like a real location.']);
    exit;
}

if (!fs_geo_in_town($geo[0], $geo[1])) {
    echo json_encode(['success' => false, 'outside' => true, 'message' => 'You seem to be outside Guntakal. We deliver only in Guntakal.']);
    exit;
}
$area = fs_nearest_area($geo[0], $geo[1]);

$url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&zoom=18&accept-language=en'
     . '&lat=' . rawurlencode((string)$geo[0]) . '&lon=' . rawurlencode((string)$geo[1]);
$body = null;
if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_USERAGENT => 'FreshSupply-delivery-form/1.0', CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $res = curl_exec($ch);
    if ($res !== false && curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200) $body = $res;
    curl_close($ch);
}
if ($body === null && filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
    $ctx = stream_context_create(['http' => ['timeout' => 5, 'header' => "User-Agent: FreshSupply-delivery-form/1.0\r\n", 'ignore_errors' => true]]);
    $res = @file_get_contents($url, false, $ctx);
    if ($res !== false && isset($http_response_header[0]) && strpos($http_response_header[0], ' 200') !== false) $body = $res;
}
$parsed = $body ? fs_parse_reverse_geocode((array)json_decode($body, true)) : null;
if (!$parsed) {
    // Not an error for the customer: the pin still works, they just type the address.
    echo json_encode(['success' => false, 'area' => $area, 'message' => 'We could not read an address for this spot.']);
    exit;
}
echo json_encode(['success' => true, 'area' => $area] + $parsed);
