<?php
/**
 * FreshSupply — Admin Orders (MD3 App UI)
 * Order management with status pipeline. Both order_manager and full_admin can access.
 * Features: card-based accordion rows, AJAX status updates, mobile-first, auto-refresh
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
ob_start();

try {
    require_once __DIR__ . '/../includes/bootstrap.php';
    require_once BASEPATH . '/includes/db.php';
    require_once __DIR__ . '/../includes/auth.php';
    requireAdminLogin('order_manager');
    if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }
} catch (Exception $e) {
    if (headers_sent()) echo '<script>window.location.href="login.php";</script>';
    else header('Location: login.php');
    exit;
}

$admin  = currentAdmin();
$isFull = isFullAdmin();

// Pending count
$pendingCount = 0;
try { $pendingCount = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status='pending'")->fetchColumn(); }
catch (Exception $e) {}

// Handle POST status update
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $orderId = trim($_POST['order_id'] ?? '');
    $newStatus = $_POST['status'] ?? '';
    $failureReason = trim($_POST['failure_reason'] ?? '');
    $validStatuses = ['confirmed','processing','out_for_delivery','delivered','failed'];
    if ($orderId && in_array($newStatus, $validStatuses)) {
        if ($newStatus === 'failed' && !$failureReason) { $msg = 'Failure reason is required when marking an order as failed.'; }
        else {
            try { db()->prepare('UPDATE orders SET status=?, failure_reason=? WHERE order_id=?')->execute([$newStatus, $failureReason ?: null, $orderId]); $msg = 'Status updated successfully.'; }
            catch (Exception $e) { $msg = 'Failed to update status.'; }
        }
    }
}

// Pagination & Filtering
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = max(10, min(100, (int)($_GET['per_page'] ?? 20)));
$offset   = ($page - 1) * $perPage;
$searchQ  = trim($_GET['search'] ?? '');
$statusF  = trim($_GET['status'] ?? '');
$whereClauses = []; $whereParams = [];

if ($statusF && in_array($statusF, ['pending','confirmed','processing','out_for_delivery','delivered','cancelled','failed'])) {
    $whereClauses[] = 'status = ?'; $whereParams[] = $statusF;
}
if ($searchQ !== '') {
    $whereClauses[] = '(order_id LIKE ? OR hotel_name LIKE ? OR contact LIKE ?)';
    $like = '%' . $searchQ . '%'; $whereParams = array_merge($whereParams, [$like, $like, $like]);
}
$whereSQL = $whereClauses ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

$totalOrders = 0; $unfilteredTotal = 0;
try {
    $countStmt = db()->prepare("SELECT COUNT(*) FROM orders $whereSQL");
    $countStmt->execute($whereParams); $totalOrders = (int)$countStmt->fetchColumn();
    $unfilteredTotal = (int)db()->query("SELECT COUNT(*) FROM orders")->fetchColumn();
} catch (Exception $e) { $msg = 'Database error: ' . $e->getMessage(); }
$totalPages = max(1, (int)ceil($totalOrders / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

$orders = [];
try {
    $sql = "SELECT * FROM orders $whereSQL ORDER BY created_at DESC LIMIT $perPage OFFSET $offset";
    $stmt = db()->prepare($sql); $stmt->execute($whereParams); $orders = $stmt->fetchAll();
} catch (Exception $e) { $msg = 'Database error: ' . $e->getMessage(); }

function pageQuery(array $extra = []): string {
    $params = array_merge(['search'=>$_GET['search']??'','status'=>$_GET['status']??'','per_page'=>$_GET['per_page']??''], $extra);
    $parts = [];
    foreach ($params as $k => $v) { if ($v !== '' && $v !== null) $parts[] = urlencode($k) . '=' . urlencode((string)$v); }
    return '?' . implode('&', $parts);
}

$statusColors = [
    'pending'=>['#FFFBEB','#F59E0B'],'confirmed'=>['#E8F5E9','#2E7D32'],'processing'=>['#E3F2FD','#1565C0'],
    'out_for_delivery'=>['#F3E5F5','#7B1FA2'],'delivered'=>['#F3F4F6','#6B7280'],'failed'=>['#FEF2F2','#E53935'],'cancelled'=>['#FEF2F2','#E53935']
];
$statusOptions = ['confirmed','processing','out_for_delivery','delivered','failed'];
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>FreshSupply — Orders</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-app.css">
  <style>
    .app-content { max-width: 1280px; margin: 0 auto; }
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
      <div class="app-bar-title">Orders <span class="app-bar-role"><?= $isFull ? 'Full Admin' : 'Manager' ?></span></div>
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
      <div class="sidebar-user-role"><?= $isFull ? 'Full Admin' : 'Order Manager' ?></div>
    </div>
  </div>
  <nav class="sidebar-nav">
    <a href="index.php" class="sidebar-nav-item">
      <span class="sidebar-nav-icon">📊</span>
      <span class="sidebar-nav-label">Dashboard</span>
    </a>
    <a href="orders.php" class="sidebar-nav-item active">
      <span class="sidebar-nav-icon">📋</span>
      <span class="sidebar-nav-label">Orders</span>
      <span class="sidebar-nav-badge <?= $pendingCount > 0 ? 'show' : '' ?>" id="sidebarPendingBadge"><?= $pendingCount > 0 ? $pendingCount : '' ?></span>
    </a>
    <?php if ($isFull): ?>
    <a href="vegetables.php" class="sidebar-nav-item">
      <span class="sidebar-nav-icon">🥦</span>
      <span class="sidebar-nav-label">Vegetables</span>
    </a>
    <a href="settings.php" class="sidebar-nav-item">
      <span class="sidebar-nav-icon">⚙️</span>
      <span class="sidebar-nav-label">Settings</span>
    </a>
    <?php endif; ?>
  </nav>
  <div class="sidebar-footer">
    <a href="?logout=1" class="sidebar-logout-btn">🚪 Logout</a>
  </div>
</div>

<!-- Bottom Tab Bar (Mobile) -->
<div class="tab-bar">
  <a href="index.php" class="tab-item"><span class="tab-icon">📊</span><span class="tab-label">Dashboard</span></a>
  <a href="orders.php" class="tab-item active">
    <span class="tab-icon">📋</span><span class="tab-label">Orders</span>
    <?php if ($pendingCount > 0): ?><span class="tab-badge show"><?= $pendingCount ?></span><?php endif; ?>
  </a>
  <?php if ($isFull): ?>
  <a href="vegetables.php" class="tab-item"><span class="tab-icon">🥦</span><span class="tab-label">Vegetables</span></a>
  <a href="settings.php" class="tab-item"><span class="tab-icon">⚙️</span><span class="tab-label">Settings</span></a>
  <?php endif; ?>
</div>

<div class="app-content">

  <?php if ($msg): ?>
    <div class="app-alert <?= strpos($msg, 'successfully') !== false ? 'app-alert-success' : 'app-alert-error' ?>"><?= htmlspecialchars($msg) ?></div>
  <?php endif; ?>

  <div class="card">
    <div class="orders-toolbar">
      <h2>All Orders <span class="order-count"><?= number_format($totalOrders) ?> total</span></h2>
      <form class="toolbar-right" method="GET" id="filterForm" action="orders.php">
        <input type="search" name="search" id="orderSearch" placeholder="🔍 Search ID / name / phone…" value="<?= htmlspecialchars($searchQ) ?>" autocomplete="off">
        <select name="status" id="statusFilter">
          <option value="">All Statuses</option>
          <?php foreach (['pending','confirmed','processing','out_for_delivery','delivered','cancelled','failed'] as $s): ?>
            <option value="<?= $s ?>" <?= $statusF === $s ? 'selected' : '' ?>><?= ucfirst(str_replace('_',' ',$s)) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="button" class="btn-export" onclick="exportCSV()">📥 CSV</button>
        <input type="hidden" name="page" value="1">
      </form>
    </div>

    <?php if (empty($orders) && $totalOrders === 0 && !$searchQ && !$statusF): ?>
      <!-- Empty state: no orders at all -->
      <div class="empty-state">
        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round">
          <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/>
          <rect x="9" y="3" width="6" height="4" rx="1"/><line x1="9" y1="12" x2="15" y2="12"/><line x1="9" y1="16" x2="13" y2="16"/>
        </svg>
        <p>No orders yet</p>
        <span>Orders placed by customers will appear here</span>
      </div>
    <?php elseif (empty($orders)): ?>
      <!-- Empty state: no match -->
      <div class="empty-state">
        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="8" y1="11" x2="14" y2="11"/>
        </svg>
        <p>No orders match your search</p>
        <span>Try adjusting your search or filter</span>
        <a href="orders.php" class="btn-outline" style="margin-top:14px;display:inline-flex;text-decoration:none;height:40px;">Clear Filters</a>
      </div>
    <?php else: ?>

    <!-- Order Cards -->
    <div id="ordersContainer" data-total-orders="<?= $totalOrders ?>" data-unfiltered-total="<?= $unfilteredTotal ?>">
      <?php foreach ($orders as $o):
        $customerName = $o['hotel_name'] ?: ($o['hotel_id'] ?? '—');
        $phone = $o['contact'] ?: '—';
        [$bg, $col] = $statusColors[$o['status']] ?? ['#F3F4F6','#6B7280'];
        $placedIST = (new DateTime($o['created_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('d M Y, h:i A');
        $items = json_decode($o['items'], true) ?: [];
        $itemCount = count($items);
        $paymentMethod = preg_match('/\[Payment:\s*(Razorpay|COD)/i', $o['instructions'] ?? '', $m) ? $m[1] : 'COD';
        $isEdited = !empty($o['edited']);
      ?>
      <div class="order-card" data-order-id="<?= htmlspecialchars($o['order_id']) ?>">
        <div class="order-card-header" onclick="toggleOrderDetail(this, '<?= htmlspecialchars($o['order_id']) ?>')">
          <div class="order-card-left">
            <button class="order-card-toggle" onclick="event.stopPropagation(); toggleOrderDetail(this.closest('.order-card-header'), '<?= htmlspecialchars($o['order_id']) ?>')">▶</button>
            <div>
              <div class="order-card-id">
                <?= htmlspecialchars($o['order_id']) ?>
                <?php if ($isEdited): ?><span class="edited-badge"> ✎ Edited</span><?php endif; ?>
              </div>
              <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:2px;">
                <span style="font-size:12px;color:var(--md-on-surface-variant);"><?= htmlspecialchars($customerName) ?></span>
                <span class="badge order-card-badge" style="background:<?= $bg ?>;color:<?= $col ?>;"><?= ucfirst(str_replace('_',' ', $o['status'])) ?></span>
              </div>
            </div>
          </div>
          <div class="order-card-right">
            <span class="order-card-total">₹<?= number_format($o['total'], 0) ?></span>
            <span style="font-size:11px;color:var(--md-outline);"><?= $itemCount ?> items</span>
          </div>
        </div>

        <div class="order-detail-body" id="detail-<?= htmlspecialchars($o['order_id']) ?>">
          <div class="order-detail-inner">
            <div class="order-detail-grid">
              <!-- LEFT: Items -->
              <div class="detail-section">
                <div class="detail-section-title">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                  Ordered Vegetables (<?= $itemCount ?>)
                </div>
                <?php if (!empty($items)): ?>
                <table class="items-mini-table">
                  <thead><tr><th style="width:40%;">Item</th><th style="width:20%;">Qty</th><th style="width:20%;">Price</th><th style="width:20%;">Total</th></tr></thead>
                  <tbody>
                    <?php $itemsSubtotal = 0; foreach ($items as $item):
                      $name = $item['name'] ?? 'Unknown'; $qty = (float)($item['qty'] ?? 0); $unit = $item['unit'] ?? 'Kg';
                      $price = (float)($item['price'] ?? 0); $lineTotal = $qty * $price; $itemsSubtotal += $lineTotal;
                    ?>
                    <tr><td style="font-weight:600;"><?= htmlspecialchars($name) ?></td><td><?= $qty ?> <?= htmlspecialchars($unit) ?></td><td>₹<?= number_format($price, $price == intval($price) ? 0 : 2) ?></td><td class="item-line-total">₹<?= number_format($lineTotal, $lineTotal == intval($lineTotal) ? 0 : 2) ?></td></tr>
                    <?php endforeach; ?>
                    <tr style="border-top:2px solid var(--md-outline-variant);"><td colspan="3" style="font-weight:700;color:var(--md-on-surface-variant);">Subtotal</td><td style="font-weight:700;">₹<?= number_format($o['subtotal'], 0) ?></td></tr>
                    <?php if ((float)$o['transport'] > 0): ?><tr><td colspan="3" style="color:var(--md-on-surface-variant);">Delivery Fee</td><td style="font-weight:600;">₹<?= number_format($o['transport'], 0) ?></td></tr><?php endif; ?>
                    <tr><td colspan="3" style="font-weight:700;border-top:1px solid var(--md-outline-variant);">Total</td><td style="font-weight:700;color:var(--md-primary);">₹<?= number_format($o['total'], 0) ?></td></tr>
                  </tbody>
                </table>
                <?php else: ?><p style="color:var(--md-outline);font-size:13px;padding:10px 0;">Item details not available</p><?php endif; ?>
              </div>

              <!-- RIGHT: Customer & Order Info -->
              <div class="detail-section">
                <div class="detail-section-title">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                  Customer & Order Info
                </div>
                <div class="detail-info-grid">
                  <div class="detail-info-item"><div class="detail-info-label">👤 Customer</div><div class="detail-info-value"><?= htmlspecialchars($customerName) ?></div></div>
                  <div class="detail-info-item"><div class="detail-info-label">📞 Phone</div><div class="detail-info-value"><?php if ($phone && $phone !== '—'): ?><a href="tel:<?= htmlspecialchars($phone) ?>" style="color:var(--md-primary);text-decoration:none;"><?= htmlspecialchars($phone) ?></a><?php else: ?>—<?php endif; ?></div></div>
                  <div class="detail-info-item" style="grid-column:1/-1;"><div class="detail-info-label">📍 Delivery Address</div><div class="detail-info-value"><?= htmlspecialchars($o['delivery_address'] ?? 'Not provided') ?></div></div>
                  <div class="detail-info-item"><div class="detail-info-label">📅 Delivery Date</div><div class="detail-info-value"><?= date('l, d M Y', strtotime($o['delivery_date'])) ?></div></div>
                  <div class="detail-info-item"><div class="detail-info-label">💳 Payment</div><div class="detail-info-value"><span class="payment-badge payment-<?= strtolower($paymentMethod) ?>"><?= htmlspecialchars($paymentMethod) ?></span></div></div>
                  <?php if ($o['failure_reason']): ?>
                  <div class="detail-info-item" style="grid-column:1/-1;"><div class="detail-info-label">⚠️ Failure Reason</div><div class="detail-info-value failure-reason"><?= htmlspecialchars($o['failure_reason']) ?></div></div>
                  <?php endif; ?>
                  <?php if (!empty($o['instructions'])):
                    $displayInstructions = trim(preg_replace('/\[Payment:.*?\]\n*/', '', $o['instructions']));
                    $displayInstructions = trim(preg_replace('/\n*\[Payment:.*?\]/', '', $displayInstructions));
                  ?>
                  <?php if ($displayInstructions): ?>
                  <div class="detail-info-item" style="grid-column:1/-1;"><div class="detail-info-label">📝 Instructions</div><div class="detail-info-value" style="font-weight:400;font-style:italic;color:var(--md-on-surface-variant);"><?= nl2br(htmlspecialchars($displayInstructions)) ?></div></div>
                  <?php endif; endif; ?>
                </div>

                <!-- Status Update -->
                <div class="status-update-row">
                  <select class="status-select" data-order-id="<?= htmlspecialchars($o['order_id']) ?>">
                    <?php foreach ($statusOptions as $st): $selected = $st === $o['status'] ? 'selected' : ''; ?>
                      <option value="<?= $st ?>" <?= $selected ?>><?= ucfirst(str_replace('_',' ',$st)) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <input type="text" class="failure-input" data-order-id="<?= htmlspecialchars($o['order_id']) ?>" placeholder="Reason for failure*" style="display:none;">
                  <button class="btn-status-update" onclick="updateOrderStatus(this, '<?= htmlspecialchars($o['order_id']) ?>')">
                    <span class="spinner"></span><span class="btn-text">Update Status</span>
                  </button>
                  <?php if ($o['status'] === 'pending'): ?>
                  <button class="btn-cancel-order" onclick="confirmAdminCancel('<?= htmlspecialchars($o['order_id']) ?>', this)">Cancel</button>
                  <?php endif; ?>
                  <span class="status-msg" data-order-id="<?= htmlspecialchars($o['order_id']) ?>"></span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="pagination-wrap">
      <div class="pagination-info">Showing <strong><?= $offset + 1 ?></strong>–<strong><?= min($offset + $perPage, $totalOrders) ?></strong> of <strong><?= number_format($totalOrders) ?></strong></div>
      <div class="pagination-controls">
        <?php if ($page > 1): ?><a href="<?= pageQuery(['page' => $page - 1]) ?>" class="page-btn">‹ Prev</a><?php endif; ?>
        <?php
        $startP = max(1, $page - 2);
        $endP = min($totalPages, $page + 2);
        if ($startP > 1): ?><a href="<?= pageQuery(['page' => 1]) ?>" class="page-btn">1</a><?php if ($startP > 2): ?><span class="page-ellipsis">…</span><?php endif; endif;
        for ($i = $startP; $i <= $endP; $i++): ?><a href="<?= pageQuery(['page' => $i]) ?>" class="page-btn <?= $i === $page ? 'page-active' : '' ?>"><?= $i ?></a><?php endfor;
        if ($endP < $totalPages): if ($endP < $totalPages - 1): ?><span class="page-ellipsis">…</span><?php endif; ?><a href="<?= pageQuery(['page' => $totalPages]) ?>" class="page-btn"><?= $totalPages ?></a><?php endif; ?>
        <?php if ($page < $totalPages): ?><a href="<?= pageQuery(['page' => $page + 1]) ?>" class="page-btn">Next ›</a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<!-- Toast -->
