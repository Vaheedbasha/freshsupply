<?php
/**
 * FreshSupply - uploaded vegetable photos.
 *
 * They are kept in the database, not in the site folder: publishing replaces that
 * folder's contents and removed every uploaded file. photo.php serves them.
 */
require_once __DIR__ . '/db.php';

const FS_PHOTO_NAME = '/^[a-f0-9]{16}\\.(jpg|png|webp)$/D';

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
