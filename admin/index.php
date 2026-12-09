<?php
/**
 * FreshSupply — Admin Dashboard (MD3 Redesign)
 * Role-based access: order_manager (orders only) vs full_admin (everything)
 * Features: stat cards, charts, quick actions, recent orders, auto-refresh
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdminLogin();

// ── Handle logout at the top BEFORE any output ─────────────────
if (isset($_GET['logout'])) {
    logoutAdmin();
    header('Location: login.php');
    exit;
}

$admin  = currentAdmin();
$isFull = isFullAdmin();

// ── Dashboard Stats ────────────────────────────────────────────
$stats = [];
try {
    $stats['total_orders']   = db()->query("SELECT COUNT(*) FROM orders")->fetchColumn();
    $stats['delivered']      = db()->query("SELECT COUNT(*) FROM orders WHERE status='delivered'")->fetchColumn();
    $stats['pending']        = db()->query("SELECT COUNT(*) FROM orders WHERE status='pending'")->fetchColumn();
    $stats['total_revenue']  = db()->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE status='delivered'")->fetchColumn();
} catch (Exception $e) { $stats = ['total_orders'=>0,'delivered'=>0,'pending'=>0,'total_revenue'=>0]; }

$vegCount = 0;
try { $vegCount = db()->query("SELECT COUNT(*) FROM vegetables WHERE is_available=1")->fetchColumn(); }
catch (Exception $e) {}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>FreshSupply — Dashboard</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-app.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" integrity="sha384-9nhczxUqK87bcKHh20fSQcTGD4qq5GhayNYSYWqwBkINBhOfQLg/P5HG5lF1urn4" crossorigin="anonymous"></script>
  <style>
    .app-content { max-width: 1280px; margin: 0 auto; padding: 24px; }
    .card { background: #fff; border-radius: 14px; padding: 24px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 24px; }
    .card h2 { font-size: 16px; font-weight: 700; margin-bottom: 18px; color: #1F2937; }
    .stat-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 24px; }
    .stat-card { background: #fff; border-radius: 14px; padding: 20px 14px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); text-align: center; transition: transform 0.15s, box-shadow 0.15s; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 100px; }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
    .stat-card .stat-icon { font-size: 24px; margin-bottom: 6px; }
    .stat-card .stat-value { font-size: 26px; font-weight: 700; color: #2E7D32; margin-bottom: 4px; }
    .stat-card .stat-label { font-size: 12px; color: #6B7280; font-weight: 500; }
    .chart-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
    @media (max-width: 768px) { .chart-grid { grid-template-columns: 1fr; } .stat-grid { gap: 10px; } }
    @media (max-width: 480px) { .stat-card .stat-value { font-size: 22px; } }
    .chart-box { background: #fff; border-radius: 14px; padding: 16px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
    .chart-box h3 { font-size: 14px; font-weight: 700; color: #1F2937; margin: 0 0 12px; }
    .chart-box canvas { width: 100% !important; max-height: 250px; }
    .alert-success { background: #E8F5E9; color: #2E7D32; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 13.5px; font-weight: 500; animation: fadeIn 0.3s ease; }
    .alert-error { background: #FEF2F2; color: #E53935; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 13.5px; font-weight: 500; animation: fadeIn 0.3s ease; }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: translateY(0); } }
    .btn-green { background: #2E7D32; color: #fff; border: none; padding: 10px 20px; border-radius: 9px; font-family: 'Poppins', sans-serif; font-size: 14px; font-weight: 600; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 7px; }
    .btn-green:hover { background: #43A047; }
    .btn-outline { background: transparent; color: #6B7280; border: 1.5px solid #D1D5DB; padding: 10px 20px; border-radius: 9px; font-family: 'Poppins', sans-serif; font-size: 14px; font-weight: 600; cursor: pointer; transition: 0.2s; }
    .btn-outline:hover { border-color: #4CAF50; color: #2E7D32; }
    .stat-updated { animation: statPulse 0.6s ease; }
    @keyframes statPulse { 0% { transform: scale(1); } 50% { transform: scale(1.12); color: #43A047; } 100% { transform: scale(1); } }
    .badge { padding: 3px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; display: inline-block; }
    .scroll-x { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .quick-actions { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; }
    .quick-action-btn { display: inline-flex; align-items: center; gap: 8px; background: #fff; border: 1.5px solid #E5E7EB; padding: 12px 20px; border-radius: 12px; font-family: 'Poppins', sans-serif; font-size: 13px; font-weight: 600; color: #374151; text-decoration: none; transition: 0.2s; flex: 1; min-width: 140px; justify-content: center; }
    .quick-action-btn:hover { border-color: #4CAF50; color: #2E7D32; background: #F0FDF4; transform: translateY(-1px); box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
    .quick-action-btn .qa-icon { font-size: 20px; }
    .recent-order-item { display: flex; align-items: center; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #F3F4F6; gap: 10px; flex-wrap: wrap; }
    .recent-order-item:last-child { border-bottom: none; }
    .recent-order-id { font-weight: 700; font-size: 13px; color: #1F2937; }
    .recent-order-customer { font-size: 13px; color: #6B7280; }
    .recent-order-total { font-weight: 700; font-size: 14px; color: #2E7D32; white-space: nowrap; }
    .recent-order-more { text-align: center; padding-top: 12px; }
    .recent-order-more a { color: #2E7D32; font-size: 13px; font-weight: 600; text-decoration: none; }
    .recent-order-more a:hover { text-decoration: underline; }
    .app-toast, .admin-toast { position: fixed; bottom: calc(64px + env(safe-area-inset-bottom, 0px) + 16px); left: 50%; transform: translateX(-50%) translateY(20px); background: #1F2937; color: #fff; padding: 12px 24px; border-radius: 50px; font-size: 13px; font-weight: 500; z-index: 99999; opacity: 0; transition: opacity 0.3s, transform 0.3s; pointer-events: none; font-family: 'Poppins', sans-serif; box-shadow: 0 4px 16px rgba(0,0,0,0.2); white-space: nowrap; }
    .app-toast.show, .admin-toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }
    @media (max-width: 768px) { .card { padding: 16px; } .card h2 { font-size: 14px; } .chart-box { padding: 12px; } .stat-card { padding: 14px 10px; } .quick-action-btn { min-width: 100%; } }
    @media (max-width: 480px) { .card { padding: 12px; } .stat-card { padding: 12px 8px; } }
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
      <div class="app-bar-title">FreshSupply <span class="app-bar-role"><?= htmlspecialchars($admin['role'] === 'full_admin' ? 'Full Admin' : 'Manager') ?></span></div>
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
    <a href="index.php" class="sidebar-nav-item active">
      <span class="sidebar-nav-icon">📊</span>
      <span class="sidebar-nav-label">Dashboard</span>
    </a>
    <a href="orders.php" class="sidebar-nav-item">
      <span class="sidebar-nav-icon">📋</span>
      <span class="sidebar-nav-label">Orders</span>
      <span class="sidebar-nav-badge" id="sidebarPendingBadge"></span>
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
  <a href="index.php" class="tab-item active">
    <span class="tab-icon">📊</span>
    <span class="tab-label">Dashboard</span>
  </a>
  <a href="orders.php" class="tab-item">
    <span class="tab-icon">📋</span>
    <span class="tab-label">Orders</span>
    <span class="tab-badge" id="navPendingBadge"></span>
  </a>
  <?php if ($isFull): ?>
  <a href="vegetables.php" class="tab-item">
    <span class="tab-icon">🥦</span>
    <span class="tab-label">Vegetables</span>
  </a>
  <a href="settings.php" class="tab-item">
    <span class="tab-icon">⚙️</span>
    <span class="tab-label">Settings</span>
  </a>
  <?php endif; ?>
</div>

<div class="app-content">

  <?php if (isset($_GET['msg'])): ?>
    <div class="app-alert app-alert-success">✓ <?= htmlspecialchars($_GET['msg']) ?></div>
  <?php endif; ?>

  <!-- Quick Actions -->
  <div class="quick-actions">
    <a href="orders.php" class="quick-action-btn">
      <span class="qa-icon">📋</span> View All Orders
    </a>
    <?php if ($isFull): ?>
    <a href="vegetables.php" class="quick-action-btn">
      <span class="qa-icon">🥦</span> Manage Vegetables
    </a>
    <a href="settings.php" class="quick-action-btn">
      <span class="qa-icon">⚙️</span> Store Settings
    </a>
    <?php endif; ?>
    <a href="security.php" class="quick-action-btn">
      <span class="qa-icon">🔐</span> Two-factor sign-in
    </a>
  </div>

  <!-- Stat Cards -->
  <div class="stat-grid" id="statGrid">
    <div class="stat-card">
      <div class="stat-icon">📦</div>
      <div class="stat-value" id="statTotalOrders"><?= (int)$stats['total_orders'] ?></div>
      <div class="stat-label">Total Orders</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon">✅</div>
      <div class="stat-value" id="statDelivered"><?= (int)$stats['delivered'] ?></div>
      <div class="stat-label">Delivered</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon">⏳</div>
      <div class="stat-value" id="statPending"><?= (int)$stats['pending'] ?></div>
      <div class="stat-label">Pending</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon">💰</div>
      <div class="stat-value" id="statRevenue">₹<?= number_format((float)$stats['total_revenue'], 0) ?></div>
      <div class="stat-label">Total Revenue</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon">🥬</div>
      <div class="stat-value" id="statVegCount"><?= (int)$vegCount ?></div>
      <div class="stat-label">Active Vegetables</div>
    </div>
  </div>

  <!-- Recent Orders -->
  <?php
  $recentOrders = [];
  try { $recentOrders = db()->query('SELECT order_id, hotel_name, contact, total, status, delivery_date FROM orders ORDER BY created_at DESC LIMIT 5')->fetchAll(); }
  catch (Exception $e) {}
  ?>
  <?php if (!empty($recentOrders)): ?>
  <div class="card">
    <h2>🕐 Recent Orders</h2>
    <?php foreach ($recentOrders as $ro):
      $roName = $ro['hotel_name'] ?: ($ro['contact'] ?: '—');
      $statusStyles = ['pending'=>['#FFFBEB','#F59E0B'],'confirmed'=>['#E8F5E9','#2E7D32'],'delivered'=>['#F3F4F6','#6B7280'],'cancelled'=>['#FEF2F2','#E53935']];
      [$bg, $col] = $statusStyles[$ro['status']] ?? ['#F3F4F6','#6B7280'];
    ?>
    <div class="recent-order-item">
      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
        <span class="recent-order-id"><?= htmlspecialchars($ro['order_id']) ?></span>
        <span class="recent-order-customer"><?= htmlspecialchars($roName) ?></span>
        <span class="badge" style="background:<?= $bg ?>;color:<?= $col ?>;font-size:11px;"><?= ucfirst($ro['status']) ?></span>
      </div>
      <div style="display:flex;align-items:center;gap:12px;">
        <span class="recent-order-total">₹<?= number_format($ro['total'], 0) ?></span>
        <span style="font-size:12px;color:#9CA3AF;"><?= date('d M', strtotime($ro['delivery_date'])) ?></span>
      </div>
    </div>
    <?php endforeach; ?>
    <div class="recent-order-more"><a href="orders.php">View all orders →</a></div>
  </div>
  <?php endif; ?>

  <!-- Charts -->
  <div class="chart-grid">
    <div class="chart-box">
      <h3>📊 Order Status</h3>
      <canvas id="statusChart"></canvas>
    </div>
    <div class="chart-box">
      <h3>📈 This Week</h3>
      <canvas id="weeklyChart"></canvas>
    </div>
  </div>

</div>

<!-- Toast -->
<div class="admin-toast" id="adminToast">🔄 Dashboard updated</div>

<script>
let chartInstances = {};

async function loadCharts(isRefresh) {
  try {
    const res = await fetch('../api/admin-orders.php?action=dashboard_stats');
    const data = await res.json();
    if (!data.success) return;

    if (isRefresh) {
      updateStat('statTotalOrders', data.total_orders);
      updateStat('statDelivered', data.delivered);
      updateStat('statPending', data.pending || 0);
      updateStat('statRevenue', '₹' + Number(data.total_revenue || 0).toLocaleString('en-IN'));
      fetchVegCount();
    }

    // Status doughnut chart
    if (!chartInstances.statusChart) {
      chartInstances.statusChart = new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: {
          labels: ['Delivered', 'Pending', 'Confirmed', 'Cancelled'],
          datasets: [{
            data: [data.delivered||0, data.pending||0, data.confirmed||0, data.cancelled||0],
            backgroundColor: ['#4CAF50', '#FF9800', '#2196F3', '#E53935'],
            borderColor: '#fff', borderWidth: 2
          }]
        },
        options: { responsive: true, plugins: { legend: { position: 'bottom', labels: { font: { family: 'Poppins', size: 11 }, padding: 12 } } } }
      });
    } else {
      chartInstances.statusChart.data.datasets[0].data = [data.delivered||0, data.pending||0, data.confirmed||0, data.cancelled||0];
      chartInstances.statusChart.update();
    }

    // Weekly bar chart
    if (data.weekly && data.weekly.length) {
      if (!chartInstances.weeklyChart) {
        chartInstances.weeklyChart = new Chart(document.getElementById('weeklyChart'), {
          type: 'bar',
          data: { labels: data.weekly.map(w => w.day || ''), datasets: [{ label: 'Orders', data: data.weekly.map(w => w.count || 0), backgroundColor: '#4CAF50', borderRadius: 4 }] },
          options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1, font: { size: 11 } } }, x: { ticks: { font: { size: 10 } } } } }
        });
      } else {
        chartInstances.weeklyChart.data.labels = data.weekly.map(w => w.day || '');
        chartInstances.weeklyChart.data.datasets[0].data = data.weekly.map(w => w.count || 0);
        chartInstances.weeklyChart.update();
      }
    }
  } catch(e) {}
}

function updateStat(id, value) {
  const el = document.getElementById(id);
  if (!el) return;
  const oldVal = el.textContent;
  const newVal = typeof value === 'number' ? value.toLocaleString('en-IN') : value;
  if (oldVal !== newVal) {
    el.textContent = newVal;
    el.classList.remove('stat-updated');
    void el.offsetWidth;
    el.classList.add('stat-updated');
  }
}

async function fetchVegCount() {
  try {
    const res = await fetch('../api/vegetables.php?action=list');
    const data = await res.json();
    if (data.success && Array.isArray(data.vegetables)) {
      const activeCount = data.vegetables.filter(v => v.is_available == 1).length;
      updateStat('statVegCount', activeCount);
    }
  } catch(e) {}
}

function showDashboardToast(msg) {
  const t = document.getElementById('adminToast');
  if (!t) return;
  t.textContent = msg;
  t.classList.add('show');
  clearTimeout(t._hide);
  t._hide = setTimeout(() => t.classList.remove('show'), 2500);
}

// ── Initial load ──
loadCharts(false);

// ── Update pending count badge ──
(function() {
  async function updateBadge() {
    try {
      const res = await fetch('../api/admin-orders.php?action=dashboard_stats');
      const data = await res.json();
      if (!data.success) return;
      const badge = document.getElementById('navPendingBadge');
      if (badge) {
        const pending = data.pending || 0;
        if (pending > 0) { badge.textContent = pending; badge.classList.add('show'); }
        else { badge.classList.remove('show'); }
      }
      const sidebarBadge = document.getElementById('sidebarPendingBadge');
      if (sidebarBadge) {
        const pending = data.pending || 0;
        if (pending > 0) { sidebarBadge.textContent = pending; sidebarBadge.classList.add('show'); }
        else { sidebarBadge.classList.remove('show'); }
      }
    } catch(e) {}
    setTimeout(updateBadge, 15000);
  }
  updateBadge();
})();

// ── Sidebar Toggle ──
function toggleSidebar() {
  document.getElementById('sidebarDrawer').classList.toggle('open');
  document.getElementById('sidebarOverlay').classList.toggle('show');
}
// Close sidebar on Escape key
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    document.getElementById('sidebarDrawer').classList.remove('open');
    document.getElementById('sidebarOverlay').classList.remove('show');
  }
});

// ── Auto-refresh every 15 seconds ──
(function() {
  let _anythingChanged = false;
  window.updateStat = function(id, value) {
    const el = document.getElementById(id);
    if (!el) return;
    const oldVal = el.textContent;
    const newVal = typeof value === 'number' ? value.toLocaleString('en-IN') : value;
    if (oldVal !== newVal) {
      el.textContent = newVal;
      el.classList.remove('stat-updated');
      void el.offsetWidth;
      el.classList.add('stat-updated');
      _anythingChanged = true;
    }
  };
  setInterval(async () => {
    _anythingChanged = false;
    try {
      const res = await fetch('../api/admin-orders.php?action=dashboard_stats');
      const data = await res.json();
      if (!data.success) return;
      updateStat('statTotalOrders', data.total_orders);
      updateStat('statDelivered', data.delivered);
      updateStat('statPending', data.pending || 0);
      updateStat('statRevenue', '₹' + Number(data.total_revenue || 0).toLocaleString('en-IN'));
      fetchVegCount();
      if (chartInstances.statusChart) {
        chartInstances.statusChart.data.datasets[0].data = [data.delivered||0, data.pending||0, data.confirmed||0, data.cancelled||0];
        chartInstances.statusChart.update();
      }
      if (chartInstances.weeklyChart && data.weekly) {
        chartInstances.weeklyChart.data.labels = data.weekly.map(w => w.day || '');
        chartInstances.weeklyChart.data.datasets[0].data = data.weekly.map(w => w.count || 0);
        chartInstances.weeklyChart.update();
      }
      if (_anythingChanged) showDashboardToast('🔄 Dashboard updated');
    } catch(e) {}
  }, 15000);
})();
</script>

</body>
</html>
