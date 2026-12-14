<?php
/**
 * FreshSupply - photo.php?f=<name>: one uploaded vegetable photo from the database.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/veg_photos.php';
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

$name = is_string($_GET['f'] ?? null) ? $_GET['f'] : '';
$data = false;
if (preg_match(FS_PHOTO_NAME, $name, $m)) {
    try {
        $stmt = db()->prepare('SELECT data FROM veg_photos WHERE name = ?');
        $stmt->execute([$name]);
        $data = $stmt->fetchColumn();
    } catch (Throwable $e) { /* no table yet, so no such photo */ }
}

// A picture is the same for everyone and may be cached, so it must not carry a session.
header_remove('Set-Cookie');
header_remove('Pragma');
if ($data === false) {
    http_response_code(404);
    header('Cache-Control: no-store');
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not found');
}
// A new upload gets a new name, so a saved copy never goes out of date.
header('Cache-Control: public, max-age=31536000, immutable');
header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 31536000) . ' GMT');
header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$m[1]]);
header('Content-Length: ' . strlen($data));
echo $data;
