<?php
/**
 * FreshSupply, invoice.php
 * Sends the PDF invoice for one order.
 *
 *   GET  invoice.php?order=ORD-XXXXXXXX            a signed-in customer, for their own order
 *   GET  the same, signed in as an admin           any order (from the admin Orders page)
 *   POST order_id + phone                          a guest, who must give the phone number the order was placed with
 *                                                  (same check as Track Order, with its own limit of 15 tries per 15 minutes)
 *
 * Anything else gets the same plain "not found", so nobody can tell whether an order id exists.
 * The invoice is made once the order is delivered (that is when how it was paid is known).
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/invoice.php';

function fs_invoice_stop(int $status, string $text): void {
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $text;
    exit;
}

$method  = $_SERVER['REQUEST_METHOD'];
$orderId = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($method === 'POST' ? ($_POST['order_id'] ?? '') : ($_GET['order'] ?? '')));
if ($orderId === '' || strlen($orderId) > 30) fs_invoice_stop(404, 'Invoice not found.');

try {
    if ($method === 'POST') {
        $phone = trim((string)($_POST['phone'] ?? ''));
        if ($phone === '') fs_invoice_stop(404, 'Invoice not found.');
        if (!fs_rate_limit('invoice', fs_client_ip(), 15, 900)) fs_too_many(900);
        $q = db()->prepare('SELECT * FROM orders WHERE order_id = ? AND contact = ? LIMIT 1');
        $q->execute([$orderId, $phone]);
    } elseif (($method === 'GET' || $method === 'HEAD') && isAdminLoggedIn() && (adminCan('orders') || adminCan('customers'))) {
        // Staff who handle orders or customers can open the invoice of any order.
        $q = db()->prepare('SELECT * FROM orders WHERE order_id = ? LIMIT 1');
        $q->execute([$orderId]);
    } elseif ($method === 'GET' || $method === 'HEAD') {
        $key = orderOwnerKey();
        if ($key === null) {   // not signed in: send them to sign in, then they can open the invoice again from My Orders
            header('Location: login.php');
            exit;
        }
        $q = db()->prepare('SELECT * FROM orders WHERE order_id = ? AND hotel_id = ? LIMIT 1');
        $q->execute([$orderId, $key]);
    } else {
        fs_invoice_stop(405, 'Method not allowed.');
    }
    $order = $q->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('[FreshSupply] invoice lookup failed: ' . $e->getMessage());
    fs_invoice_stop(500, 'Could not prepare the invoice. Please try again.');
}

if (!$order) fs_invoice_stop(404, 'Invoice not found.');
if (!fs_invoice_allowed($order)) fs_invoice_stop(404, 'The invoice is ready once the order has been delivered.');

try {
    $pdf = fs_invoice_pdf(fs_invoice_data($order));
} catch (Throwable $e) {
    error_log('[FreshSupply] invoice build failed for ' . $orderId . ': ' . $e->getMessage());
    fs_invoice_stop(500, 'Could not prepare the invoice. Please try again.');
}

if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();
while (ob_get_level() > 0) @ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . fs_invoice_filename((string)$order['order_id']) . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if ($method !== 'HEAD') echo $pdf;
