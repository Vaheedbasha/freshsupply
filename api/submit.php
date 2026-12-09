<?php
/**
 * FreshSupply — api/submit.php
 * Handles order submission to Google Sheets via Apps Script webhook
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');

// Google Apps Script Web App URL
// ─────────────────────────────────────────────────────────────────────────────
// REPLACE the value below with your deployed Google Apps Script Web App URL.
// Steps:
//   1. Open Google Sheets → Extensions → Apps Script
//   2. Paste the code from docs/apps-script.gs
//   3. Deploy → New deployment → Web app → Execute as: Me → Access: Anyone
//   4. Copy the deployment URL and paste it here
// ─────────────────────────────────────────────────────────────────────────────
define('GOOGLE_SCRIPT_URL', 'PASTE_YOUR_APPS_SCRIPT_WEB_APP_URL');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['success' => false, 'message' => 'Method not allowed']);
  exit;
}

// Get JSON body
$rawBody = file_get_contents('php://input');
$data = json_decode($rawBody, true);

if (!$data) {
  http_response_code(400);
  echo json_encode(['success' => false, 'message' => 'Invalid JSON payload']);
  exit;
}

// Validate required fields
$required = ['hotel_id', 'hotel_name', 'delivery_date', 'items', 'total'];
foreach ($required as $field) {
  if (empty($data[$field])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => "Missing required field: $field"]);
    exit;
  }
}

$payload = [
  'order_id' => 'ORD-' . strtoupper(substr(md5(time()), 0, 6)),
  'timestamp'     => date('Y-m-d H:i:s'),
  'hotel_id'      => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $data['hotel_id'])),
  'hotel_name'    => htmlspecialchars(strip_tags($data['hotel_name']), ENT_QUOTES),
  'contact'       => htmlspecialchars(strip_tags($data['contact'] ?? ''), ENT_QUOTES),
  'delivery_date' => $data['delivery_date'],
  'items' => str_replace(', ', "\n", trim($data['items'] ?? '')),
  'subtotal'      => (int)($data['subtotal'] ?? 0),
  'transport'     => (int)($data['transport'] ?? 39),
  'total'         => (int)($data['total'] ?? 0),
  'instructions'  => htmlspecialchars(strip_tags($data['instructions'] ?? ''), ENT_QUOTES),
];

// ---- Send to Google Apps Script ----
$scriptUrl = GOOGLE_SCRIPT_URL;

// Only attempt if a real URL is configured
if (strpos($scriptUrl, 'YOUR_SCRIPT_ID') !== false) {
  // Demo mode — no webhook configured, return success
  echo json_encode([
    'success' => true,
    'message' => 'Order logged (demo mode — webhook not configured)',
    'order_id' => 'ORD-' . strtoupper(substr(md5(time()), 0, 6)),
    'data' => $payload
  ]);
  exit;
}

$options = [
  'http' => [
    'header'  => "Content-Type: application/json\r\n",
    'method'  => 'POST',
    'content' => json_encode($payload),
    'timeout' => 10,
    'ignore_errors' => true,
  ]
];

$context  = stream_context_create($options);
$response = @file_get_contents($scriptUrl, false, $context);

if ($response === false) {
  // Fallback: log to local file
  $logFile = __DIR__ . '/../orders.log';
  $logLine = json_encode($payload) . "\n";
  file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX);

  echo json_encode([
    'success' => true,
    'message' => 'Order saved locally (webhook unreachable)',
    'order_id' => 'ORD-' . strtoupper(substr(md5(time()), 0, 6)),
  ]);
  exit;
}

$responseData = json_decode($response, true);

if (isset($responseData['result']) && $responseData['result'] === 'success') {
  echo json_encode([
    'success'  => true,
    'message'  => 'Order submitted successfully',
    'order_id' => 'ORD-' . strtoupper(substr(md5(time()), 0, 6)),
  ]);
} else {
  http_response_code(500);
  echo json_encode([
    'success' => false,
    'message' => 'Webhook error. Please try again.',
    'debug'   => $responseData
  ]);
}