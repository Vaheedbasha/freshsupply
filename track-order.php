<?php
/**
 * FreshSupply, Track Order
 * Guests can look up their order by Order ID + Phone number.
 * Shows current order status, items, and delivery details.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/areas.php';
require_once BASEPATH . '/includes/upi.php';
require_once BASEPATH . '/includes/auth.php';
$pageScripts = ['assets/js/fs-upi.js'];

$pageTitle = "Track Order";
$order = null;
$error = '';

$inputOrderId = trim($_GET['order_id'] ?? ($_POST['order_id'] ?? ''));
$inputPhone   = trim($_GET['phone'] ?? ($_POST['phone'] ?? ''));

$statusColors = [
    'pending'           => ['bg' => 'var(--st-pending-bg)', 'text' => 'var(--st-pending-fg)', 'icon' => ''],
    'confirmed'         => ['bg' => 'var(--st-confirmed-bg)', 'text' => 'var(--st-confirmed-fg)', 'icon' => ''],
    'out_for_delivery'  => ['bg' => 'var(--st-out-bg)', 'text' => 'var(--st-out-fg)', 'icon' => ''],
    'delivered'         => ['bg' => 'var(--st-delivered-bg)', 'text' => 'var(--st-delivered-fg)', 'icon' => ''],
    'failed'            => ['bg' => 'var(--st-failed-bg)', 'text' => 'var(--st-failed-fg)', 'icon' => ''],
    'cancelled'         => ['bg' => 'var(--st-failed-bg)', 'text' => 'var(--st-failed-fg)', 'icon' => ''],
];

$statusPipeline = [
    'confirmed' => 1,
    'out_for_delivery' => 2,
    'delivered' => 3,
];

if ($inputOrderId && $inputPhone) {
    // Order IDs are short, so stop people guessing them: 15 lookups per 15 minutes per visitor.
    if (!fs_rate_limit('track_order', fs_client_ip(), 15, 900)) { fs_too_many(900); }
    try {
        $stmt = db()->prepare(
            "SELECT * FROM orders WHERE order_id = ? AND contact = ? LIMIT 1"
        );
        $stmt->execute([$inputOrderId, $inputPhone]);
        $order = $stmt->fetch();
        if (!$order) {
            $error = 'No order found with this Order ID and Phone number.';
        }
    } catch (Exception $e) {
        $error = 'Could not look up order. Please try again.';
    }
}

ob_start();
?>
<main class="page-wrapper" id="main-content" tabindex="-1">

  <h1 style="font-size:20px;font-weight:700;color:var(--text-primary);margin-bottom:6px;">Track Order</h1>
  <p style="font-size:13px;color:var(--text-muted);margin-bottom:20px;">Enter your Order ID and Phone number to track your delivery.</p>

  <?php if ($error): ?>
    <div style="background:var(--fs-danger-bg);color:var(--fs-danger);padding:12px 16px;border-radius:10px;font-size:13px;font-weight:500;margin-bottom:16px;"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <!-- Search form -->
  <form method="POST" id="trackForm"<?= !$order && !$error && $inputOrderId !== '' && $inputPhone === '' ? ' data-open' : '' ?> style="background:var(--card-bg);border-radius:16px;padding:20px;max-width:480px;">
    <div style="margin-bottom:14px;">
      <label style="display:block;font-size:13px;font-weight:500;color:var(--text-secondary);margin-bottom:5px;" for="trackOrderId">Order ID</label>
      <input type="text" id="trackOrderId" name="order_id" value="<?= htmlspecialchars($inputOrderId) ?>" placeholder="e.g. ORD-XXXXXXXX" style="width:100%;height:46px;padding:0 14px;border:1.5px solid var(--border-input);border-radius:10px;font-family:inherit;font-size:14px;outline:none;background:var(--card-bg);color:var(--text-primary);" required>
    </div>
    <div style="margin-bottom:16px;">
      <label style="display:block;font-size:13px;font-weight:500;color:var(--text-secondary);margin-bottom:5px;" for="trackPhone">Phone Number</label>
      <input type="tel" id="trackPhone" name="phone" autocomplete="tel" value="<?= htmlspecialchars($inputPhone) ?>" placeholder="10-digit mobile number" style="width:100%;height:46px;padding:0 14px;border:1.5px solid var(--border-input);border-radius:10px;font-family:inherit;font-size:14px;outline:none;background:var(--card-bg);color:var(--text-primary);" required>
    </div>
    <button type="submit" class="btn-green" style="width:100%;height:48px;border:none;font-size:16px;font-weight:600;cursor:pointer;">Track Order</button>
  </form>

  <?php if ($order): 
    $status = $order['status'] ?? 'pending';
    if ($status === 'processing') $status = 'confirmed';   // Confirmed and Processing are one stage
    $sc = $statusColors[$status] ?? $statusColors['pending'];
    $itemsList = json_decode($order['items'] ?? '[]', true) ?: [];
    $currentStep = $statusPipeline[$status] ?? 0;
  ?>
  <div style="margin-top:24px;background:var(--card-bg);border-radius:16px;padding:24px;max-width:600px;">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:10px;">
      <div>
        <div style="font-size:12px;color:var(--text-muted);">Order ID</div>
        <div style="font-size:16px;font-weight:700;color:var(--text-primary);"><?= htmlspecialchars($order['order_id']) ?></div>
      </div>
      <div style="background:<?= $sc['bg'] ?>;color:<?= $sc['text'] ?>;padding:6px 14px;border-radius:20px;font-size:13px;font-weight:600;">
        <?= $sc['icon'] ?> <?= ucfirst(str_replace('_', ' ', $status)) ?>
      </div>
    </div>

    <!-- Status pipeline -->
    <div style="margin-bottom:20px;">
      <div style="display:flex;align-items:center;gap:0;margin-bottom:8px;">
        <?php 
        $steps = [
            ['confirmed', 'Confirmed'],
            ['out_for_delivery', 'Out for Delivery'],
            ['delivered', 'Delivered'],
        ];
        foreach ($steps as $i => $step):
            $done = $statusPipeline[$step[0]] <= $currentStep;
            $isFailed = $status === 'failed' || $status === 'cancelled';
        ?>
        <div style="flex:1;text-align:center;">
          <div style="width:32px;height:32px;border-radius:50%;margin:0 auto 4px;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;<?= $isFailed ? 'background:var(--fs-danger-bg);color:var(--fs-danger);' : ($done ? 'background:var(--green-primary);color:#fff;' : 'background:var(--fs-surface-2);color:var(--fs-ink-3);') ?>">
            <?= $isFailed ? '' : ($done ? '' : ($i+1)) ?>
          </div>
          <div style="font-size:12.5px;color:<?= $done && !$isFailed ? 'var(--green-primary)' : 'var(--text-muted)' ?>;font-weight:500;"><?= $step[1] ?></div>
        </div>
        <?php if ($i < count($steps) - 1): ?>
        <div style="flex:0.5;height:2px;background:<?= ($done && !$isFailed) || ($status === 'failed' && $i < $currentStep - 1) ? 'var(--green-primary)' : 'var(--fs-line)' ?>;margin-bottom:18px;"></div>
        <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if (in_array($status, ['pending', 'confirmed', 'processing', 'out_for_delivery'], true) && fs_eta_label($order['eta_at'] ?? null) !== ''): ?>
    <div class="dash-eta"><span>Arriving by</span> <strong><?= htmlspecialchars(fs_eta_label($order['eta_at'])) ?></strong></div>
    <?php endif; ?>
    <?php if (!isPublicLoggedIn() && !in_array($status, ['delivered', 'cancelled', 'failed'], true)): ?>
    <div data-follow-order="<?= htmlspecialchars(json_encode(['id' => (string)$order['order_id'], 'phone' => $inputPhone])) ?>"></div>
    <?php endif; ?>
    <?php if (($upi = fs_upi_for_order($order)) !== null): ?>
    <div data-upi="<?= htmlspecialchars(json_encode($upi)) ?>" data-phone="<?= htmlspecialchars($inputPhone) ?>"></div>
    <?php endif; ?>

    <!-- Order details -->
    <div style="border-top:1px solid var(--border);padding-top:16px;">
      <div style="display:flex;justify-content:space-between;padding:6px 0;font-size:13px;">
        <span style="color:var(--text-secondary);">Customer</span>
        <span style="font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($order['hotel_name'] ?: '-') ?></span>
      </div>
      <div style="display:flex;justify-content:space-between;padding:6px 0;font-size:13px;">
        <span style="color:var(--text-secondary);">Delivery Date</span>
        <span style="font-weight:600;color:var(--text-primary);"><?= date('d M Y', strtotime($order['delivery_date'])) ?><?= fs_slot_label($order['delivery_slot'] ?? '') !== '' ? ', ' . htmlspecialchars(fs_slot_label($order['delivery_slot'])) : '' ?></span>
      </div>
      <?php if ($order['delivery_address']): ?>
      <div style="display:flex;justify-content:space-between;padding:6px 0;font-size:13px;">
        <span style="color:var(--text-secondary);">Address</span>
        <span style="font-weight:600;color:var(--text-primary);text-align:right;max-width:200px;"><?= htmlspecialchars($order['delivery_address']) ?></span>
      </div>
      <?php endif; ?>
      <div style="display:flex;justify-content:space-between;padding:6px 0;font-size:13px;border-top:1px solid var(--border);margin-top:6px;padding-top:10px;">
        <span style="color:var(--text-secondary);">Total</span>
        <span style="font-weight:700;color:var(--green-primary);font-size:16px;">₹<?= fs_money($order['total']) ?></span>
      </div>
    </div>

    <!-- Items -->
    <?php if (!empty($itemsList)): ?>
    <div style="border-top:1px solid var(--border);padding-top:14px;margin-top:12px;">
      <div style="font-size:12px;font-weight:600;color:var(--text-muted);margin-bottom:8px;">Items (<?= count($itemsList) ?>)</div>
      <table style="width:100%;border-collapse:collapse;font-size:13px;">
        <thead>
          <tr style="border-bottom:1px solid var(--border);">
            <th style="text-align:left;padding:6px 4px;color:var(--text-muted);font-weight:500;">Item</th>
            <th style="text-align:center;padding:6px 4px;color:var(--text-muted);font-weight:500;">Qty</th>
            <th style="text-align:right;padding:6px 4px;color:var(--text-muted);font-weight:500;">Price</th>
            <th style="text-align:right;padding:6px 4px;color:var(--text-muted);font-weight:500;">Total</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($itemsList as $itm): 
            $name = htmlspecialchars($itm['name'] ?? 'Unknown');
            $qty = (float)($itm['qty'] ?? 0);
            $unit = htmlspecialchars($itm['unit'] ?? 'Kg');
            $price = (float)($itm['price'] ?? 0);
            $lineTotal = $qty * $price;
          ?>
          <tr style="border-bottom:1px solid var(--bg);">
            <td style="padding:8px 4px;font-weight:600;"><?= $name ?></td>
            <td style="text-align:center;padding:8px 4px;color:var(--text-secondary);"><?= $qty ?> <?= $unit ?></td>
            <td style="text-align:right;padding:8px 4px;color:var(--text-secondary);">₹<?= fs_money($price) ?></td>
            <td style="text-align:right;padding:8px 4px;font-weight:700;">₹<?= fs_money($lineTotal) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <?php if ($status === 'delivered'): ?>
    <form method="POST" action="invoice.php" class="track-invoice">
      <input type="hidden" name="order_id" value="<?= htmlspecialchars($order['order_id']) ?>">
      <input type="hidden" name="phone" value="<?= htmlspecialchars($inputPhone) ?>">
      <button type="submit" class="btn-green track-invoice-btn">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        Download invoice (PDF)
      </button>
    </form>
    <?php endif; ?>

    <?php if ($order['failure_reason']): ?>
    <div style="background:var(--fs-danger-bg);color:var(--fs-danger);padding:10px 14px;border-radius:10px;font-size:12px;margin-top:14px;">
      <strong>Reason:</strong> <?= htmlspecialchars($order['failure_reason']) ?>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

<script>
// Fill in the order ID and phone from the last order placed on this phone, so nobody has to retype them.
(function () {
  try {
    var last = JSON.parse(localStorage.getItem('fs_last_order') || 'null');
    if (!last) return;
    var idEl = document.querySelector('input[name="order_id"]');
    var phEl = document.querySelector('input[name="phone"]');
    if (idEl && !idEl.value) idEl.value = last.id || '';
    if (phEl && !phEl.value && idEl && idEl.value === last.id) phEl.value = last.phone || '';
    // opened from a notification on the phone that placed the order: show it straight away (not again on Back)
    var form = document.getElementById('trackForm'), nav = performance.getEntriesByType('navigation')[0];
    if (form.hasAttribute('data-open') && phEl.value && !(nav && nav.type === 'back_forward')) form.requestSubmit();
  } catch (e) {}
})();
</script>
</main>
<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
?>
