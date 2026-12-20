<?php
/**
 * FreshSupply — store.php
 */
function getStoreSetting(string $key, string $default=''): string {
    static $cache=[];
    if (isset($cache[$key])) return $cache[$key];
    try {
        require_once BASEPATH.'/includes/db.php';
        // Try new admin_settings table first
        try {
            $stmt=db()->prepare("SELECT setting_value FROM admin_settings WHERE setting_key=? LIMIT 1");
            $stmt->execute([$key]); $row=$stmt->fetch();
            if ($row) { $cache[$key]=$row['setting_value']; return $cache[$key]; }
        } catch (Exception $e) { /* admin_settings may not exist yet */ }
        // Fallback to old settings table
        $stmt=db()->prepare("SELECT value FROM settings WHERE `key`=? LIMIT 1");
        $stmt->execute([$key]); $row=$stmt->fetch();
        $cache[$key]=$row?$row['value']:$default; return $cache[$key];
    } catch (Exception $e) { return $default; }
}
function isStoreOpen(): bool    { return (bool)(int)getStoreSetting('store_open','1'); }
/** The time the store opens, as people say it: "6:00 AM". Settings hold "06:00" or "06:00 AM". */
function fs_store_open_text(): string {
    $t = trim(getStoreOpenTime());
    $ts = strtotime($t);
    return $ts ? date('g:i A', $ts) : $t;
}
/** Why the store is closed, written by the owner in Admin > Settings. Empty when none. */
function fs_store_closed_reason(): string { return trim(getStoreSetting('store_closed_reason', '')); }
function getStoreOpenTime(): string { return getStoreSetting('store_open_time','06:00 AM'); }
function getMinOrderValue(): int    { return (int)getStoreSetting('min_order_value','100'); }
function getWhatsappNumber(): string { return getStoreSetting('supplier_whatsapp',SUPPLIER_WHATSAPP); }