<div class="app-toast" id="adminToast"></div>

<!-- Refresh Banner -->
<div id="refreshBanner" onclick="location.reload()">🔄 New orders detected — Click to refresh</div>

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

// ── Toggle Order Detail ──
function toggleOrderDetail(headerEl, orderId) {
  const card = headerEl.closest('.order-card');
  const toggle = card.querySelector('.order-card-toggle');
  const detail = document.getElementById('detail-' + orderId);
  const isOpen = detail.classList.contains('open');
  detail.classList.toggle('open');
  toggle.classList.toggle('open');
}

// ── Update Order Status (AJAX) ──
async function updateOrderStatus(btn, orderId) {
  const detailRow = btn.closest('.status-update-row');
  const select = detailRow.querySelector('.status-select');
  const failInput = detailRow.querySelector('.failure-input');
  const msgEl = detailRow.querySelector('.status-msg');
  const newStatus = select.value;

  if (newStatus === 'failed' && !failInput.value.trim()) {
    msgEl.textContent = '⚠️ Please provide a failure reason';
    msgEl.className = 'status-msg error';
    failInput.style.display = 'block';
    failInput.focus();
    return;
  }

  btn.classList.add('loading');
  btn.disabled = true;
  msgEl.className = 'status-msg';

  try {
    const res = await fetch('../api/admin-orders.php?action=status', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ order_id: orderId, status: newStatus, failure_reason: failInput.value.trim() || null })
    });
    const data = await res.json();
    if (data.success) {
      msgEl.textContent = '✓ Status updated!';
      msgEl.className = 'status-msg success';
      // Update the status badge in the card header
      const card = btn.closest('.order-card');
      const badge = card.querySelector('.order-card-badge');
      const labels = { pending:'Pending', confirmed:'Confirmed', processing:'Processing', out_for_delivery:'Out for Delivery', delivered:'Delivered', cancelled:'Cancelled', failed:'Failed' };
      if (badge) {
        const colors = { pending:['#FFFBEB','#F59E0B'], confirmed:['#E8F5E9','#2E7D32'], processing:['#E3F2FD','#1565C0'], out_for_delivery:['#F3E5F5','#7B1FA2'], delivered:['#F3F4F6','#6B7280'], failed:['#FEF2F2','#E53935'], cancelled:['#FEF2F2','#E53935'] };
        const c = colors[newStatus] || ['#F3F4F6','#6B7280'];
        badge.textContent = labels[newStatus] || newStatus;
        badge.style.background = c[0];
        badge.style.color = c[1];
      }
      // If no longer pending, hide cancel button
      if (newStatus !== 'pending') {
        const cancelBtn = card.querySelector('.btn-cancel-order');
        if (cancelBtn) cancelBtn.style.display = 'none';
      }
      showToast('✓ Status updated to ' + (labels[newStatus] || newStatus));
    } else {
      msgEl.textContent = '❌ ' + (data.message || 'Update failed');
      msgEl.className = 'status-msg error';
    }
  } catch(e) {
    msgEl.textContent = '❌ Request failed: ' + (e.message || 'unknown error');
    msgEl.className = 'status-msg error';
    console.error('Status update error:', e);
  }
  btn.classList.remove('loading');
  btn.disabled = false;
}

