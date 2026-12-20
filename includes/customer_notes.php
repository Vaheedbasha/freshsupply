<?php
/**
 * FreshSupply: private notes on a customer ("gate code 4321", "pays late", "likes small onions").
 * Only staff see them. Never shown to the customer or printed on invoices.
 */
function fs_ensure_customer_notes(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    db()->exec("CREATE TABLE IF NOT EXISTS customer_notes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        note TEXT NOT NULL,
        admin_name VARCHAR(60) NOT NULL DEFAULT '',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function fs_customer_notes(int $userId): array {
    fs_ensure_customer_notes();
    $s = db()->prepare('SELECT id, note, admin_name, created_at FROM customer_notes WHERE user_id = ? ORDER BY id DESC LIMIT 100');
    $s->execute([$userId]);
    return $s->fetchAll();
}

function fs_customer_note_add(int $userId, string $note, string $by): bool {
    $note = trim(preg_replace("/\r\n?/", "\n", $note));
    if ($userId <= 0 || $note === '') return false;
    fs_ensure_customer_notes();
    db()->prepare('INSERT INTO customer_notes (user_id, note, admin_name) VALUES (?, ?, ?)')->execute([$userId, mb_substr($note, 0, 1000), mb_substr($by, 0, 60)]);
    return true;
}

function fs_customer_note_delete(int $userId, int $noteId): bool {
    fs_ensure_customer_notes();
    $s = db()->prepare('DELETE FROM customer_notes WHERE id = ? AND user_id = ?');
    $s->execute([$noteId, $userId]);
    return $s->rowCount() > 0;
}

/** How many notes each of these customers has: [userId => n]. */
function fs_customer_note_counts(array $userIds): array {
    $userIds = array_values(array_filter(array_map('intval', $userIds)));
    if (!$userIds) return [];
    try {
        fs_ensure_customer_notes();
        $in = implode(',', $userIds);
        return array_map('intval', db()->query("SELECT user_id, COUNT(*) FROM customer_notes WHERE user_id IN ($in) GROUP BY user_id")->fetchAll(PDO::FETCH_KEY_PAIR));
    } catch (Throwable $e) { return []; }
}
