<?php
/**
 * FreshSupply - location pin API
 * POST JSON {lat, lng}: says whether the point is in town and which listed area it is in, if any.
 *
 * Privacy: the coordinates are not sent to any other service and nothing is stored here.
 * The address is always typed by the customer; a pin never writes it.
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
echo json_encode(['success' => true, 'area' => fs_nearest_area($geo[0], $geo[1])]);
