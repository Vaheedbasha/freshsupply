<?php
/**
 * FreshSupply Admin Settings
 * Full control for full_admin: delivery fees, payment toggles, cutoff times, store hours.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/audit.php';
require_once BASEPATH . '/includes/areas.php';
require_once __DIR__ . '/../includes/upi.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('settings');

if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin  = currentAdmin();
$msg    = '';
$msgErr = '';

function loadAdminSettings(): array {
    $settings = [];
    try {
        $rows = db()->query("SELECT setting_key, setting_value FROM admin_settings")->fetchAll();
        foreach ($rows as $r) $settings[$r['setting_key']] = $r['setting_value'];
    } catch (Exception $e) {}
    try {
        $rows = db()->query("SELECT `key`, value FROM settings")->fetchAll();
        foreach ($rows as $r) { if (!isset($settings[$r['key']])) $settings[$r['key']] = $r['value']; }
    } catch (Exception $e) {}
    return $settings;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {
    try {
        $stmt = db()->prepare("INSERT INTO admin_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $before = loadAdminSettings();
        $changed = [];
        foreach ($_POST['setting'] ?? [] as $key => $val) {
            $cleanKey = preg_replace('/[^a-z0-9_]/', '', $key);
            $cleanVal = trim((string)$val);
            $builtIn = ['delivery_areas' => FS_DEFAULT_AREAS, 'delivery_slots' => FS_DEFAULT_SLOTS, 'delivery_pins' => FS_DEFAULT_PINS];
            if (isset($builtIn[$cleanKey])) {
                $cleanVal = str_replace("\r\n", "\n", $cleanVal);
                if ($cleanVal === trim(str_replace("\r\n", "\n", $builtIn[$cleanKey]))) $cleanVal = '';
            }
            if (strpos($cleanKey, 'razorpay_') === 0) continue;   // online payment is off: those settings are not editable
            if (strpos($cleanKey, 'vapid_') === 0) continue;       // the notification keys are never edited by hand
            if ($cleanKey === 'upi_id' && $cleanVal !== '' && !preg_match(FS_UPI_ID, $cleanVal)) { $badUpi = true; continue; }   // money would go to a mistyped ID
            if ((string)($before[$cleanKey] ?? '') !== $cleanVal) {
                $secret = (bool)preg_match('/pass|secret|token|key|gstin|fssai/', $cleanKey);
                $changed[] = $cleanKey . ($secret ? ' changed' : ': "' . mb_substr((string)($before[$cleanKey] ?? ''), 0, 40) . '" to "' . mb_substr($cleanVal, 0, 40) . '"');
            }
            $stmt->execute([$cleanKey, $cleanVal, $cleanVal]);
        }
        if ($changed) fs_audit('settings.save', 'Settings', implode('; ', $changed));
        $msg = 'Settings saved successfully.';
        if (!empty($badUpi)) $msgErr = 'The UPI ID was not saved: it should look like name@bank.';
    } catch (Exception $e) { error_log('[FreshSupply] settings save failed: ' . $e->getMessage()); $msgErr = 'Failed to save settings. Please try again.'; }
}

$settings = loadAdminSettings();

function settingValue(array $settings, string $key, string $default = ''): string {
    $val = $settings[$key] ?? $default;
    return is_string($val) ? $val : (string)$val;
}

$settingMeta = [
    'delivery_fee'           => ['label' => 'Delivery Fee (₹)', 'type' => 'number', 'default' => '39', 'hint' => 'Standard delivery charge'],
    'free_delivery_threshold'=> ['label' => 'Free Delivery Above (₹)', 'type' => 'number', 'default' => '500', 'hint' => 'Orders above this amount get free delivery'],
    'min_order_value'        => ['label' => 'Minimum Order Value (₹)', 'type' => 'number', 'default' => '100', 'hint' => 'Minimum subtotal to place an order'],
    'same_day_last_order'    => ['label' => 'Same-day orders until', 'type' => 'time', 'default' => '19:00', 'hint' => 'Orders placed by this time are delivered the same day. Deliveries start at 6:30 AM.'],
    'order_edit_cutoff'      => ['label' => 'Order Edit Cutoff Time', 'type' => 'time', 'default' => '22:00', 'hint' => 'After this time, orders cannot be edited/cancelled'],
    'store_open_time'        => ['label' => 'Store Open Time', 'type' => 'time', 'default' => '06:00', 'hint' => 'When ordering becomes available'],
    'store_close_time'       => ['label' => 'Store Close Time', 'type' => 'time', 'default' => '22:00', 'hint' => 'When ordering closes'],
    'store_closed_reason'    => ['label' => 'Reason shown when closed', 'type' => 'text', 'default' => '', 'hint' => 'Optional. Customers see it in the closed notice, for example: Closed for the festival, back on Monday.'],
    'low_stock_default'      => ['label' => 'Low-stock alert at', 'type' => 'number', 'default' => '5', 'hint' => 'Vegetables with a stock count raise an alert at this level (kg or pieces). You can set a different level for one vegetable.'],
    'store_open'             => ['label' => 'Store Open', 'type' => 'select', 'options' => ['1'=>'Open','0'=>'Closed'], 'default' => '1'],
    'cod_enabled'            => ['label' => 'Cash or UPI on delivery', 'type' => 'select', 'options' => ['1'=>'Enabled','0'=>'Disabled'], 'default' => '1'],
    'supplier_phone'         => ['label' => 'Supplier Phone Number', 'type' => 'text', 'default' => '9999999999', 'hint' => 'Displayed to customers for calling'],
    'order_notify_email'     => ['label' => 'Email new orders to', 'type' => 'text', 'default' => '', 'hint' => 'Owners who get an email for every new order and cancellation. Separate several addresses with commas. Blank: the shop mailbox (SMTP_USER).'],
    'supplier_whatsapp'      => ['label' => 'WhatsApp Number (with country code)', 'type' => 'text', 'default' => '9999999999', 'hint' => 'Include country code, e.g. 9999999999'],
];
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>FreshSupply Admin: Settings</title>
  <?= fs_brand_icons() ?>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-app.css">
  <style>
    .app-content { max-width: 900px; margin: 0 auto; padding: 24px; }
    .card { background: var(--fs-surface); border-radius: 14px; padding: 24px; margin-bottom: 24px; }
    .card h2 { font-size: 16px; font-weight: 700; margin-bottom: 18px; color: var(--fs-ink); }
    .alert-success { background: var(--fs-leaf-tint); color: var(--fs-leaf); padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 13px; font-weight: 500; }
    .alert-error { background: var(--fs-danger-bg); color: var(--fs-danger); padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 13px; font-weight: 500; }
    @keyframes fadeIn { from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)} }
    .form-group { margin-bottom: 16px; }
    .form-group label { display: block; font-size: 13px; font-weight: 600; color: var(--fs-ink); margin-bottom: 5px; }
    .form-group .hint { font-size: 11px; color: var(--fs-ink-3); margin-top: 3px; }
    .form-control { width: 100%; max-width: 400px; height: 44px; padding: 0 14px; border: 1.5px solid var(--fs-line-strong); border-radius: 9px; font-family: inherit; font-size: 14px; outline: none; transition: border-color 0.2s; background: var(--fs-surface); }
    .form-control:focus { border-color: var(--fs-leaf); }
    select.form-control { cursor: pointer; appearance: none; -webkit-appearance: none; padding-right: 36px; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath fill='%236B7280' d='M1.41 0L6 4.58 10.59 0 12 1.41l-6 6-6-6z'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 12px center; }
    .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 24px; }
    @media (max-width: 640px) { .form-grid { grid-template-columns: 1fr; } }
    .btn-green { background: var(--fs-leaf); color: var(--fs-on-leaf); border: none; padding: 12px 28px; border-radius: 10px; font-family: inherit; font-size: 15px; font-weight: 600; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 8px; }
    .btn-green:hover { background: var(--fs-leaf-dark); }
    .btn-green:active { transform: scale(0.98); }
    .section-title { font-size: 14px; font-weight: 700; color: var(--fs-leaf); margin: 24px 0 16px; padding-bottom: 8px; border-bottom: 1px solid var(--fs-line); text-transform: uppercase; letter-spacing: 0.5px; }
    @media (max-width: 768px) { .card { padding: 16px; } .card h2 { font-size: 14px; } .form-control { max-width: 100%; height: 46px; } }
    @media (max-width: 480px) { .card { padding: 12px; } .btn-green { width: 100%; justify-content: center; } .section-title { font-size: 13px; } }
  </style>
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
</head>
<body>
<?php adminThemeInit(); ?>
<?php adminChrome('settings', 'Settings', $admin, null); ?>

<div class="app-content">
  <?php adminHelp('settings'); ?>

  <?php if ($msg): ?><div class="app-alert app-alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
  <?php if ($msgErr): ?><div class="app-alert app-alert-error"><?= htmlspecialchars($msgErr) ?></div><?php endif; ?>

  <form method="POST">
    <div class="card">
      <h2>Delivery & Orders</h2>
      <div class="form-grid">
        <div class="form-group">
          <label for="s_delivery_fee"><?= $settingMeta['delivery_fee']['label'] ?></label>
          <input type="number" id="s_delivery_fee" name="setting[delivery_fee]" class="form-control" value="<?= htmlspecialchars($settings['delivery_fee'] ?? $settingMeta['delivery_fee']['default']) ?>">
          <div class="hint"><?= $settingMeta['delivery_fee']['hint'] ?></div>
        </div>
        <div class="form-group">
          <label for="s_free_delivery_threshold"><?= $settingMeta['free_delivery_threshold']['label'] ?></label>
          <input type="number" id="s_free_delivery_threshold" name="setting[free_delivery_threshold]" class="form-control" value="<?= htmlspecialchars($settings['free_delivery_threshold'] ?? $settingMeta['free_delivery_threshold']['default']) ?>">
          <div class="hint"><?= $settingMeta['free_delivery_threshold']['hint'] ?></div>
        </div>
        <div class="form-group">
          <label for="s_min_order_value"><?= $settingMeta['min_order_value']['label'] ?></label>
          <input type="number" id="s_min_order_value" name="setting[min_order_value]" class="form-control" value="<?= htmlspecialchars($settings['min_order_value'] ?? $settingMeta['min_order_value']['default']) ?>">
          <div class="hint"><?= $settingMeta['min_order_value']['hint'] ?></div>
        </div>
        <div class="form-group">
          <label for="s_low_stock_default"><?= $settingMeta['low_stock_default']['label'] ?></label>
          <input type="number" min="0" step="0.5" id="s_low_stock_default" name="setting[low_stock_default]" class="form-control" value="<?= htmlspecialchars($settings['low_stock_default'] ?? $settingMeta['low_stock_default']['default']) ?>">
          <div class="hint"><?= $settingMeta['low_stock_default']['hint'] ?></div>
        </div>
        <div class="form-group">
          <label for="s_store_open"><?= $settingMeta['store_open']['label'] ?></label>
          <select id="s_store_open" name="setting[store_open]" class="form-control">
            <?php foreach ($settingMeta['store_open']['options'] as $val => $label): ?>
              <option value="<?= $val ?>" <?= settingValue($settings, 'store_open', '1') === (string)$val ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="s_store_closed_reason"><?= $settingMeta['store_closed_reason']['label'] ?></label>
          <input type="text" id="s_store_closed_reason" name="setting[store_closed_reason]" class="form-control" maxlength="160" value="<?= htmlspecialchars($settings['store_closed_reason'] ?? '') ?>" placeholder="For example: Closed for the festival, back on Monday">
          <div class="hint"><?= $settingMeta['store_closed_reason']['hint'] ?></div>
        </div>
      </div>
    </div>

    <div class="card">
      <h2>Order emails</h2>
      <div class="form-group">
        <label for="s_order_notify_email"><?= $settingMeta['order_notify_email']['label'] ?></label>
        <input type="text" id="s_order_notify_email" name="setting[order_notify_email]" class="form-control" maxlength="300" placeholder="owner@example.com, partner@example.com" value="<?= htmlspecialchars($settings['order_notify_email'] ?? '') ?>">
        <div class="hint"><?= $settingMeta['order_notify_email']['hint'] ?></div>
      </div>
    </div>

    <div class="card">
      <h2>Invoice details</h2>
      <p class="hint" style="margin:-6px 0 16px;">Printed at the top of the PDF invoice customers download. Leave a box empty to leave that line off.</p>
      <div class="form-grid">
        <div class="form-group">
          <label for="s_invoice_business_name">Business name</label>
          <input type="text" id="s_invoice_business_name" name="setting[invoice_business_name]" class="form-control" maxlength="100" placeholder="FreshSupply" value="<?= htmlspecialchars($settings['invoice_business_name'] ?? '') ?>">
          <div class="hint">Blank: FreshSupply</div>
        </div>
        <div class="form-group">
          <label for="s_invoice_email">Business email</label>
          <input type="email" id="s_invoice_email" name="setting[invoice_email]" class="form-control" maxlength="120" placeholder="orders@example.com" value="<?= htmlspecialchars($settings['invoice_email'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label for="s_invoice_gstin">GSTIN</label>
          <input type="text" id="s_invoice_gstin" name="setting[invoice_gstin]" class="form-control" maxlength="20" value="<?= htmlspecialchars($settings['invoice_gstin'] ?? '') ?>">
          <div class="hint">Only if you have one</div>
        </div>
        <div class="form-group">
          <label for="s_invoice_fssai">FSSAI licence number</label>
          <input type="text" id="s_invoice_fssai" name="setting[invoice_fssai]" class="form-control" maxlength="20" value="<?= htmlspecialchars($settings['invoice_fssai'] ?? '') ?>">
          <div class="hint">Only if you have one</div>
        </div>
      </div>
      <div class="form-group">
        <label for="s_invoice_business_address">Business address</label>
        <textarea id="s_invoice_business_address" name="setting[invoice_business_address]" class="form-control" rows="3" maxlength="300" style="height:auto;padding:10px 14px;" placeholder="Shop no., street&#10;Area, City, PIN"><?= htmlspecialchars($settings['invoice_business_address'] ?? '') ?></textarea>
        <div class="hint">One line per row. Use English letters and numbers: other scripts cannot be printed on the PDF yet.</div>
      </div>
      <div class="form-group">
        <label for="s_invoice_note">Note at the bottom</label>
        <textarea id="s_invoice_note" name="setting[invoice_note]" class="form-control" rows="2" maxlength="300" style="height:auto;padding:10px 14px;" placeholder="For example: return and refund details, or a thank-you line"><?= htmlspecialchars($settings['invoice_note'] ?? '') ?></textarea>
      </div>
    </div>

    <div class="card">
      <h2>UPI payments</h2>
      <p class="hint" style="margin:-6px 0 16px;">With a UPI ID here, customers can pay by any UPI app. The money goes straight to this ID, and this site cannot see it arrive: check your UPI app before you hand over an order. A business UPI ID works best.</p>
      <div class="form-grid">
        <div class="form-group">
          <label for="s_upi_id">UPI ID</label>
          <input type="text" id="s_upi_id" name="setting[upi_id]" class="form-control" maxlength="128" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="name@bank" value="<?= htmlspecialchars($settings['upi_id'] ?? '') ?>">
          <div class="hint">Leave empty to hide UPI payment.</div>
        </div>
        <div class="form-group">
          <label for="s_upi_name">Name shown in the UPI app</label>
          <input type="text" id="s_upi_name" name="setting[upi_name]" class="form-control" maxlength="50" placeholder="FreshSupply" value="<?= htmlspecialchars($settings['upi_name'] ?? '') ?>">
        </div>
      </div>
    </div>

    <div class="card">
      <h2>Delivery Timing</h2>
      <div class="form-grid">
        <div class="form-group">
          <label for="s_same_day_last_order"><?= $settingMeta['same_day_last_order']['label'] ?></label>
          <input type="time" id="s_same_day_last_order" name="setting[same_day_last_order]" class="form-control" value="<?= htmlspecialchars($settings['same_day_last_order'] ?? $settingMeta['same_day_last_order']['default']) ?>">
          <div class="hint"><?= $settingMeta['same_day_last_order']['hint'] ?></div>
        </div>
        <div class="form-group">
          <label for="s_order_edit_cutoff"><?= $settingMeta['order_edit_cutoff']['label'] ?></label>
          <input type="time" id="s_order_edit_cutoff" name="setting[order_edit_cutoff]" class="form-control" value="<?= htmlspecialchars($settings['order_edit_cutoff'] ?? $settingMeta['order_edit_cutoff']['default']) ?>">
          <div class="hint"><?= $settingMeta['order_edit_cutoff']['hint'] ?></div>
        </div>
        <div class="form-group">
          <label for="s_store_open_time"><?= $settingMeta['store_open_time']['label'] ?></label>
          <input type="time" id="s_store_open_time" name="setting[store_open_time]" class="form-control" value="<?= htmlspecialchars($settings['store_open_time'] ?? $settingMeta['store_open_time']['default']) ?>">
        </div>
        <div class="form-group">
          <label for="s_store_close_time"><?= $settingMeta['store_close_time']['label'] ?></label>
          <input type="time" id="s_store_close_time" name="setting[store_close_time]" class="form-control" value="<?= htmlspecialchars($settings['store_close_time'] ?? $settingMeta['store_close_time']['default']) ?>">
        </div>
      </div>
    </div>

    <div class="card">
      <h2>Delivery areas and time slots</h2>
      <p class="hint" style="margin:-6px 0 16px;">The shop delivers only in Guntakal. Change the lists here; empty a box and save to get the starting list back.</p>
      <div class="form-group">
        <label for="s_delivery_slots">Time slots</label>
        <textarea id="s_delivery_slots" name="setting[delivery_slots]" class="form-control" rows="4" maxlength="300" style="height:auto;padding:10px 14px;"><?= htmlspecialchars(trim($settings['delivery_slots'] ?? '') !== '' ? $settings['delivery_slots'] : FS_DEFAULT_SLOTS) ?></textarea>
        <div class="hint">One slot per line, on the 24-hour clock: 07:00-08:00. For today, customers see only the slots that have not started. Same day closes at the cutoff time above.</div>
      </div>
      <div class="form-group">
        <label for="s_delivery_areas">Areas</label>
        <textarea id="s_delivery_areas" name="setting[delivery_areas]" class="form-control" rows="14" maxlength="6000" style="height:auto;padding:10px 14px;"><?= htmlspecialchars(trim($settings['delivery_areas'] ?? '') !== '' ? $settings['delivery_areas'] : FS_DEFAULT_AREAS) ?></textarea>
        <div class="hint">One area per line: <strong>Name | km from the shop | latitude,longitude</strong>. Only the name is required. The distance sets the arrival time the customer is told when ordering: about 30 minutes close by, up to 60 for the farthest (45 without a distance). A name written twice is shown once. The point lets "use my location" suggest the area.</div>
      </div>
      <div class="form-group">
        <label for="s_delivery_pins">PIN codes you deliver to</label>
        <input type="text" id="s_delivery_pins" name="setting[delivery_pins]" class="form-control" maxlength="200" value="<?= htmlspecialchars(trim($settings['delivery_pins'] ?? '') !== '' ? $settings['delivery_pins'] : FS_DEFAULT_PINS) ?>">
        <div class="hint">Separate with commas. An address with another PIN code cannot order.</div>
      </div>
    </div>

    <div class="card">
      <h2>Payment</h2>
      <p class="hint" style="margin:-6px 0 16px;">Customers pay the delivery person in cash or by UPI. The delivery person records which when marking the order delivered.</p>
      <div class="form-grid">
        <div class="form-group">
          <label for="s_cod_enabled"><?= $settingMeta['cod_enabled']['label'] ?></label>
          <select id="s_cod_enabled" name="setting[cod_enabled]" class="form-control">
            <?php foreach ($settingMeta['cod_enabled']['options'] as $val => $label): ?>
              <option value="<?= $val ?>" <?= settingValue($settings, 'cod_enabled', '1') === (string)$val ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

    <div class="card">
      <h2>Contact</h2>
      <div class="form-grid">
        <div class="form-group">
          <label for="s_supplier_phone"><?= $settingMeta['supplier_phone']['label'] ?></label>
          <input type="text" id="s_supplier_phone" name="setting[supplier_phone]" class="form-control" value="<?= htmlspecialchars($settings['supplier_phone'] ?? $settingMeta['supplier_phone']['default']) ?>">
          <div class="hint"><?= $settingMeta['supplier_phone']['hint'] ?></div>
        </div>
        <div class="form-group">
          <label for="s_supplier_whatsapp"><?= $settingMeta['supplier_whatsapp']['label'] ?></label>
          <input type="text" id="s_supplier_whatsapp" name="setting[supplier_whatsapp]" class="form-control" value="<?= htmlspecialchars($settings['supplier_whatsapp'] ?? $settingMeta['supplier_whatsapp']['default']) ?>">
          <div class="hint"><?= $settingMeta['supplier_whatsapp']['hint'] ?></div>
        </div>
      </div>
    </div>

    <div style="text-align:right;margin-bottom:20px;">
      <button type="submit" name="save_settings" class="btn-green">Save All Settings</button>
    </div>
  </form>

  <div class="card">
    <h2>Account</h2>
    <p class="hint" style="margin-bottom:12px;">Add a 6-digit code from your phone to the admin sign-in.</p>
    <a href="security.php" class="btn-outline" style="text-decoration:none;"><?= adminIcon('security', 18) ?> Sign-in security</a>
  </div>

</div>

<script>
// ── Sidebar Toggle ──
function toggleSidebar() {
  document.getElementById('sidebarDrawer').classList.toggle('open');
  document.getElementById('sidebarOverlay').classList.toggle('show');
}
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    document.getElementById('sidebarDrawer').classList.remove('open');
    document.getElementById('sidebarOverlay').classList.remove('show');
  }
});

// ── Update sidebar badge ──
(function() {
  async function updateBadge() {
    try {
      const res = await fetch('../api/admin-orders.php?action=dashboard_stats');
      const data = await res.json();
      if (!data.success) return;
      const badge = document.getElementById('sidebarPendingBadge');
      if (badge) {
        const pending = data.pending || 0;
        if (pending > 0) { badge.textContent = pending; badge.classList.add('show'); }
        else { badge.classList.remove('show'); }
      }
    } catch(e) {}
    setTimeout(updateBadge, 15000);
  }
  updateBadge();
})();
</script>

<?php adminThemeScript(); ?>
</body>
</html>
