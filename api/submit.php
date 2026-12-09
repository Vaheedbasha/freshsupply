<?php
/**
 * FreshSupply - api/submit.php
 *
 * Retired. Orders are saved by api/place-order.php, which prices the cart on the server
 * and sends the order to Google Sheets itself. This old endpoint forwarded whatever a
 * visitor posted to the Apps Script URL and allowed any website to call it, so it now
 * only answers "gone".
 */
require_once __DIR__ . '/../includes/bootstrap.php';
http_response_code(410);
header('Content-Type: application/json');
echo json_encode(['success' => false, 'message' => 'This endpoint has been retired.']);
