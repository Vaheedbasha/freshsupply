<?php
/**
 * FreshSupply - audit.php
 * "Who changed what": one row for every change an admin or staff member makes.
 * Written with fs_audit(); read on Admin > Activity. It never throws, so a logging problem cannot stop real work.
 */
require_once __DIR__ . '/db.php';

function fs_ensure_audit(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS audit_log (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            admin_id INT UNSIGNED NULL,
            actor VARCHAR(60) NOT NULL DEFAULT \'\',
            action VARCHAR(40) NOT NULL,
            target VARCHAR(80) NOT NULL DEFAULT \'\',
            detail VARCHAR(500) NOT NULL DEFAULT \'\',
            ip VARCHAR(45) NOT NULL DEFAULT \'\',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_created (created_at), KEY idx_action (action), KEY idx_actor (actor)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('[FreshSupply] audit table failed: ' . $e->getMessage());
        return $ok = false;
    }
}

/**
 * Record one change. $action is a short dotted name ("order.status", "veg.price"), $target what it was done to
 * ("ORD-1234", "Tomato"), $detail a plain sentence ("Pending to Confirmed"). $actor overrides the signed-in admin.
 */
function fs_audit(string $action, string $target = '', string $detail = '', ?string $actor = null): void {
    try {
        if (!fs_ensure_audit()) return;
        $adminId = isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null;
        if ($actor === null) $actor = (string)($_SESSION['admin_username'] ?? 'system');
        $ip = function_exists('fs_client_ip') ? (string)fs_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        db()->prepare('INSERT INTO audit_log (admin_id, actor, action, target, detail, ip) VALUES (?,?,?,?,?,?)')
            ->execute([$adminId ?: null, mb_substr($actor, 0, 60), mb_substr($action, 0, 40), mb_substr($target, 0, 80), mb_substr($detail, 0, 500), mb_substr($ip, 0, 45)]);
    } catch (Throwable $e) {
        error_log('[FreshSupply] audit write failed: ' . $e->getMessage());
    }
}

/** Words for the Activity page, by the first part of the action name. */
function fs_audit_group(string $action): string {
    $g = explode('.', $action)[0];
    return ['order' => 'Orders', 'veg' => 'Vegetables', 'stock' => 'Stock', 'offer' => 'Offers', 'customer' => 'Customers', 'settings' => 'Settings',
            'refund' => 'Refunds', 'staff' => 'Team', 'admin' => 'Sign-ins', 'broadcast' => 'Messages', 'push' => 'Notifications'][$g] ?? ucfirst($g);
}
