<?php
/**
 * FreshSupply Admin Orders (MD3 App UI)
 * Order management with status pipeline. Both order_manager and full_admin can access.
 * Features: card-based accordion rows, AJAX status updates, mobile-first, auto-refresh
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
ob_start();

try {
    require_once __DIR__ . '/../includes/bootstrap.php';
    require_once BASEPATH . '/includes/db.php';
    require_once BASEPATH . '/includes/geo.php';
    require_once BASEPATH . '/includes/format.php';
    require_once BASEPATH . '/includes/order_events.php';
    require_once BASEPATH . '/includes/delivery.php';
    require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/chrome.php';
require_once __DIR__ . '/../includes/refunds.php';
require_once __DIR__ . '/refund-box.php';
require_once __DIR__ . '/../includes/areas.php';
require_once __DIR__ . '/../includes/upi.php';
    requireAdminLogin('orders');
    if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }
} catch (Exception $e) {
    if (headers_sent()) echo '<script>window.location.href="login.php";</script>';
    else header('Location: login.php');
    exit;
}

fs_ensure_delivery_columns();   // pay_mode, pay_ref ... on first use
fs_ensure_order_upi_columns();
fs_ensure_order_area_columns();
$admin  = currentAdmin();
$isFull = adminCan('customers');   // the customer's name links to their page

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
    $validStatuses = ['confirmed','out_for_delivery','failed'];   // delivered is confirmed on the order card, with how it was paid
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
$whenF    = in_array($_GET['when'] ?? '', ['today', 'tomorrow', 'week'], true) ? $_GET['when'] : '';
$payF     = in_array($_GET['pay'] ?? '', ['cash', 'upi', 'due', 'razorpay'], true) ? $_GET['pay'] : '';
$sortF    = in_array($_GET['sort'] ?? '', ['old', 'total', 'delivery'], true) ? $_GET['sort'] : 'new';
// Confirmed and Processing are one stage ("confirmed"); orders saved as 'processing' earlier count as confirmed.
$validStatuses = ['pending','confirmed','out_for_delivery','delivered','cancelled','failed'];
if (!in_array($statusF, $validStatuses, true)) $statusF = '';

// Everything except the status goes in $baseWhere, so the status chips can show how many orders each one holds
$baseClauses = []; $baseParams = [];
if ($searchQ !== '') {
    $baseClauses[] = '(order_id LIKE ? OR hotel_name LIKE ? OR contact LIKE ?)';
    $like = '%' . $searchQ . '%'; $baseParams = array_merge($baseParams, [$like, $like, $like]);
}
$istNow = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
if ($whenF === 'today')    { $baseClauses[] = 'delivery_date = ?'; $baseParams[] = $istNow->format('Y-m-d'); }
if ($whenF === 'tomorrow') { $baseClauses[] = 'delivery_date = ?'; $baseParams[] = (clone $istNow)->modify('+1 day')->format('Y-m-d'); }
if ($whenF === 'week')     { $baseClauses[] = 'delivery_date BETWEEN ? AND ?'; $baseParams[] = $istNow->format('Y-m-d'); $baseParams[] = (clone $istNow)->modify('+6 day')->format('Y-m-d'); }
if ($payF === 'razorpay')  { $baseClauses[] = "instructions LIKE '%[Payment: Razorpay%'"; }
if ($payF === 'cash')      { $baseClauses[] = "pay_mode = 'cash'"; }
if ($payF === 'upi')       { $baseClauses[] = "pay_mode = 'upi'"; }
if ($payF === 'due')       { $baseClauses[] = "(pay_mode IS NULL AND (instructions IS NULL OR instructions NOT LIKE '%[Payment: Razorpay%') AND status NOT IN ('cancelled','failed'))"; }
$whereClauses = $baseClauses; $whereParams = $baseParams;
if ($statusF === 'confirmed') { $whereClauses[] = "status IN ('confirmed','processing')"; }
elseif ($statusF) { $whereClauses[] = 'status = ?'; $whereParams[] = $statusF; }
$baseSQL  = $baseClauses ? 'WHERE ' . implode(' AND ', $baseClauses) : '';
$whereSQL = $whereClauses ? 'WHERE ' . implode(' AND ', $whereClauses) : '';
$orderBy  = ['new' => 'created_at DESC', 'old' => 'created_at ASC', 'total' => 'total DESC, created_at DESC', 'delivery' => 'delivery_date ASC, created_at DESC'][$sortF];
$filtersOn = ($searchQ !== '' || $statusF || $whenF || $payF || $sortF !== 'new');

$totalOrders = 0; $unfilteredTotal = 0;
try {
    $countStmt = db()->prepare("SELECT COUNT(*) FROM orders $whereSQL");
    $countStmt->execute($whereParams); $totalOrders = (int)$countStmt->fetchColumn();
    $unfilteredTotal = (int)db()->query("SELECT COUNT(*) FROM orders")->fetchColumn();
} catch (Exception $e) { $msg = 'Database error: ' . $e->getMessage(); }
// Counts for the status chips, the value of what is listed, and the pick list (what to buy or pack for it)
$statusCounts = []; $listValue = 0.0; $pickList = [];
try {
    $c = db()->prepare("SELECT status, COUNT(*) n FROM orders $baseSQL GROUP BY status");
    $c->execute($baseParams);
    foreach ($c->fetchAll() as $r) { $k = $r['status'] === 'processing' ? 'confirmed' : $r['status']; $statusCounts[$k] = ($statusCounts[$k] ?? 0) + (int)$r['n']; }
    $v = db()->prepare("SELECT COALESCE(SUM(total), 0) FROM orders $whereSQL" . ($whereSQL ? ' AND' : ' WHERE') . " status NOT IN ('cancelled','failed')");
    $v->execute($whereParams);
    $listValue = (float)$v->fetchColumn();
    if ($whenF !== '') {
        $skip = $statusF === '' ? ($whereSQL ? ' AND' : ' WHERE') . " status NOT IN ('cancelled','failed')" : '';
        $p = db()->prepare("SELECT items FROM orders $whereSQL$skip LIMIT 500");
        $p->execute($whereParams);
        foreach ($p->fetchAll() as $r) {
            foreach (json_decode((string)$r['items'], true) ?: [] as $it) {
                $k = strtolower(trim((string)($it['name'] ?? ''))) . '|' . strtolower((string)($it['unit'] ?? 'kg'));
                if (!isset($pickList[$k])) $pickList[$k] = ['name' => (string)($it['name'] ?? ''), 'unit' => (string)($it['unit'] ?? 'Kg'), 'qty' => 0.0, 'orders' => 0];
                $pickList[$k]['qty'] += (float)($it['qty'] ?? 0);
                $pickList[$k]['orders']++;
            }
        }
        uasort($pickList, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    }
} catch (Exception $e) { /* the page still works without the extras */ }
$totalPages = max(1, (int)ceil($totalOrders / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

$orders = [];
try {
    $sql = "SELECT * FROM orders $whereSQL ORDER BY $orderBy LIMIT $perPage OFFSET $offset";
    $stmt = db()->prepare($sql); $stmt->execute($whereParams); $orders = $stmt->fetchAll();
    foreach ($orders as &$ordRow) { if ($ordRow['status'] === 'processing') $ordRow['status'] = 'confirmed'; }   // one stage
    unset($ordRow);
} catch (Exception $e) { $msg = 'Database error: ' . $e->getMessage(); }

function pageQuery(array $extra = []): string {
    $params = array_merge(['search'=>$_GET['search']??'','status'=>$_GET['status']??'','when'=>$_GET['when']??'','pay'=>$_GET['pay']??'','sort'=>$_GET['sort']??'','per_page'=>$_GET['per_page']??''], $extra);
    $parts = [];
    foreach ($params as $k => $v) { if ($v !== '' && $v !== null) $parts[] = urlencode($k) . '=' . urlencode((string)$v); }
    return '?' . implode('&', $parts);
}

$statusColors = [
    'pending'=>['var(--st-pending-bg)','var(--st-pending-fg)'],'confirmed'=>['var(--st-confirmed-bg)','var(--st-confirmed-fg)'],'processing'=>['var(--st-confirmed-bg)','var(--st-confirmed-fg)'],
    'out_for_delivery'=>['var(--st-out-bg)','var(--st-out-fg)'],'delivered'=>['var(--st-delivered-bg)','var(--st-delivered-fg)'],'failed'=>['var(--st-failed-bg)','var(--st-failed-fg)'],'cancelled'=>['var(--st-failed-bg)','var(--st-failed-fg)']
];
$statusOptions = ['confirmed','out_for_delivery','delivered','failed'];
$vegChoices = [];   // for "Change order": what can be added
try { $vegChoices = db()->query('SELECT veg_id AS id, name, unit FROM vegetables WHERE is_available = 1 ORDER BY name')->fetchAll(PDO::FETCH_ASSOC); }
catch (Throwable $e) { error_log('[FreshSupply] vegetable list for order changes failed: ' . $e->getMessage()); }
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>FreshSupply Admin: Orders</title>
  <?= fs_brand_icons() ?>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-app.css">
  <style>
    .app-content { max-width: 1280px; margin: 0 auto; }
  </style>
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
</head>
<body>
<?php adminThemeInit(); ?>
<?php adminChrome('orders', 'Orders', $admin, $pendingCount); ?>

<div class="app-content">
  <?php adminHelp('orders'); ?>

  <?php if ($msg): ?>
    <div class="app-alert <?= strpos($msg, 'successfully') !== false ? 'app-alert-success' : 'app-alert-error' ?>"><?= htmlspecialchars($msg) ?></div>
  <?php endif; ?>

  <div class="card">
    <div class="orders-toolbar">
      <h2>Orders <span class="order-count"><?= number_format($totalOrders) ?> <?= $filtersOn ? 'shown' : 'total' ?></span></h2>
      <a class="carts-link" href="carts.php">Unfinished carts</a>
    </div>

    <form class="orders-filters<?= ($payF !== '' || $whenF !== '' || $sortF !== 'new') ? ' open' : '' ?>" method="GET" id="filterForm" action="orders.php">
      <input type="hidden" name="status" value="<?= htmlspecialchars($statusF) ?>">
      <input type="hidden" name="when" value="<?= htmlspecialchars($whenF) ?>">
      <input type="hidden" name="page" value="1">
      <div class="of-row">
        <input type="search" name="search" id="orderSearch" placeholder="Search ID / name / phone…" value="<?= htmlspecialchars($searchQ) ?>" autocomplete="off" aria-label="Search orders">
        <button type="button" class="of-more" aria-label="Show more filters" onclick="this.form.classList.toggle('open')">Filters</button>
        <select name="pay" id="payFilter" aria-label="Payment">
          <option value="">Any payment</option>
          <option value="due" <?= $payF === 'due' ? 'selected' : '' ?>>To collect on delivery</option>
          <option value="cash" <?= $payF === 'cash' ? 'selected' : '' ?>>Paid in cash</option>
          <option value="upi" <?= $payF === 'upi' ? 'selected' : '' ?>>Paid by UPI</option>
          <option value="razorpay" <?= $payF === 'razorpay' ? 'selected' : '' ?>>Paid online (earlier orders)</option>
        </select>
        <select name="sort" id="sortFilter" aria-label="Sort orders">
          <option value="new" <?= $sortF === 'new' ? 'selected' : '' ?>>Newest first</option>
          <option value="old" <?= $sortF === 'old' ? 'selected' : '' ?>>Oldest first</option>
          <option value="delivery" <?= $sortF === 'delivery' ? 'selected' : '' ?>>Delivery date</option>
          <option value="total" <?= $sortF === 'total' ? 'selected' : '' ?>>Highest total</option>
        </select>
        <button type="button" class="btn-export" onclick="exportCSV()"><?= adminIcon('download', 16) ?> CSV</button>
      </div>
    </form>

    <div class="chip-row" role="group" aria-label="Delivery date">
      <?php foreach ([''=>'Any date','today'=>'Deliver today','tomorrow'=>'Deliver tomorrow','week'=>'Next 7 days'] as $k => $label): ?>
        <a class="chip<?= $whenF === $k ? ' on' : '' ?>" href="<?= pageQuery(['when' => $k, 'page' => 1]) ?>"<?= $whenF === $k ? ' aria-current="true"' : '' ?>><?= $label ?></a>
      <?php endforeach; ?>
    </div>
    <div class="chip-row" role="group" aria-label="Status">
      <a class="chip<?= $statusF === '' ? ' on' : '' ?>" href="<?= pageQuery(['status' => '', 'page' => 1]) ?>">All <b><?= array_sum($statusCounts) ?></b></a>
      <?php foreach ($validStatuses as $st): $n = $statusCounts[$st] ?? 0; if ($n === 0 && $statusF !== $st && !in_array($st, ['pending','confirmed','delivered'], true)) continue; ?>
        <a class="chip chip-<?= $st ?><?= $statusF === $st ? ' on' : '' ?>" href="<?= pageQuery(['status' => $st, 'page' => 1]) ?>"><?= ucfirst(str_replace('_', ' ', $st)) ?> <b><?= $n ?></b></a>
      <?php endforeach; ?>
    </div>
    <div class="list-summary">
      <span><strong><?= number_format($totalOrders) ?></strong> <?= $totalOrders === 1 ? 'order' : 'orders' ?> &middot; <strong>&#8377;<?= fs_money($listValue) ?></strong> <small>(not counting cancelled or failed)</small></span>
      <?php if ($filtersOn): ?><a href="orders.php" class="clear-filters">Clear filters</a><?php endif; ?>
    </div>

    <?php if ($pickList): ?>
    <details class="pick-list">
      <summary>Pick list for these orders <small>(<?= count($pickList) ?> items)</small></summary>
      <table class="items-mini-table">
        <thead><tr><th>Item</th><th>Total</th><th>In orders</th></tr></thead>
        <tbody>
        <?php foreach ($pickList as $it): ?>
          <tr><td style="font-weight:600;"><?= htmlspecialchars($it['name']) ?></td><td><?= htmlspecialchars(fsQtyText($it['qty'], $it['unit'])) ?></td><td><?= (int)$it['orders'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </details>
    <?php endif; ?>

    <?php if (empty($orders) && $totalOrders === 0 && !$filtersOn): ?>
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
        $customerName = $o['hotel_name'] ?: ($o['hotel_id'] ?? '-');
        $phone = $o['contact'] ?: '-';
        [$bg, $col] = $statusColors[$o['status']] ?? ['var(--fs-surface-2)','var(--fs-ink-2)'];
        $placedIST = (new DateTime($o['created_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('d M Y, h:i A');
        $items = json_decode($o['items'], true) ?: [];
        $itemCount = count($items);
        $paid = fs_order_paid($o);
        $paymentMethod = $paid['mode'] === 'razorpay' ? 'Razorpay' : 'COD';
        $payLabel = $paid['mode'] !== '' ? fs_pay_mode_label($paid['mode']) : 'Cash or UPI on delivery';
        $isEdited = !empty($o['edited']);
        $itemsLine = implode(', ', array_map(fn($i) => ($i['name'] ?? '') . ' ' . fsQtyText($i['qty'] ?? 0, (string)($i['unit'] ?? 'Kg')), $items));
        $waPhone = $phone !== '-' ? fs_phone_e164($phone) : '';
        $dateNice = date('D, d M', strtotime($o['delivery_date']));
        $slotNice = fs_slot_label($o['delivery_slot'] ?? '');
        if ($slotNice !== '') $dateNice .= ', ' . $slotNice;
        $open = in_array($o['status'], ['pending', 'confirmed', 'processing', 'out_for_delivery'], true);
        $etaNice = $open ? fs_eta_label($o['eta_at'] ?? null) : '';
        $upiSaid = $open && !empty($o['upi_claimed_at']);   // the customer says they paid: still to be checked
      ?>
      <div class="order-card" data-order-id="<?= htmlspecialchars($o['order_id']) ?>" data-status="<?= htmlspecialchars($o['status']) ?>" data-wa-paidmode="<?= htmlspecialchars($paid['mode']) ?>"
           data-wa-phone="<?= htmlspecialchars($waPhone) ?>" data-wa-name="<?= htmlspecialchars($customerName) ?>" data-wa-total="<?= htmlspecialchars(fs_money($o['total'])) ?>"
           data-wa-date="<?= htmlspecialchars($dateNice) ?>" data-wa-eta="<?= htmlspecialchars($etaNice) ?>" data-wa-upi="<?= $upiSaid ? '1' : '' ?>" data-wa-items="<?= htmlspecialchars($itemsLine) ?>" data-wa-pay="<?= htmlspecialchars(strtolower($paymentMethod)) ?>"
           data-wa-reason="<?= htmlspecialchars((string)($o['failure_reason'] ?? '')) ?>">
        <div class="order-card-header" onclick="toggleOrderDetail(this, '<?= htmlspecialchars($o['order_id']) ?>')">
          <div class="order-card-left">
            <button class="order-card-toggle" onclick="event.stopPropagation(); toggleOrderDetail(this.closest('.order-card-header'), '<?= htmlspecialchars($o['order_id']) ?>')" aria-label="Show order details"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 6 15 12 9 18"/></svg></button>
            <div>
              <div class="order-card-id">
                <?= htmlspecialchars($o['order_id']) ?>
                <?php if ($isEdited): ?><span class="edited-badge"> Edited</span><?php endif; ?>
              </div>
              <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:2px;">
                <span style="font-size:12px;color:var(--md-on-surface-variant);"><?= htmlspecialchars($customerName) ?></span>
                <span class="badge order-card-badge" style="background:<?= $bg ?>;color:<?= $col ?>;"><?= ucfirst(str_replace('_',' ', $o['status'])) ?></span>
              </div>
              <div class="order-card-items"><?= htmlspecialchars($itemsLine) ?></div>
              <div class="order-card-when">Deliver <?= htmlspecialchars($dateNice) ?> &middot; <?= htmlspecialchars($paid["mode"] !== "" ? fs_pay_mode_label($paid["mode"]) : "Cash or UPI") ?><?= !empty($o['rating']) ? ' &middot; Rated ' . (int)$o['rating'] . '/5' : '' ?><?= $etaNice !== '' ? ' &middot; Arrive by ' . htmlspecialchars($etaNice) : '' ?><?= $upiSaid ? ' &middot; UPI: check payment' : '' ?></div>
            </div>
          </div>
          <div class="order-card-right">
            <span class="order-card-total">₹<?= fs_money($o['total']) ?></span>
            <span style="font-size:14px;color:var(--fs-ink-2);"><?= $itemCount ?> <?= $itemCount === 1 ? "item" : "items" ?></span>
          </div>
          <?php if ($waPhone !== '' || $o['status'] === 'pending'): ?>
          <div class="order-card-actions">
            <?php if ($waPhone !== ''): ?><button type="button" class="order-wa" onclick="event.stopPropagation(); sendWhatsApp(this.closest('.order-card'))" aria-label="WhatsApp <?= htmlspecialchars($customerName) ?> about <?= htmlspecialchars($o['order_id']) ?>" title="WhatsApp the customer"><svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.14-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.22 3.08.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2-1.41.25-.69.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35zM12.05 21.8h-.01a9.9 9.9 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.23-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.89-9.88 2.64 0 5.12 1.03 6.99 2.9a9.82 9.82 0 0 1 2.89 6.99c0 5.45-4.44 9.88-9.89 9.88z"/></svg><span>WhatsApp</span></button><?php endif; ?>
            <?php if ($o['status'] === 'pending'): ?><button type="button" class="order-quick" onclick="event.stopPropagation(); quickConfirm(this.closest('.order-card'))">Confirm</button><?php endif; ?>
          </div>
          <?php endif; ?>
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
                    <tr><td style="font-weight:600;"><?= htmlspecialchars($name) ?></td><td><?= $qty ?> <?= htmlspecialchars($unit) ?></td><td>₹<?= fs_money($price) ?></td><td class="item-line-total">₹<?= fs_money($lineTotal) ?></td></tr>
                    <?php endforeach; ?>
                    <tr style="border-top:2px solid var(--md-outline-variant);"><td colspan="3" style="font-weight:700;color:var(--md-on-surface-variant);">Subtotal</td><td style="font-weight:700;">₹<?= fs_money($o['subtotal']) ?></td></tr>
                    <?php if ((float)$o['transport'] > 0): ?><tr><td colspan="3" style="color:var(--md-on-surface-variant);">Delivery Fee</td><td style="font-weight:600;">₹<?= fs_money($o['transport']) ?></td></tr><?php endif; ?>
                    <tr><td colspan="3" style="font-weight:700;border-top:1px solid var(--md-outline-variant);">Total</td><td style="font-weight:700;color:var(--md-primary);">₹<?= fs_money($o['total']) ?></td></tr>
                  </tbody>
                </table>
                <?php else: ?><p style="color:var(--md-outline);font-size:13px;padding:10px 0;">Item details not available</p><?php endif; ?>
                <?php if ($open && $paid['mode'] === '' && !empty($items)): ?>
                <button type="button" class="btn-change-order" onclick="openChangeOrder(this)" data-order="<?= htmlspecialchars($o['order_id']) ?>"
                        data-lines="<?= htmlspecialchars(json_encode(array_map(fn($i) => ['id' => (string)($i['id'] ?? ''), 'name' => $i['name'] ?? '', 'qty' => (float)($i['qty'] ?? 0), 'unit' => $i['unit'] ?? 'Kg'], $items))) ?>">Change order</button>
                <?php endif; ?>
              </div>

              <!-- RIGHT: Customer & Order Info -->
              <div class="detail-section">
                <div class="detail-section-title">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                  Customer & Order Info
                </div>
                <div class="detail-info-grid">
                  <div class="detail-info-item"><div class="detail-info-label">Customer</div><div class="detail-info-value"><?php if ($isFull && preg_match('/^PUB(\d+)$/', (string)($o['hotel_id'] ?? ''), $cm)): ?><a href="customer.php?id=<?= (int)$cm[1] ?>" style="color:var(--fs-leaf);font-weight:700;text-decoration:none"><?= htmlspecialchars($customerName) ?> &rarr;</a><?php else: ?><?= htmlspecialchars($customerName) ?><?php endif; ?></div></div>
                  <div class="detail-info-item"><div class="detail-info-label">Phone</div><div class="detail-info-value"><?php if ($phone && $phone !== '-'): ?><a href="tel:<?= htmlspecialchars($phone) ?>" style="color:var(--md-primary);text-decoration:none;"><?= htmlspecialchars($phone) ?></a><?php else: ?>-<?php endif; ?></div></div>
                  <div class="detail-info-item" style="grid-column:1/-1;"><div class="detail-info-label">Delivery Address</div><div class="detail-info-value"><?= htmlspecialchars($o['delivery_address'] ?? 'Not provided') ?>
                    <?php if (isset($o['geo_lat']) && $o['geo_lat'] !== null && $o['geo_lng'] !== null): ?>
                      <a class="order-map-link" href="<?= htmlspecialchars(fs_maps_url((float)$o['geo_lat'], (float)$o['geo_lng'])) ?>" target="_blank" rel="noopener noreferrer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg> Open pin in Maps<?= !empty($o['geo_accuracy']) ? ' (about ' . (int)$o['geo_accuracy'] . ' m)' : '' ?></a>
                    <?php endif; ?></div></div>
                  <div class="detail-info-item"><div class="detail-info-label">Delivery Date</div><div class="detail-info-value"><?= date('l, d M Y', strtotime($o['delivery_date'])) ?><?= $slotNice !== '' ? '<br>' . htmlspecialchars($slotNice) : '' ?></div></div>
                  <?php if (!empty($o['rating'])): ?><div class="detail-info-item"><div class="detail-info-label">Customer rating</div><div class="detail-info-value"><?= (int)$o['rating'] ?> of 5 stars<?= !empty($o['rating_note']) ? '<br>' . htmlspecialchars($o['rating_note']) : '' ?></div></div><?php endif; ?>
                  <div class="detail-info-item"><div class="detail-info-label">Payment</div><div class="detail-info-value"><span class="payment-badge payment-<?= strtolower($paymentMethod) ?>"><?= htmlspecialchars($payLabel) ?></span></div></div>
                  <?php if ($upiSaid): ?><div class="detail-info-item"><div class="detail-info-label">UPI, the customer says</div><div class="detail-info-value">Paid on <?= htmlspecialchars(date('d M, h:i A', strtotime(fs_local_time((string)$o['upi_claimed_at'])))) ?><?= !empty($o['upi_claim_ref']) ? ', ID ' . htmlspecialchars($o['upi_claim_ref']) : '' ?>. Check your UPI app.</div></div><?php endif; ?>
                  <?php if (in_array($paid['mode'], ['cash', 'upi'], true)): ?>
                  <div class="detail-info-item"><div class="detail-info-label">Payment received</div><div class="detail-info-value">
                    <?= htmlspecialchars(date('d M Y, h:i A', strtotime(fs_local_time((string)$paid['paid_at'])))) ?><?= !empty($o['paid_by']) ? ' by ' . htmlspecialchars($o['paid_by']) : '' ?></div></div>
                  <?php if ($paid['ref'] !== ''): ?><div class="detail-info-item"><div class="detail-info-label">UPI transaction ID</div><div class="detail-info-value"><?= htmlspecialchars($paid['ref']) ?></div></div><?php endif; ?>
                  <?php if ($paid['proof']): ?><div class="detail-info-item"><div class="detail-info-label">Payment photo</div><div class="detail-info-value"><a href="proof.php?f=<?= rawurlencode((string)$o['pay_proof']) ?>" target="_blank" rel="noopener noreferrer">View photo</a></div></div><?php endif; ?>
                  <?php endif; ?>
                  <?php if ($o['failure_reason']): ?>
                  <div class="detail-info-item" style="grid-column:1/-1;"><div class="detail-info-label">Failure Reason</div><div class="detail-info-value failure-reason"><?= htmlspecialchars($o['failure_reason']) ?></div></div>
                  <?php endif; ?>
                  <?php if (!empty($o['instructions'])):
                    $displayInstructions = trim(preg_replace('/\[Payment:.*?\]\n*/', '', $o['instructions']));
                    $displayInstructions = trim(preg_replace('/\n*\[Payment:.*?\]/', '', $displayInstructions));
                  ?>
                  <?php if ($displayInstructions): ?>
                  <div class="detail-info-item" style="grid-column:1/-1;"><div class="detail-info-label">Instructions</div><div class="detail-info-value" style="font-weight:400;font-style:italic;color:var(--md-on-surface-variant);"><?= nl2br(htmlspecialchars($displayInstructions)) ?></div></div>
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
                  <?php if ($o['status'] !== 'delivered'): ?>
                  <fieldset class="deliver-panel" style="display:none;">
                    <legend>How did the customer pay? <span class="deliver-amount">Collect &#8377;<?= fs_money($o['total']) ?></span></legend>
                    <div class="deliver-modes">
                      <label><input type="radio" name="paymode-<?= htmlspecialchars($o['order_id']) ?>" value="cash"> Cash</label>
                      <label><input type="radio" name="paymode-<?= htmlspecialchars($o['order_id']) ?>" value="upi"> UPI</label>
                    </div>
                    <div class="deliver-upi" style="display:none;">
                      <input type="text" class="pay-ref" maxlength="40" autocomplete="off" autocapitalize="characters" placeholder="UPI transaction ID" aria-label="UPI transaction ID" value="<?= htmlspecialchars((string)($o['upi_claim_ref'] ?? '')) ?>">
                      <label class="deliver-photo"><span class="deliver-photo-text">Or add a photo of the payment screen</span>
                        <input type="file" class="pay-proof" accept="image/*" capture="environment"></label>
                      <div class="deliver-hint">A transaction ID or a photo is needed for UPI.</div>
                    </div>
                  </fieldset>
                  <?php endif; ?>
                  <button class="btn-status-update" onclick="updateOrderStatus(this, '<?= htmlspecialchars($o['order_id']) ?>')">
                    <span class="spinner"></span><span class="btn-text">Update Status</span>
                  </button>
 <?php if ($o['status'] === 'delivered'): ?><a class="btn-inv-order" href="../invoice.php?order=<?= rawurlencode($o['order_id']) ?>" download>Download invoice</a><?php endif; ?>
                  <?php if ($waPhone !== ''): ?><button type="button" class="btn-wa-order" onclick="sendWhatsApp(this.closest('.order-card'))">WhatsApp customer</button><?php endif; ?>
                  <?php if ($o['status'] === 'pending'): ?>
                  <button class="btn-cancel-order" onclick="confirmAdminCancel('<?= htmlspecialchars($o['order_id']) ?>', this)">Cancel</button>
                  <?php endif; ?>
                  <span class="status-msg" data-order-id="<?= htmlspecialchars($o['order_id']) ?>"></span>
                </div>
                <?php if ($o['status'] === 'delivered') adminRefundBox($o, fs_order_refunds((string)$o['order_id']), adminCan('refunds')); ?>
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
<div id="refreshBanner" onclick="location.reload()">New orders detected. Tap to refresh</div>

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

// ── WhatsApp the customer: the message is written for the order's current status; you only press send ──
function sendWhatsApp(card) {
  const d = card.dataset;
  if (!d.waPhone) { showToast('This order has no phone number'); return; }
  const sel = card.querySelector('.status-select');
  const status = sel ? sel.value : 'confirmed';
  const first = (d.waName || '').trim().split(/\s+/)[0] || 'there';
  const id = card.dataset.orderId;
  const cod = d.waPay !== 'razorpay' && !d.waPaidmode;
  let m;
  if (status === 'out_for_delivery') {
    m = 'Hi ' + first + ', your FreshSupply order ' + id + ' is on the way.' + (d.waEta ? ' It should reach you by ' + d.waEta + '.' : '') + (d.waUpi ? '\nWe are checking your UPI payment of Rs ' + d.waTotal + '.' : cod ? '\nPlease keep Rs ' + d.waTotal + ' ready (cash on delivery).' : '\nIt is already paid, nothing to pay.');
  } else if (status === 'delivered') {
    m = 'Hi ' + first + ', your FreshSupply order ' + id + ' has been delivered. Thank you!\nIf anything is not right, reply here and we will fix it.';
  } else if (status === 'failed' || status === 'cancelled') {
    m = 'Hi ' + first + ', sorry, we could not complete your FreshSupply order ' + id + '.' + (d.waReason ? '\nReason: ' + d.waReason + '.' : '') + '\nReply here and we will help you order again.';
  } else {
    m = 'Hi ' + first + ', thank you for your FreshSupply order ' + id + '.\n' + d.waItems + '\nTotal: Rs ' + d.waTotal + (d.waUpi ? ' (UPI, we are checking it)' : cod ? ' (cash on delivery)' : ' (paid online)') + '\nDelivery: ' + d.waDate + '.\nWe will message you before we arrive.';
  }
  window.open('https://wa.me/' + d.waPhone + '?text=' + encodeURIComponent(m), '_blank', 'noopener');
}

// ── One tap: confirm a pending order ──
function quickConfirm(card) {
  const sel = card.querySelector('.status-select');
  const btn = card.querySelector('.btn-status-update');
  if (!sel || !btn) return;
  sel.value = 'confirmed';
  updateOrderStatus(btn, card.dataset.orderId);
  const q = card.querySelector('.order-quick');
  if (q) q.remove();
}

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
    msgEl.textContent = 'Please provide a failure reason';
    msgEl.className = 'status-msg error';
    failInput.style.display = 'block';
    failInput.focus();
    return;
  }

  const cardEl = btn.closest('.order-card');
  let formBody = null;
  if (newStatus === 'delivered') {
    if (cardEl.dataset.status === 'delivered') { msgEl.textContent = 'Already delivered'; msgEl.className = 'status-msg'; return; }
    // Delivery is only confirmed together with how it was paid.
    const panel = detailRow.querySelector('.deliver-panel');
    const mode = panel.querySelector('input[type=radio]:checked');
    const ref = panel.querySelector('.pay-ref').value.trim();
    const file = panel.querySelector('.pay-proof').files[0];
    panel.style.display = '';
    let problem = '';
    if (!mode) problem = 'Choose Cash or UPI';
    else if (mode.value === 'upi' && !ref && !file) problem = 'For UPI, add the transaction ID or a photo';
    else if (file && file.size > 8 * 1024 * 1024) problem = 'That photo is too large (8 MB at most)';
    if (problem) { msgEl.textContent = problem; msgEl.className = 'status-msg error'; return; }
    formBody = new FormData();
    formBody.append('order_id', orderId);
    formBody.append('status', 'delivered');
    formBody.append('pay_mode', mode.value);
    if (mode.value === 'upi') { formBody.append('pay_ref', ref); if (file) formBody.append('proof', file); }
  }

  btn.classList.add('loading');
  btn.disabled = true;
  msgEl.className = 'status-msg';

  try {
    const res = await fetch('../api/admin-orders.php?action=status', formBody
      ? { method: 'POST', body: formBody }
      : { method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ order_id: orderId, status: newStatus, failure_reason: failInput.value.trim() || null }) });
    const data = await res.json();
    if (data.success) {
      msgEl.textContent = data.message || 'Status updated!';
      msgEl.className = 'status-msg success';
      if (newStatus === 'delivered') {
        const card0 = btn.closest('.order-card');
        card0.dataset.status = 'delivered';
        const pm = detailRow.querySelector('input[type=radio]:checked');
        if (pm) card0.dataset.waPaidmode = pm.value;
        const pn = detailRow.querySelector('.deliver-panel'); if (pn) pn.remove();
        if (!detailRow.querySelector('.btn-inv-order')) {
          const a = document.createElement('a');
          a.className = 'btn-inv-order'; a.download = ''; a.textContent = 'Download invoice';
          a.href = '../invoice.php?order=' + encodeURIComponent(orderId);
          btn.insertAdjacentElement('afterend', a);
        }
      }
      // Update the status badge in the card header
      const card = btn.closest('.order-card');
      const badge = card.querySelector('.order-card-badge');
      const labels = { pending:'Pending', confirmed:'Confirmed', out_for_delivery:'Out for Delivery', delivered:'Delivered', cancelled:'Cancelled', failed:'Failed' };
      if (badge) {
        const colors = { pending:['var(--st-pending-bg)','var(--st-pending-fg)'], confirmed:['var(--st-confirmed-bg)','var(--st-confirmed-fg)'], out_for_delivery:['var(--st-out-bg)','var(--st-out-fg)'], delivered:['var(--st-delivered-bg)','var(--st-delivered-fg)'], failed:['var(--st-failed-bg)','var(--st-failed-fg)'], cancelled:['var(--st-failed-bg)','var(--st-failed-fg)'] };
        const c = colors[newStatus] || ['var(--fs-surface-2)','var(--fs-ink-2)'];
        badge.textContent = labels[newStatus] || newStatus;
        badge.style.background = c[0];
        badge.style.color = c[1];
      }
      // If no longer pending, hide cancel button
      if (newStatus !== 'pending') {
        const cancelBtn = card.querySelector('.btn-cancel-order');
        if (cancelBtn) cancelBtn.style.display = 'none';
        const quick = card.querySelector('.order-quick');
        if (quick) quick.remove();
      }
      showToast('Status updated to ' + (labels[newStatus] || newStatus));
    } else {
      msgEl.textContent = '' + (data.message || 'Update failed');
      msgEl.className = 'status-msg error';
    }
  } catch(e) {
    msgEl.textContent = 'Request failed: ' + (e.message || 'unknown error');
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
    const panel = row.querySelector('.deliver-panel');
    if (panel) panel.style.display = e.target.value === 'delivered' ? '' : 'none';
  }
  if (e.target.matches && e.target.matches('.deliver-modes input')) {
    const panel = e.target.closest('.deliver-panel');
    panel.querySelector('.deliver-upi').style.display = e.target.value === 'upi' ? '' : 'none';
  }
  if (e.target.classList && e.target.classList.contains('pay-proof')) {
    const t = e.target.closest('.deliver-photo').querySelector('.deliver-photo-text');
    t.textContent = e.target.files[0] ? 'Photo added: ' + e.target.files[0].name : 'Or add a photo of the payment screen';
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
        if (badge) { badge.textContent = 'Cancelled'; badge.style.background = 'var(--fs-danger-bg)'; badge.style.color = 'var(--fs-danger)'; }
        btn.style.display = 'none';
        showToast('Order cancelled');
      } else {
        showToast('' + (data.message || 'Cancel failed'));
      }
    } catch(e) { showToast('Cancel failed: ' + (e.message || 'unknown error')); console.error('Cancel error:', e); }
  };
}