// Show failure reason input when "failed" is selected
document.addEventListener('change', function(e) {
  if (e.target.classList.contains('status-select')) {
    const row = e.target.closest('.status-update-row');
    const failInput = row.querySelector('.failure-input');
    if (failInput) {
      failInput.style.display = e.target.value === 'failed' ? 'block' : 'none';
      if (e.target.value === 'failed') failInput.focus();
    }
  }
});

// ── Confirm Admin Cancel ──
function confirmAdminCancel(orderId, btn) {
  // Create MD3 dialog
  const backdrop = document.createElement('div');
  backdrop.className = 'fs-dialog-backdrop';
  const dialog = document.createElement('div');
  dialog.className = 'fs-dialog';
  dialog.innerHTML = `
    <div class="fs-dialog-icon">⚠️</div>
    <div class="fs-dialog-title">Cancel Order</div>
    <div class="fs-dialog-msg">Are you sure you want to cancel <strong>${orderId}</strong>? This action cannot be undone.</div>
    <div class="fs-dialog-actions">
      <button class="fs-dialog-btn fs-dialog-cancel" id="dlgCancel">No, Keep</button>
      <button class="fs-dialog-btn fs-dialog-confirm" id="dlgConfirm">Yes, Cancel</button>
    </div>
  `;
  document.body.appendChild(backdrop);
  document.body.appendChild(dialog);

  requestAnimationFrame(() => {
    backdrop.classList.add('visible');
    dialog.classList.add('visible');
  });

  const close = () => { backdrop.classList.remove('visible'); dialog.classList.remove('visible'); setTimeout(() => { backdrop.remove(); dialog.remove(); }, 250); };

  document.getElementById('dlgCancel').onclick = close;
  document.getElementById('dlgConfirm').onclick = async () => {
    close();
    try {
      const res = await fetch('../api/admin-orders.php?action=status', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ order_id: orderId, status: 'cancelled' })
      });
      const data = await res.json();
      if (data.success) {
        const card = btn.closest('.order-card');
        const badge = card.querySelector('.order-card-badge');
        if (badge) { badge.textContent = 'Cancelled'; badge.style.background = '#FEF2F2'; badge.style.color = '#E53935'; }
        btn.style.display = 'none';
        showToast('✓ Order cancelled');
      } else {
        showToast('❌ ' + (data.message || 'Cancel failed'));
      }
    } catch(e) { showToast('❌ Cancel failed: ' + (e.message || 'unknown error')); console.error('Cancel error:', e); }
  };
}

