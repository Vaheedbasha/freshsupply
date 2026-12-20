<?php
/**
 * FreshSupply - announce.php
 * Messages the owner writes once and uses again: saved WhatsApp texts (holiday closure, offers) and the
 * announcement bar shown on the shop and cart pages. No SMS and no WhatsApp API: the admin page builds the
 * message for each customer and WhatsApp opens ready to send; a person presses send.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/store.php';

function fs_ensure_saved_messages(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS saved_messages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(60) NOT NULL,
            body TEXT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('[FreshSupply] saved messages table failed: ' . $e->getMessage());
        return $ok = false;
    }
}

/** Starting texts the owner can pick and edit. {name}, {offers} and {shop} are filled in for each customer. */
function fs_message_starters(): array {
    return [
        'Today\'s offers' => "Hi {name}, today's offers at {shop}:\n{offers}\nOrder on our site and we deliver to your door.",
        'Holiday closure' => "Hi {name}, {shop} will be closed from ___ to ___ for the holiday. Orders open again on ___. Thank you for your support!",
        'New on the list' => "Hi {name}, fresh stock is in at {shop}. Have a look at today's vegetables and order before the cutoff.",
        'Thank you' => "Hi {name}, thank you for ordering from {shop}. If anything was not right, reply here and we will fix it.",
    ];
}

/** The live offers as plain lines for a message: "- Sweet corn Rs 12/pc". */
function fs_offers_as_text(): string {
    require_once __DIR__ . '/offers.php';
    $lines = [];
    foreach (fs_active_offers(8) as $o) {
        $p = $o['price'] !== null ? ' Rs ' . rtrim(rtrim(number_format((float)$o['price'], 2, '.', ''), '0'), '.') . ($o['unit'] !== '' ? '/' . $o['unit'] : '') : '';
        $lines[] = '- ' . $o['title'] . $p . (!empty($o['left']) ? ' (' . strtolower($o['left']) . ')' : '');
    }
    return $lines ? implode("\n", $lines) : '(no offers right now)';
}

/** The announcement for the shop pages, or '' when there is none or it has ended. */
function fs_store_announcement(): string {
    try {
        $text = trim((string)getStoreSetting('store_announcement', ''));
        if ($text === '') return '';
        $end = trim((string)getStoreSetting('store_announcement_ends', ''));
        if ($end !== '' && $end < (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d')) return '';
        return mb_substr($text, 0, 240);
    } catch (Throwable $e) { return ''; }
}
