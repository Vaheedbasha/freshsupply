<?php
/**
 * FreshSupply — Admin Settings (MD3 Redesign)
 * Full control for full_admin: delivery fees, payment toggles, cutoff times, store hours.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('full_admin');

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
        foreach ($_POST['setting'] ?? [] as $key => $val) {
            $cleanKey = preg_replace('/[^a-z0-9_]/', '', $key);
            $cleanVal = trim((string)$val);
            // The secret is never sent back to the browser, so a blank box means "keep what is saved".
            if ($cleanKey === 'razorpay_key_secret' && $cleanVal === '') continue;
            $stmt->execute([$cleanKey, $cleanVal, $cleanVal]);
        }
        $msg = 'Settings saved successfully.';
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
    'same_day_cutoff_time'   => ['label' => 'Same-Day Cutoff Time', 'type' => 'time', 'default' => '11:00', 'hint' => 'Orders before this time can be same-day delivery'],
    'order_edit_cutoff'      => ['label' => 'Order Edit Cutoff Time', 'type' => 'time', 'default' => '22:00', 'hint' => 'After this time, orders cannot be edited/cancelled'],
    'store_open_time'        => ['label' => 'Store Open Time', 'type' => 'time', 'default' => '06:00', 'hint' => 'When ordering becomes available'],
    'store_close_time'       => ['label' => 'Store Close Time', 'type' => 'time', 'default' => '22:00', 'hint' => 'When ordering closes'],
    'store_open'             => ['label' => 'Store Open', 'type' => 'select', 'options' => ['1'=>'Open','0'=>'Closed'], 'default' => '1'],
    'cod_enabled'            => ['label' => 'COD Payment', 'type' => 'select', 'options' => ['1'=>'Enabled','0'=>'Disabled'], 'default' => '1'],
    'razorpay_enabled'       => ['label' => 'Razorpay Payment', 'type' => 'select', 'options' => ['1'=>'Enabled','0'=>'Disabled'], 'default' => '0'],
    'razorpay_key_id'        => ['label' => 'Razorpay Key ID', 'type' => 'text', 'default' => '', 'hint' => 'Required if Razorpay is enabled'],
    'razorpay_key_secret'    => ['label' => 'Razorpay Key Secret', 'type' => 'password', 'default' => '', 'hint' => 'Required if Razorpay is enabled'],
    'supplier_phone'         => ['label' => 'Supplier Phone Number', 'type' => 'text', 'default' => '9999999999', 'hint' => 'Displayed to customers for calling'],
    'supplier_whatsapp'      => ['label' => 'WhatsApp Number (with country code)', 'type' => 'text', 'default' => '9999999999', 'hint' => 'Include country code, e.g. 9999999999'],
];
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>FreshSupply — Settings</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-app.css">
  <style>
    .app-content { max-width: 900px; margin: 0 auto; padding: 24px; }
    .card { background: #fff; border-radius: 14px; padding: 24px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 24px; }
    .card h2 { font-size: 16px; font-weight: 700; margin-bottom: 18px; color: #1F2937; }
    .alert-success { background: #E8F5E9; color: #2E7D32; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 13px; font-weight: 500; }
    .alert-error { background: #FEF2F2; color: #E53935; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 13px; font-weight: 500; }
    @keyframes fadeIn { from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)} }
    .form-group { margin-bottom: 16px; }
    .form-group label { display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 5px; }
    .form-group .hint { font-size: 11px; color: #9CA3AF; margin-top: 3px; }
    .form-control { width: 100%; max-width: 400px; height: 44px; padding: 0 14px; border: 1.5px solid #D1D5DB; border-radius: 9px; font-family: 'Poppins', sans-serif; font-size: 14px; outline: none; transition: border-color 0.2s; background: #fff; }
    .form-control:focus { border-color: #4CAF50; box-shadow: 0 0 0 3px rgba(76,175,80,0.12); }
    select.form-control { cursor: pointer; appearance: none; -webkit-appearance: none; padding-right: 36px; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath fill='%236B7280' d='M1.41 0L6 4.58 10.59 0 12 1.41l-6 6-6-6z'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 12px center; }
    .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 24px; }
    @media (max-width: 640px) { .form-grid { grid-template-columns: 1fr; } }
    .btn-green { background: #2E7D32; color: #fff; border: none; padding: 12px 28px; border-radius: 10px; font-family: 'Poppins', sans-serif; font-size: 15px; font-weight: 600; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 8px; }
    .btn-green:hover { background: #43A047; }
    .btn-green:active { transform: scale(0.98); }
    .section-title { font-size: 14px; font-weight: 700; color: #2E7D32; margin: 24px 0 16px; padding-bottom: 8px; border-bottom: 1px solid #E5E7EB; text-transform: uppercase; letter-spacing: 0.5px; }
    @media (max-width: 768px) { .card { padding: 16px; } .card h2 { font-size: 14px; } .form-control { max-width: 100%; height: 46px; } }
    @media (max-width: 480px) { .card { padding: 12px; } .btn-green { width: 100%; justify-content: center; } .section-title { font-size: 13px; } }
  </style>
</head>
<body>

<!-- Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<div class="app-bar">
  <div class="app-bar-left">
    <button class="app-bar-hamburger" onclick="toggleSidebar()" aria-label="Toggle sidebar">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
        <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
      </svg>
    </button>
    <div class="app-bar-logo">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M12 22V12"/><path d="M12 12C12 12 6 9 4 3c4 0 8 3 8 9z"/>
        <path d="M12 12c0 0 6-3 8-9-4 0-8 3-8 9z"/>
      </svg>
    </div>
    <div>
      <div class="app-bar-title">Settings <span class="app-bar-role">Full Admin</span></div>
    </div>
  </div>
  <div class="app-bar-actions">
    <span style="font-size:12px;opacity:0.85;"><?= htmlspecialchars($admin['username']) ?></span>
    <a href="?logout=1" class="app-bar-btn">Logout</a>
  </div>
</div>

<!-- Sidebar Drawer -->
<div class="sidebar-drawer" id="sidebarDrawer">
  <div class="sidebar-header">
    <div class="sidebar-avatar">👤</div>
    <div class="sidebar-user-info">
      <div class="sidebar-user-name"><?= htmlspecialchars($admin['username']) ?></div>
      <div class="sidebar-user-role">Full Admin</div>
    </div>
  </div>
  <nav class="sidebar-nav">
    <a href="index.php" class="sidebar-nav-item">
      <span class="sidebar-nav-icon">📊</span>
      <span class="sidebar-nav-label">Dashboard</span>
    </a>
    <a href="orders.php" class="sidebar-nav-item">
      <span class="sidebar-nav-icon">📋</span>
      <span class="sidebar-nav-label">Orders</span>
      <span class="sidebar-nav-badge" id="sidebarPendingBadge"></span>
    </a>
    <a href="vegetables.php" class="sidebar-nav-item">
      <span class="sidebar-nav-icon">🥦</span>
      <span class="sidebar-nav-label">Vegetables</span>
    </a>
    <a href="settings.php" class="sidebar-nav-item active">
      <span class="sidebar-nav-icon">⚙️</span>
      <span class="sidebar-nav-label">Settings</span>
    </a>
  </nav>
  <div class="sidebar-footer">
    <a href="?logout=1" class="sidebar-logout-btn">🚪 Logout</a>
  </div>
</div>

<!-- Bottom Tab Bar (Mobile) -->
<div class="tab-bar">
  <a href="index.php" class="tab-item"><span class="tab-icon">📊</span><span class="tab-label">Dashboard</span></a>
  <a href="orders.php" class="tab-item"><span class="tab-icon">📋</span><span class="tab-label">Orders</span></a>
  <a href="vegetables.php" class="tab-item"><span class="tab-icon">🥦</span><span class="tab-label">Vegetables</span></a>
  <a href="settings.php" class="tab-item active"><span class="tab-icon">⚙️</span><span class="tab-label">Settings</span></a>
</div>

<div class="app-content">

  <?php if ($msg): ?><div class="app-alert app-alert-success">✓ <?= htmlspecialchars($msg) ?></div><?php endif; ?>
  <?php if ($msgErr): ?><div class="app-alert app-alert-error">✕ <?= htmlspecialchars($msgErr) ?></div><?php endif; ?>

  <form method="POST">
    <div class="card">
      <h2>🚚 Delivery & Orders</h2>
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
          <label for="s_store_open"><?= $settingMeta['store_open']['label'] ?></label>
          <select id="s_store_open" name="setting[store_open]" class="form-control">
            <?php foreach ($settingMeta['store_open']['options'] as $val => $label): ?>
              <option value="<?= $val ?>" <?= settingValue($settings, 'store_open', '1') === (string)$val ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

    <div class="card">
      <h2>⏰ Delivery Timing</h2>
      <div class="form-grid">
        <div class="form-group">
          <label for="s_same_day_cutoff_time"><?= $settingMeta['same_day_cutoff_time']['label'] ?></label>
          <input type="time" id="s_same_day_cutoff_time" name="setting[same_day_cutoff_time]" class="form-control" value="<?= htmlspecialchars($settings['same_day_cutoff_time'] ?? $settingMeta['same_day_cutoff_time']['default']) ?>">
          <div class="hint"><?= $settingMeta['same_day_cutoff_time']['hint'] ?></div>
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
      <h2>💳 Payment Methods</h2>
      <div class="form-grid">
        <div class="form-group">
          <label for="s_cod_enabled"><?= $settingMeta['cod_enabled']['label'] ?></label>
          <select id="s_cod_enabled" name="setting[cod_enabled]" class="form-control">
            <?php foreach ($settingMeta['cod_enabled']['options'] as $val => $label): ?>
              <option value="<?= $val ?>" <?= settingValue($settings, 'cod_enabled', '1') === (string)$val ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="s_razorpay_enabled"><?= $settingMeta['razorpay_enabled']['label'] ?></label>
          <select id="s_razorpay_enabled" name="setting[razorpay_enabled]" class="form-control">
            <?php foreach ($settingMeta['razorpay_enabled']['options'] as $val => $label): ?>
              <option value="<?= $val ?>" <?= settingValue($settings, 'razorpay_enabled', '0') === (string)$val ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="s_razorpay_key_id"><?= $settingMeta['razorpay_key_id']['label'] ?></label>
          <input type="text" id="s_razorpay_key_id" name="setting[razorpay_key_id]" class="form-control" value="<?= htmlspecialchars($settings['razorpay_key_id'] ?? '') ?>">
          <div class="hint"><?= $settingMeta['razorpay_key_id']['hint'] ?></div>
        </div>
        <div class="form-group">
          <label for="s_razorpay_key_secret"><?= $settingMeta['razorpay_key_secret']['label'] ?></label>
          <input type="password" id="s_razorpay_key_secret" name="setting[razorpay_key_secret]" class="form-control" value="" autocomplete="new-password" placeholder="<?= !empty($settings['razorpay_key_secret']) ? 'Saved. Leave blank to keep it' : 'Paste your secret' ?>">
          <div class="hint"><?= $settingMeta['razorpay_key_secret']['hint'] ?></div>
        </div>
      </div>
    </div>

    <div class="card">
      <h2>📞 Contact</h2>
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
      <button type="submit" name="save_settings" class="btn-green">💾 Save All Settings</button>
    </div>
  </form>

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

</body>
</html>
