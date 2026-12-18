<?php
/**
 * FreshSupply — favourites.php
 * A signed-in customer's hearted vegetables, kept on their account so they follow them to any phone.
 * Guests keep theirs on the phone only (browser storage); the shop page merges the two at sign-in.
 */
require_once __DIR__ . '/db.php';

const FS_MAX_FAVOURITES = 40;

function fs_ensure_favourites_table(): void {
    db()->exec('CREATE TABLE IF NOT EXISTS user_favourites (
        user_id INT UNSIGNED NOT NULL,
        veg_id VARCHAR(20) NOT NULL,
        pos SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (user_id, veg_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/** Forget a customer's favourites (account deleted). Never throws. */
function fs_forget_favourites(int $userId): void {
    try {
        fs_ensure_favourites_table();
        db()->prepare('DELETE FROM user_favourites WHERE user_id = ?')->execute([$userId]);
    } catch (Throwable $e) { /* nothing to remove */ }
}
