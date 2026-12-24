<?php
/**
 * FreshSupply - delivery.php
 *
 * Confirming a delivery. An order can only become "delivered" together with how it was paid:
 *   cash  the delivery person collected the money
 *   upi   the customer paid by UPI; a transaction ID or a photo of the payment screen is required
 *
 * The mode, the reference, the time and who confirmed it are kept on the order. The photo goes to the
 * database (files written into the site folder are lost on publish) and is shown to admins only.
 * Columns and the table are added on first use, like the other small schema changes here.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/veg_photos.php';

const FS_PROOF_NAME = '/^[a-f0-9]{16}\\.(jpg|png|webp)$/D';
const FS_PROOF_MAX_BYTES = 8 * 1024 * 1024;

function fs_ensure_delivery_columns(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $have = [];
        foreach (db()->query('SHOW COLUMNS FROM orders')->fetchAll(PDO::FETCH_COLUMN) as $c) $have[$c] = true;
        $add = ['pay_mode' => 'VARCHAR(8) NULL DEFAULT NULL', 'pay_ref' => 'VARCHAR(40) NULL DEFAULT NULL',
                'pay_proof' => 'VARCHAR(24) NULL DEFAULT NULL', 'paid_at' => 'DATETIME NULL DEFAULT NULL', 'paid_by' => 'VARCHAR(60) NULL DEFAULT NULL'];
        foreach ($add as $col => $def) if (empty($have[$col])) db()->exec("ALTER TABLE orders ADD COLUMN $col $def");
        db()->exec('CREATE TABLE IF NOT EXISTS order_proofs (
            name VARCHAR(24) NOT NULL PRIMARY KEY,
            order_id VARCHAR(30) NOT NULL,
            data MEDIUMBLOB NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_order (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('[FreshSupply] delivery column check failed: ' . $e->getMessage());
        return $ok = false;
    }
}

/**
 * How an order was paid, whatever age it is: ['mode' => cash|upi|razorpay|'' , 'ref' => string, 'proof' => bool, 'paid_at' => db time|null].
 * Orders delivered before this existed have no mode ('' ); earlier online payments are kept as 'razorpay'.
 */
function fs_order_paid(array $o): array {
    $mode = (string)($o['pay_mode'] ?? '');
    if (in_array($mode, ['cash', 'upi'], true)) {
        return ['mode' => $mode, 'ref' => (string)($o['pay_ref'] ?? ''), 'proof' => !empty($o['pay_proof']), 'paid_at' => $o['paid_at'] ?? null];
    }
    if (function_exists('fs_order_payment')) {
        [$m, $ref] = fs_order_payment((string)($o['instructions'] ?? ''));
        if ($m === 'razorpay') return ['mode' => 'razorpay', 'ref' => $ref, 'proof' => false, 'paid_at' => null];
    }
    return ['mode' => '', 'ref' => '', 'proof' => false, 'paid_at' => null];
}

function fs_pay_mode_label(string $mode): string {
    return ['cash' => 'Cash', 'upi' => 'UPI', 'razorpay' => 'Paid online'][$mode] ?? '';
}

/**
 * Check an uploaded payment photo and store it. Returns [name, null] or [null, error message].
 * @param array $file one entry of $_FILES
 */
function fs_proof_save(array $file, string $orderId): array {
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) return [null, 'That photo is too large. Please use a smaller one.'];
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) return [null, 'The photo did not upload. Please try again.'];
    if ((int)$file['size'] > FS_PROOF_MAX_BYTES) return [null, 'That photo is too large (8 MB at most).'];
    $extByMime = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($extByMime[$mime]) || @getimagesize($file['tmp_name']) === false) return [null, 'Only JPG, PNG or WebP photos are allowed.'];
    try {
        // Big enough to read a transaction ID on a payment screen, small enough to keep the database light.
        [$bytes, $ext] = fs_photo_shrink((string)file_get_contents($file['tmp_name']), $extByMime[$mime], 1400);
        $name = bin2hex(random_bytes(8)) . '.' . $ext;
        $st = db()->prepare('INSERT INTO order_proofs (name, order_id, data) VALUES (?, ?, ?)');
        $st->bindValue(1, $name);
        $st->bindValue(2, $orderId);
        $st->bindValue(3, $bytes, PDO::PARAM_LOB);
        $st->execute();
        return [$name, null];
    } catch (Throwable $e) {
        error_log('[FreshSupply] payment photo not saved: ' . $e->getMessage());
        return [null, 'Could not save the photo. Please try again.'];
    }
}

/**
 * Mark an order delivered and record how it was paid.
 * @param string      $mode 'cash' or 'upi'
 * @param string      $ref  UPI transaction ID (ignored for cash)
 * @param array|null  $file the uploaded payment photo, when there is one
 * @return array{0:bool,1:string} [done, message]
 */
function fs_confirm_delivery(string $orderId, string $mode, string $ref, ?array $file, string $by): array {
    if (!fs_ensure_delivery_columns()) return [false, 'Could not save the delivery. Please try again.'];
    $q = db()->prepare('SELECT status FROM orders WHERE order_id = ? LIMIT 1');
    $q->execute([$orderId]);
    $status = $q->fetchColumn();
    if ($status === false) return [false, 'Order not found.'];
    if ($status === 'delivered') return [false, 'This order is already marked delivered.'];
    if (in_array($status, ['cancelled', 'failed'], true)) return [false, 'A cancelled or failed order cannot be delivered.'];

    if (!in_array($mode, ['cash', 'upi'], true)) return [false, 'Choose how the customer paid: Cash or UPI.'];
    $ref = trim($ref);
    $hasFile = $file !== null && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $proof = null;
    if ($mode === 'upi') {
        if ($ref !== '' && !preg_match('/^[A-Za-z0-9._\\-\\/]{6,40}$/D', $ref)) return [false, 'The transaction ID looks wrong. Use 6 to 40 letters or numbers.'];
        if ($ref === '' && !$hasFile) return [false, 'For UPI, add the transaction ID or a photo of the payment screen.'];
        if ($hasFile) {
            [$proof, $problem] = fs_proof_save($file, $orderId);
            if ($proof === null) return [false, $problem];
        }
    } else {
        $ref = '';   // cash has no reference
    }

    $u = db()->prepare("UPDATE orders SET status = 'delivered', failure_reason = NULL, pay_mode = ?, pay_ref = ?, pay_proof = ?, paid_at = NOW(), paid_by = ?
                        WHERE order_id = ? AND status NOT IN ('delivered','cancelled','failed')");
    $u->execute([$mode, $ref !== '' ? $ref : null, $proof, mb_substr($by, 0, 60), $orderId]);
    if ($u->rowCount() < 1) {
        if ($proof !== null) db()->prepare('DELETE FROM order_proofs WHERE name = ?')->execute([$proof]);
        return [false, 'This order changed while you were saving. Please refresh and try again.'];
    }
    require_once __DIR__ . '/costing.php';
    fs_record_order_costs($orderId);   // what these vegetables cost is fixed now, for the profit report
    return [true, 'Delivered. ' . fs_pay_mode_label($mode) . ' payment recorded.'];
}
