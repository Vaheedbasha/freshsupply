<?php
/**
 * FreshSupply — saved_carts.php
 * A signed-in customer's cart is copied to the server a few seconds after it changes, so the shop can
 * see carts that were filled but never ordered (Admin > Orders > Unfinished carts) and send a friendly
 * WhatsApp nudge. One row per customer; it is removed when they place an order or empty the cart.
 * Only vegetable ids, quantities and the shop's own current names and prices are stored.
 */
require_once __DIR__ . '/db.php';

function fs_ensure_saved_carts_table(): void {
    db()->exec('CREATE TABLE IF NOT EXISTS saved_carts (
        user_id INT UNSIGNED NOT NULL PRIMARY KEY,
        items TEXT NOT NULL,
        item_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_updated (updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/** Forget a customer's saved cart (order placed, or cart emptied). Never throws. */
function fs_forget_saved_cart(int $userId): void {
    try {
        fs_ensure_saved_carts_table();
        db()->prepare('DELETE FROM saved_carts WHERE user_id = ?')->execute([$userId]);
    } catch (Throwable $e) { /* not worth failing an order for */ }
}
