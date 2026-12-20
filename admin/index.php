<?php
/**
 * FreshSupply Admin Dashboard
 * Role-based access: order_manager (orders only) vs full_admin (everything)
 * Features: stat cards, charts, quick actions, recent orders, auto-refresh
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/chrome.php';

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
  <title>FreshSupply Admin: Dashboard</title>
  <?= fs_brand_icons() ?>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-app.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" integrity="sha384-9nhczxUqK87bcKHh20fSQcTGD4qq5GhayNYSYWqwBkINBhOfQLg/P5HG5lF1urn4" crossorigin="anonymous"></script>
  <style>
    .app-content { max-width: 1280px; margin: 0 auto; padding: 24px; }
    .card { background: var(--fs-surface); border-radius: 14px; padding: 24px; margin-bottom: 24px; }
    .card h2 { font-size: 16px; font-weight: 700; margin-bottom: 18px; color: var(--fs-ink); }
    .stat-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 24px; }
    .stat-card { background: var(--fs-surface); border-radius: 14px; padding: 20px 14px; text-align: center; transition: transform 0.15s, box-shadow 0.15s; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 100px; }
    .stat-card:hover { transform: translateY(-2px); }
    .stat-card .stat-icon { font-size: 24px; margin-bottom: 6px; }
    .stat-card .stat-value { font-size: 26px; font-weight: 700; color: var(--fs-leaf); margin-bottom: 4px; }
    .stat-card .stat-label { font-size: 12px; color: var(--fs-ink-2); font-weight: 500; }
    .chart-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
    @media (max-width: 768px) { .chart-grid { grid-template-columns: 1fr; } .stat-grid { gap: 10px; } }
    @media (max-width: 480px) { .stat-card .stat-value { font-size: 22px; } }
    .chart-box { background: var(--fs-surface); border-radius: 14px; padding: 16px; }
    .chart-box h3 { font-size: 14px; font-weight: 700; color: var(--fs-ink); margin: 0 0 12px; }
    .chart-box canvas { width: 100% !important; max-height: 250px; }
    .alert-success { background: var(--fs-leaf-tint); color: var(--fs-leaf); padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 13.5px; font-weight: 500; animation: fadeIn 0.3s ease; }
    .alert-error { background: var(--fs-danger-bg); color: var(--fs-danger); padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 13.5px; font-weight: 500; animation: fadeIn 0.3s ease; }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: translateY(0); } }
    .btn-green { background: var(--fs-leaf); color: var(--fs-on-leaf); border: none; padding: 10px 20px; border-radius: 9px; font-family: inherit; font-size: 14px; font-weight: 600; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 7px; }
    .btn-green:hover { background: var(--fs-leaf-dark); }
    .btn-outline { background: transparent; color: var(--fs-ink-2); border: 1.5px solid var(--fs-line-strong); padding: 10px 20px; border-radius: 9px; font-family: inherit; font-size: 14px; font-weight: 600; cursor: pointer; transition: 0.2s; }
    .btn-outline:hover { border-color: var(--fs-leaf); color: var(--fs-leaf); }
    .stat-updated { animation: statPulse 0.6s ease; }
    @keyframes statPulse { 0% { transform: scale(1); } 50% { transform: scale(1.12); color: var(--fs-leaf-dark); } 100% { transform: scale(1); } }
    .badge { padding: 3px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; display: inline-block; }
    .scroll-x { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .quick-actions { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; }
    .quick-action-btn { display: inline-flex; align-items: center; gap: 8px; background: var(--fs-surface); border: 1.5px solid var(--fs-line); padding: 12px 20px; border-radius: 12px; font-family: inherit; font-size: 13px; font-weight: 600; color: var(--fs-ink); text-decoration: none; transition: 0.2s; flex: 1; min-width: 140px; justify-content: center; }
    .quick-action-btn:hover { border-color: var(--fs-leaf); color: var(--fs-leaf); background: var(--fs-leaf-tint); transform: translateY(-1px); }
    .quick-action-btn .qa-icon { font-size: 20px; }
    .recent-order-item { display: flex; align-items: center; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid var(--fs-surface-2); gap: 10px; flex-wrap: wrap; }
    .recent-order-item:last-child { border-bottom: none; }
    .recent-order-id { font-weight: 700; font-size: 13px; color: var(--fs-ink); }
    .recent-order-customer { font-size: 13px; color: var(--fs-ink-2); }
    .recent-order-total { font-weight: 700; font-size: 14px; color: var(--fs-leaf); white-space: nowrap; }
    .recent-order-more { text-align: center; padding-top: 12px; }
    .recent-order-more a { color: var(--fs-leaf); font-size: 13px; font-weight: 600; text-decoration: none; }
    .recent-order-more a:hover { text-decoration: underline; }
    .app-toast, .admin-toast { position: fixed; bottom: calc(64px + env(safe-area-inset-bottom, 0px) + 16px); left: 50%; transform: translateX(-50%) translateY(20px); background: var(--fs-ink); color: var(--fs-on-leaf); padding: 12px 24px; border-radius: 50px; font-size: 13px; font-weight: 500; z-index: 99999; opacity: 0; transition: opacity 0.3s, transform 0.3s; pointer-events: none; font-family: inherit; box-shadow: 0 4px 16px rgba(0,0,0,0.2); white-space: nowrap; }
    .app-toast.show, .admin-toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }
    @media (max-width: 768px) { .card { padding: 16px; } .card h2 { font-size: 14px; } .chart-box { padding: 12px; } .stat-card { padding: 14px 10px; } .quick-action-btn { min-width: 100%; } }
    @media (max-width: 480px) { .card { padding: 12px; } .stat-card { padding: 12px 8px; } }
  </style>
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
</head>
<body>
<?php adminThemeInit(); ?>
<?php adminChrome('index', 'Dashboard', $admin, $isFull, null); ?>

<div class="app-content">

  <?php
  $nowIst = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
  $hour = (int)$nowIst->format('G');
  $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
  ?>
  <section class="admin-hero">
    <div>
      <h1><?= $greeting ?>, <?= htmlspecialchars($admin['username']) ?></h1>
      <p><?= $nowIst->format('l, d F') ?></p>
    </div>
    <div class="admin-hero-actions">
      <a class="primary" href="orders.php?status=pending"><?= adminIcon('orders', 18) ?> Pending orders</a>
      <?php if ($isFull): ?><a href="vegetables.php"><?= adminIcon('vegetables', 18) ?> Update prices</a><?php endif; ?>
    </div>
  </section>

  <?php if (isset($_GET['msg'])): ?>
    <div class="app-alert app-alert-success" role="status"><?= htmlspecialchars($_GET['msg']) ?></div>
  <?php endif; ?>

  <!-- What needs doing: each tile opens the Orders page already filtered -->
  <?php
  $todayN = $tomorrowN = $cartsN = $oldPending = 0;
  try {
      $d0 = $nowIst->format('Y-m-d'); $d1 = (clone $nowIst)->modify('+1 day')->format('Y-m-d');
      $q = db()->prepare("SELECT COUNT(*) FROM orders WHERE delivery_date = ? AND status NOT IN ('cancelled','failed')");
      $q->execute([$d0]); $todayN = (int)$q->fetchColumn();
      $q->execute([$d1]); $tomorrowN = (int)$q->fetchColumn();
      $oldPending = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status='pending' AND created_at < NOW() - INTERVAL 2 HOUR")->fetchColumn();
      require_once BASEPATH . '/includes/saved_carts.php';
      fs_ensure_saved_carts_table();
      $cartsN = (int)db()->query('SELECT COUNT(*) FROM saved_carts WHERE updated_at < NOW() - INTERVAL 30 MINUTE AND updated_at > NOW() - INTERVAL 7 DAY')->fetchColumn();
  } catch (Throwable $e) {}
  ?>
  <div class="stat-grid todo-grid">
    <a class="stat-card" href="orders.php?when=today" style="text-decoration:none"><div class="stat-value"><?= $todayN ?></div><div class="stat-label">To deliver today</div></a>
    <a class="stat-card" href="orders.php?when=tomorrow" style="text-decoration:none"><div class="stat-value"><?= $tomorrowN ?></div><div class="stat-label">To deliver tomorrow (pick list)</div></a>
    <a class="stat-card" href="orders.php?status=pending&amp;sort=old" style="text-decoration:none"><div class="stat-value"><?= $oldPending ?></div><div class="stat-label">Pending over 2 hours</div></a>
    <a class="stat-card" href="carts.php" style="text-decoration:none"><div class="stat-value"><?= $cartsN ?></div><div class="stat-label">Unfinished carts</div></a>
  </div>

  <?php
  $stockRows = [];
  if ($isFull) { require_once BASEPATH . '/includes/stock.php'; try { $stockRows = fs_stock_alerts(); } catch (Throwable $e) {} }
  if ($stockRows): ?>
  <section class="stock-panel" aria-label="Stock alerts">
    <div class="stock-panel-head"><strong><span class="stock-dot" aria-hidden="true"></span><?= count($stockRows) ?> <?= count($stockRows) === 1 ? 'vegetable needs' : 'vegetables need' ?> stock</strong><a href="vegetables.php">Update stock</a></div>
    <ul>
      <?php foreach ($stockRows as $r): ?>
      <li class="<?= !empty($r['out']) ? 'out' : 'low' ?>"><span><?= htmlspecialchars($r['name']) ?></span><b><?= !empty($r['out']) ? 'Out of stock' : htmlspecialchars(fs_stock_text((float)$r['stock_qty'], (string)$r['unit'])) . ' left' ?></b></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <style>
    .stock-panel { margin: 0 0 16px; padding: 14px 16px; border-radius: 14px; background: var(--fs-surface); border: 1.5px solid #E9B7B0; }
    .stock-panel-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; font-size: 14px; color: var(--fs-danger); }
    .stock-panel-head a { min-height: 40px; display: inline-flex; align-items: center; font-weight: 800; color: var(--fs-leaf); }
    .stock-dot { display: inline-block; width: 10px; height: 10px; margin-right: 8px; border-radius: 50%; background: #D43F2F; }
    .stock-panel ul { list-style: none; margin: 8px 0 0; padding: 0; display: grid; gap: 2px; }
    .stock-panel li { display: flex; justify-content: space-between; gap: 10px; padding: 8px 0; border-top: 1px solid var(--fs-line); font-size: 14px; }
    .stock-panel li.out b { color: var(--fs-danger); } .stock-panel li.low b { color: #B4650F; }
  </style>
  <?php endif; ?>

  <!-- Stat Cards -->
  <div class="stat-grid" id="statGrid">
    <div class="stat-card">
      <span class="stat-icon" aria-hidden="true"><?= adminIcon('orders', 20) ?></span>
      <div class="stat-value" id="statTotalOrders"><?= (int)$stats['total_orders'] ?></div>
      <div class="stat-label">Total Orders</div>
    </div>
    <div class="stat-card">
      <span class="stat-icon is-info" aria-hidden="true"><?= adminIcon('store', 20) ?></span>
      <div class="stat-value" id="statDelivered"><?= (int)$stats['delivered'] ?></div>
      <div class="stat-label">Delivered</div>
    </div>
    <div class="stat-card">
      <span class="stat-icon is-warn" aria-hidden="true"><?= adminIcon('alert', 20) ?></span>
      <div class="stat-value" id="statPending"><?= (int)$stats['pending'] ?></div>
      <div class="stat-label">Pending</div>
    </div>
    <div class="stat-card">
      <span class="stat-icon" aria-hidden="true"><?= adminIcon('dashboard', 20) ?></span>
      <div class="stat-value" id="statRevenue">₹<?= number_format((float)$stats['total_revenue'], 0) ?></div>
      <div class="stat-label">Total Revenue</div>
    </div>
    <div class="stat-card">
      <span class="stat-icon is-info" aria-hidden="true"><?= adminIcon('vegetables', 20) ?></span>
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
    <h2>Recent orders</h2>
    <?php foreach ($recentOrders as $ro):
      $roName = $ro['hotel_name'] ?: ($ro['contact'] ?: '-');
      $roStatus = preg_replace('/[^a-z_]/', '', strtolower((string)$ro['status']));
    ?>
    <div class="recent-order-item">
      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
        <span class="recent-order-id"><?= htmlspecialchars($ro['order_id']) ?></span>
        <span class="recent-order-customer"><?= htmlspecialchars($roName) ?></span>
        <span class="badge status-<?= $roStatus ?>"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', (string)$ro['status']))) ?></span>
      </div>
      <div style="display:flex;align-items:center;gap:12px;">
        <span class="recent-order-total">₹<?= fs_money($ro['total']) ?></span>
        <span class="recent-order-date"><?= date('d M', strtotime($ro['delivery_date'])) ?></span>
      </div>
    </div>
    <?php endforeach; ?>
    <div class="recent-order-more"><a href="orders.php">View all orders</a></div>
  </div>
  <?php endif; ?>

  <!-- Charts -->
  <div class="chart-grid">
    <div class="chart-box">
      <h3>Order status</h3>
      <canvas id="statusChart"></canvas>
    </div>
    <div class="chart-box">
      <h3>This week</h3>
      <canvas id="weeklyChart"></canvas>
    </div>
  </div>

</div>

<!-- Toast -->
<div class="admin-toast" id="adminToast">Dashboard updated</div>

<script>
let chartInstances = {};

/** Read a theme colour so the charts follow light and dark. */
function cv(name) { return getComputedStyle(document.body).getPropertyValue(name).trim() || '#666'; }

