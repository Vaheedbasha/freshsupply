<?php
/**
 * FreshSupply - admin/proof.php?f=<name>
 * A payment photo a delivery person added when confirming a delivery. Admin sign-in only; never cached.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/delivery.php';

if (!isAdminLoggedIn() || !adminCan('orders')) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); exit('Forbidden'); }
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

$name = is_string($_GET['f'] ?? null) ? $_GET['f'] : '';
$data = false;
if (preg_match(FS_PROOF_NAME, $name, $m)) {
    try {
        $q = db()->prepare('SELECT data FROM order_proofs WHERE name = ?');
        $q->execute([$name]);
        $data = $q->fetchColumn();
    } catch (Throwable $e) { /* no table yet, so no such photo */ }
}
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if ($data === false) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit('Not found'); }
header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$m[1]]);
header('Content-Length: ' . strlen($data));
echo $data;
