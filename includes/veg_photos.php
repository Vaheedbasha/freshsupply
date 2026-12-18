<?php
/**
 * FreshSupply - uploaded vegetable photos.
 *
 * They are kept in the database, not in the site folder: publishing replaces that
 * folder's contents and removed every uploaded file. photo.php serves them.
 */
require_once __DIR__ . '/db.php';

const FS_PHOTO_NAME = '/^[a-f0-9]{16}\\.(jpg|png|webp)$/D';

/**
 * Make an uploaded picture small enough for a phone: at most $max pixels on the long side, re-encoded.
 * A phone photo is often 3 to 5 MB, but a card shows it about 110 pixels wide. Needs the GD extension;
 * without it, or if anything goes wrong, the picture is stored as it was sent.
 * Returns [bytes, extension].
 */
function fs_photo_shrink(string $bytes, string $ext, int $max = 600): array {
    if (!function_exists('imagecreatefromstring') || !function_exists('imagecopyresampled')) return [$bytes, $ext];
    try {
        $info = @getimagesizefromstring($bytes);
        if (!$info) return [$bytes, $ext];
        [$w, $h] = $info;
        if ($w < 1 || $h < 1 || $w * $h > 40000000) return [$bytes, $ext];            // too big to decode safely
        if (max($w, $h) <= $max && strlen($bytes) <= 150 * 1024) return [$bytes, $ext]; // already small
        $src = @imagecreatefromstring($bytes);
        if (!$src) return [$bytes, $ext];

        // Phone photos carry their rotation in EXIF, which re-encoding drops: apply it first.
        if ($ext === 'jpg' && function_exists('exif_read_data') && function_exists('imagerotate')) {
            $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes));
            $turn = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
            if ($turn) { $rot = @imagerotate($src, $turn, 0); if ($rot) { imagedestroy($src); $src = $rot; } }
        }
        $sw = imagesx($src); $sh = imagesy($src);
        $scale = min(1, $max / max($sw, $sh));
        $nw = max(1, (int)round($sw * $scale)); $nh = max(1, (int)round($sh * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        if ($ext !== 'jpg') {                                                          // keep transparency
            imagealphablending($dst, false); imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $sw, $sh);
        ob_start();
        $ok = $ext === 'png' ? imagepng($dst, null, 7)
            : ($ext === 'webp' && function_exists('imagewebp') ? imagewebp($dst, null, 80) : imagejpeg($dst, null, 80));
        $out = (string)ob_get_clean();
        imagedestroy($src); imagedestroy($dst);
        if (!$ok || $out === '' || strlen($out) >= strlen($bytes)) return [$bytes, $ext];
        // webp falls back to jpeg encoding above only when imagewebp is missing: then the type must change
        if ($ext === 'webp' && !function_exists('imagewebp')) $ext = 'jpg';
        return [$out, $ext];
    } catch (Throwable $e) {
        return [$bytes, $ext];
    }
}

/** Store one checked picture and return the address to save on the vegetable. */
function fs_photo_save(string $bytes, string $ext): string {
    db()->exec('CREATE TABLE IF NOT EXISTS veg_photos (
        name VARCHAR(24) NOT NULL PRIMARY KEY,
        data MEDIUMBLOB NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $name = bin2hex(random_bytes(8)) . '.' . $ext; // never reuse the visitor's file name
    $stmt = db()->prepare('INSERT INTO veg_photos (name, data) VALUES (?, ?)');
    $stmt->bindValue(1, $name);
    $stmt->bindValue(2, $bytes, PDO::PARAM_LOB);
    $stmt->execute();
    return 'photo.php?f=' . $name;
}
