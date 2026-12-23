<?php
/**
 * FreshSupply, credit-note.php
 * Sends the PDF credit note for one refund (credit-note.php?id=CN-00001).
 * A signed-in admin (order manager or full admin) can open any; a signed-in customer only their own.
 * Anything else gets the same plain "not found".
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/order_events.php';
require_once BASEPATH . '/includes/delivery.php';
require_once BASEPATH . '/includes/refunds.php';

function fs_cn_stop(int $status, string $text): void {
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $text;
    exit;
}

$id = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_GET['id'] ?? '')));
if (!preg_match('/^CN-\d{5,}$/', $id)) fs_cn_stop(404, 'Credit note not found.');

$row = fs_refund_find($id);
if (!$row) fs_cn_stop(404, 'Credit note not found.');

$allowed = false;
if (isAdminLoggedIn() && (adminCan('orders') || adminCan('customers') || adminCan('refunds'))) {
    $allowed = true;
} else {
    $key = orderOwnerKey();
    if ($key === null) { header('Location: login.php'); exit; }
    $allowed = hash_equals((string)$row['hotel_id'], (string)$key);
}
if (!$allowed) fs_cn_stop(404, 'Credit note not found.');

try {
    $pdf = fs_credit_note_pdf($row);
} catch (Throwable $e) {
    error_log('[FreshSupply] credit note failed for ' . $id . ': ' . $e->getMessage());
    fs_cn_stop(500, 'Could not prepare the credit note. Please try again.');
}

if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();
while (ob_get_level() > 0) @ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="FreshSupply-' . $id . '.pdf"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $pdf;