// ── CSV Export ──
async function exportCSV() {
  showToast('📥 Preparing CSV…');
  try {
    const res = await fetch('../api/admin-orders.php?action=export_csv');
    const data = await res.json();
    if (!data.success || !data.orders || !data.orders.length) {
      showToast('⚠️ No orders to export');
      return;
    }
    let csv = 'Order ID,Customer,Phone,Delivery Date,Total,Status,Placed\n';
    data.orders.forEach(o => {
      const customer = (o.hotel_name || '').replace(/"/g, '""');
      const phone = (o.contact || '').replace(/"/g, '""');
      csv += `"${o.order_id}","${customer}","${phone}","${o.delivery_date}","${o.total}","${o.status}","${o.created_at}"\n`;
    });
    const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = 'orders-export-' + new Date().toISOString().slice(0,10) + '.csv';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(link.href);
    showToast('📥 Orders exported as CSV');
  } catch(e) { showToast('❌ Export failed'); }
}

// ── Toast ──
function showToast(msg) {
  const t = document.getElementById('adminToast');
  if (!t) return;
  t.textContent = msg;
  t.classList.add('show');
  clearTimeout(t._hide);
  t._hide = setTimeout(() => t.classList.remove('show'), 2500);
}

// ── Auto-refresh: detect new orders ──
(function() {
  let lastCount = <?= $unfilteredTotal ?>;
  setInterval(async () => {
    try {
      const res = await fetch('../api/admin-orders.php?action=dashboard_stats');
      const data = await res.json();
      if (!data.success) return;
      if (data.total_orders > lastCount) {
        document.getElementById('refreshBanner').style.display = 'block';
        showToast('🔄 New orders detected (' + (data.total_orders - lastCount) + ' new)');
      }
      lastCount = data.total_orders;

      // Update sidebar badge
      const sidebarBadge = document.getElementById('sidebarPendingBadge');
      if (sidebarBadge) {
        const pending = data.pending || 0;
        if (pending > 0) { sidebarBadge.textContent = pending; sidebarBadge.classList.add('show'); }
        else { sidebarBadge.classList.remove('show'); }
      }
    } catch(e) {}
  }, 5000);
})();

// ── Auto-submit filter on search/status change ──
document.addEventListener('DOMContentLoaded', function() {
  const search = document.getElementById('orderSearch');
  const status = document.getElementById('statusFilter');
  if (search) {
    let timer;
    search.addEventListener('input', function() {
      clearTimeout(timer);
      timer = setTimeout(() => document.getElementById('filterForm').submit(), 400);
    });
  }
  if (status) {
    status.addEventListener('change', function() { document.getElementById('filterForm').submit(); });
  }
});
</script>

</body>
</html>