/** Rebuild the charts when the theme is switched. */
window.onAdminThemeChange = function () {
  Object.values(chartInstances).forEach(function (c) { c.destroy(); });
  chartInstances = {};
  loadCharts(false);
};

async function loadCharts(isRefresh) {
  try {
    const res = await fetch('../api/admin-orders.php?action=dashboard_stats');
    const data = await res.json();
    if (!data.success) return;

    if (isRefresh) {
      updateStat('statTotalOrders', data.total_orders);
      updateStat('statDelivered', data.delivered);
      updateStat('statPending', data.pending || 0);
      updateStat('statRevenue', '₹' + Math.round(Number(data.total_revenue || 0)).toLocaleString('en-IN'));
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
            backgroundColor: [cv('--st-confirmed-fg'), cv('--st-pending-fg'), cv('--fs-ink-3'), cv('--fs-danger')],
            borderColor: cv('--fs-surface'), borderWidth: 2
          }]
        },
        options: { responsive: true, plugins: { legend: { position: 'bottom', labels: { color: cv('--fs-ink-2'), font: { family: 'Plus Jakarta Sans', size: 12 }, padding: 12 } } } }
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
          data: { labels: data.weekly.map(w => w.day || ''), datasets: [{ label: 'Orders', data: data.weekly.map(w => w.count || 0), backgroundColor: cv('--fs-leaf'), borderRadius: 4 }] },
          options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0, maxTicksLimit: 6, color: cv('--fs-ink-2'), font: { size: 12 } }, grid: { color: cv('--fs-line') } }, x: { ticks: { color: cv('--fs-ink-2'), font: { size: 12 } }, grid: { display: false } } } }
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
    const res = await fetch('../api/vegetables.php?action=list&raw=1');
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
      updateStat('statRevenue', '₹' + Math.round(Number(data.total_revenue || 0)).toLocaleString('en-IN'));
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
      if (_anythingChanged) showDashboardToast('Dashboard updated');
    } catch(e) {}
  }, 15000);
})();
</script>

<?php adminThemeScript(); ?>
</body>
</html>
