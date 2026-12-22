<?php
/**
 * FreshSupply - upi.php
 *
 * Paying by any UPI app (GPay, PhonePe, Paytm ...). The customer's app pays the shop's UPI ID directly.
 * Nothing here can see the bank, so money is never marked received on the customer's word: "I have paid"
 * only records the claim, and staff check it in their own UPI app before delivering.
 * The UPI ID is set in Admin > Settings; until it is, the choice is not shown anywhere.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/store.php';

const FS_UPI_ID = '/^[A-Za-z0-9._\-]{2,64}@[A-Za-z][A-Za-z0-9.\-]{1,63}$/D';

/** ['id' => 'shop@bank', 'name' => 'Shop'] or null while no usable UPI ID is set. */
function fs_upi_account(): ?array {
    $id = trim(getStoreSetting('upi_id', ''));
    if (!preg_match(FS_UPI_ID, $id)) return null;
    $name = trim(getStoreSetting('upi_name', ''));
    return ['id' => $id, 'name' => mb_substr($name !== '' ? $name : 'FreshSupply', 0, 50)];
}

/** The link that opens a UPI app with the payee, amount and order number filled in. */
function fs_upi_link(array $account, string $orderId, float $amount): string {
    $q = http_build_query(['pa' => $account['id'], 'pn' => $account['name'], 'am' => number_format($amount, 2, '.', ''),
                           'cu' => 'INR', 'tn' => $orderId], '', '&', PHP_QUERY_RFC3986);
    return 'upi://pay?' . str_replace('%40', '@', $q);
}

/** What the pay button needs for this order row, or null when there is nothing to pay online. */
function fs_upi_for_order(array $o): ?array {
    $account = fs_upi_account();
    if (!$account || !empty($o['pay_mode']) || in_array($o['status'] ?? '', ['delivered', 'cancelled', 'failed'], true)) return null;
    $total = (float)$o['total'];
    return ['order_id' => (string)$o['order_id'], 'amount' => $total, 'upi_id' => $account['id'],
            'link' => fs_upi_link($account, (string)$o['order_id'], $total), 'claimed' => !empty($o['upi_claimed_at'])];
}

/** Make sure orders has upi_claimed_at and upi_claim_ref (once per request). */
function fs_ensure_order_upi_columns(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $have = [];
        foreach (db()->query('SHOW COLUMNS FROM orders')->fetchAll(PDO::FETCH_COLUMN) as $c) $have[$c] = true;
        if (empty($have['upi_claimed_at'])) db()->exec('ALTER TABLE orders ADD COLUMN upi_claimed_at DATETIME NULL DEFAULT NULL');
        if (empty($have['upi_claim_ref'])) db()->exec('ALTER TABLE orders ADD COLUMN upi_claim_ref VARCHAR(40) NULL DEFAULT NULL');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('[FreshSupply] UPI column check failed: ' . $e->getMessage());
        return $ok = false;
    }
}