// ── CSV Export ──
async function exportCSV() {
  showToast('Preparing CSV…');
  try {
    const res = await fetch('../api/admin-orders.php?action=export_csv');
    const data = await res.json();
    if (!data.success || !data.orders || !data.orders.length) {
      showToast('No orders to export');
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
    showToast('Orders exported as CSV');
  } catch(e) { showToast('Export failed'); }
}

// ── Toast ──
window.FS_VEGS = <?= json_encode($vegChoices, JSON_HEX_TAG | JSON_HEX_AMP) ?>;

// ── Change the vegetables on an order, when the customer asks ──
function changeRow(line) {
  const row = document.createElement('label');
  row.className = 'change-row';
  row.dataset.id = line.id;
  const name = document.createElement('span');
  name.textContent = line.name;
  const qty = document.createElement('input');
  qty.type = 'number';
  qty.min = '0';
  qty.step = line.unit.toLowerCase() === 'kg' ? '0.25' : '1';
  qty.value = line.qty;
  qty.setAttribute('aria-label', 'Quantity of ' + line.name);
  const unit = document.createElement('small');
  unit.textContent = line.unit;
  row.append(name, qty, unit);
  return row;
}

function openChangeOrder(btn) {
  const form = document.createElement('div');
  form.className = 'change-order';
  const rows = document.createElement('div');
  JSON.parse(btn.dataset.lines).forEach(l => rows.appendChild(changeRow(l)));
  const add = document.createElement('select');
  add.setAttribute('aria-label', 'Add a vegetable');
  add.add(new Option('Add a vegetable', ''));
  window.FS_VEGS.forEach(v => add.add(new Option(v.name, v.id)));
  add.addEventListener('change', () => {
    const veg = window.FS_VEGS.find(v => v.id === add.value);
    add.value = '';
    if (!veg) return;
    const there = Array.from(rows.children).find(r => r.dataset.id === veg.id);
    if (!there) rows.appendChild(changeRow({ id: veg.id, name: veg.name, unit: veg.unit, qty: 1 }));
    (there || rows.lastElementChild).querySelector('input').focus();
  });
  const hint = document.createElement('p');
  hint.textContent = 'Set a quantity to 0 to take it off. Kg can be 0.25, 0.5, 0.75 or whole kilos.';
  const msg = document.createElement('p');
  msg.className = 'change-msg';
  msg.setAttribute('role', 'status');
  const save = document.createElement('button');
  save.type = 'button';
  save.className = 'btn-change-save';
  save.textContent = 'Save changes';
  const back = document.createElement('button');
  back.type = 'button';
  back.className = 'btn-change-order';
  back.textContent = 'Close';
  back.addEventListener('click', () => { form.remove(); btn.hidden = false; });
  save.addEventListener('click', async () => {
    save.disabled = true;
    msg.textContent = '';
    const items = Array.from(rows.children).map(r => ({ id: r.dataset.id, qty: r.querySelector('input').value }));
    try {
      const res = await fetch('../api/admin-orders.php?action=change_items', {
        method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ order_id: btn.dataset.order, items: items }) });
      const data = await res.json();
      if (data.success) {
        sessionStorage.setItem('fs_order_changed', data.message);
        location.reload();
        return;
      }
      msg.textContent = data.message || 'Could not change the order.';
    } catch (e) { msg.textContent = 'Network problem. Try again.'; }
    save.disabled = false;
  });
  const actions = document.createElement('div');
  actions.className = 'change-actions';
  actions.append(save, back);
  form.append(rows, add, hint, msg, actions);
  btn.hidden = true;
  btn.after(form);
}

document.addEventListener('DOMContentLoaded', () => {
  const said = sessionStorage.getItem('fs_order_changed');
  if (!said) return;
  sessionStorage.removeItem('fs_order_changed');
  alert(said);
});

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
        showToast('New orders detected (' + (data.total_orders - lastCount) + ' new)');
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
  const status = document.getElementById('payFilter');
  const sort = document.getElementById('sortFilter');
  if (sort) sort.addEventListener('change', function() { document.getElementById('filterForm').submit(); });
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

<?php adminRefundScript(); ?>
<?php adminThemeScript(); ?>
</body>
</html>
