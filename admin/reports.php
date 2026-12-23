<?php
/**
 * FreshSupply Admin: Reports.
 * Revenue by day or by month, the top-selling vegetables, and how customers paid.
 * Counts delivered orders only, on their delivery date; refunds are taken off on the day they were given.
 * Full admin only. "Download CSV" gives the table you are looking at.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/format.php';
require_once BASEPATH . '/includes/order_events.php';
require_once BASEPATH . '/includes/delivery.php';
require_once BASEPATH . '/includes/refunds.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('reports');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$tz  = new DateTimeZone('Asia/Kolkata');
$now = new DateTime('now', $tz);

$view = ($_GET['view'] ?? 'day') === 'month' ? 'month' : 'day';
$valid = fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4));
if ($view === 'month') {
    $to   = $now->format('Y-m-d');
    $from = (new DateTime('first day of this month', $tz))->modify('-11 months')->format('Y-m-d');
} else {
    $to   = $valid($_GET['to'] ?? '')   ? $_GET['to']   : $now->format('Y-m-d');
    $from = $valid($_GET['from'] ?? '') ? $_GET['from'] : (new DateTime($to, $tz))->modify('-29 days')->format('Y-m-d');
    if ($from > $to) [$from, $to] = [$to, $from];
    if ((new DateTime($from))->diff(new DateTime($to))->days > 366) $from = (new DateTime($to))->modify('-366 days')->format('Y-m-d');
}

$buckets = []; $items = []; $pay = ['cash' => 0.0, 'upi' => 0.0, 'other' => 0.0]; $orders = 0; $dbError = false;
try {
    fs_ensure_delivery_columns();
    $q = db()->prepare("SELECT delivery_date, total, items, pay_mode FROM orders WHERE status = 'delivered' AND delivery_date BETWEEN ? AND ?");
    $q->execute([$from, $to]);
    $key = fn($date) => $view === 'month' ? substr($date, 0, 7) : $date;
    foreach ($q as $o) {
        $k = $key((string)$o['delivery_date']);
        $b = &$buckets[$k]; $b = $b ?? ['orders' => 0, 'sales' => 0.0, 'refunds' => 0.0];
        $b['orders']++; $b['sales'] += (float)$o['total']; unset($b);
        $orders++;
        $pm = in_array($o['pay_mode'], ['cash', 'upi'], true) ? $o['pay_mode'] : 'other';
        $pay[$pm] += (float)$o['total'];
        foreach ((json_decode((string)$o['items'], true) ?: []) as $it) {
            $nm = trim((string)($it['name'] ?? '')); if ($nm === '') continue;
            $qty = (float)($it['qty'] ?? 0); $price = (float)($it['price'] ?? 0);
            $i = &$items[$nm]; $i = $i ?? ['qty' => 0.0, 'rev' => 0.0, 'unit' => (string)($it['unit'] ?? ''), 'orders' => 0];
            $i['qty'] += $qty; $i['rev'] += $qty * $price; $i['orders']++; unset($i);
        }
    }
    if (fs_ensure_refunds()) {
        $rq = db()->query('SELECT amount, created_at FROM order_refunds');
        foreach ($rq as $r) {
            $d = date('Y-m-d', strtotime(fs_local_time((string)$r['created_at'])));
            if ($d < $from || $d > $to) continue;
            $k = $key($d);
            $b = &$buckets[$k]; $b = $b ?? ['orders' => 0, 'sales' => 0.0, 'refunds' => 0.0];
            $b['refunds'] += (float)$r['amount']; unset($b);
        }
    }
} catch (Throwable $e) {
    error_log('[FreshSupply] reports failed: ' . $e->getMessage());
    $dbError = true;
}
krsort($buckets);
$sales = array_sum(array_column($buckets, 'sales')); $refunds = array_sum(array_column($buckets, 'refunds')); $net = $sales - $refunds;
$byRev = $items; uasort($byRev, fn($a, $b) => $b['rev'] <=> $a['rev']); $byRev = array_slice($byRev, 0, 10, true);
$byQty = $items; uasort($byQty, fn($a, $b) => $b['qty'] <=> $a['qty']); $byQty = array_slice($byQty, 0, 10, true);
$label = function (string $k) use ($view) { return $view === 'month' ? date('M Y', strtotime($k . '-01')) : date('D, j M Y', strtotime($k)); };

if (isset($_GET['csv'])) {
    while (ob_get_level() > 0) @ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="freshsupply-revenue-' . $view . '-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $safe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : $v;   // a spreadsheet must never run a cell as a formula
    fputcsv($out, [$view === 'month' ? 'Month' : 'Day', 'Orders', 'Sales', 'Refunds', 'Net']);
    foreach ($buckets as $k => $b) fputcsv($out, [$safe($label($k)), $b['orders'], number_format($b['sales'], 2, '.', ''), number_format($b['refunds'], 2, '.', ''), number_format($b['sales'] - $b['refunds'], 2, '.', '')]);
    fputcsv($out, []);
    fputcsv($out, ['Top items', 'Quantity', 'Sales']);
    foreach ($byRev as $nm => $i) fputcsv($out, [$safe($nm), rtrim(rtrim(number_format($i['qty'], 2, '.', ''), '0'), '.') . ' ' . $i['unit'], number_format($i['rev'], 2, '.', '')]);
    fclose($out);
    exit;
}
$self = fn(array $x = []) => 'reports.php?' . http_build_query(array_filter(array_merge(['view' => $view, 'from' => $view === 'day' ? $from : '', 'to' => $view === 'day' ? $to : ''], $x), 'strlen'));
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>FreshSupply Admin: Reports</title>
  <?= fs_brand_icons() ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/admin-app.css">
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
<style>
.app-content{max-width:860px;margin:0 auto}
.rp-tabs{display:flex;gap:6px;margin-bottom:10px}
.rp-tabs a{display:inline-flex;align-items:center;min-height:40px;padding:0 18px;border-radius:var(--fs-r-pill);border:1px solid var(--fs-line-strong);color:var(--fs-ink-2);font-weight:700;font-size:14px;text-decoration:none;background:var(--fs-surface)}
.rp-tabs a.on{background:var(--fs-leaf);border-color:var(--fs-leaf);color:var(--fs-on-leaf)}
.rp-range{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin-bottom:12px}
.rp-range label{display:grid;gap:3px;font-size:12px;font-weight:700;color:var(--fs-ink-3)}
.rp-range input{min-height:44px;padding:0 10px;border:1.5px solid var(--fs-line-strong);border-radius:12px;font:inherit;font-size:15px;background:var(--fs-surface);color:var(--fs-ink)}
.rp-range button,.rp-dl{min-height:44px;padding:0 16px;border-radius:12px;font:inherit;font-weight:700;display:inline-flex;align-items:center;text-decoration:none;cursor:pointer}
.rp-kpis{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-bottom:6px}
.rp-k{padding:12px;border:1px solid var(--fs-line);border-radius:var(--fs-r-card);background:var(--fs-surface-2)}
.rp-k b{display:block;font-size:20px;font-weight:800;color:var(--fs-ink);line-height:1.15}
.rp-k span{display:block;margin-top:3px;font-size:12px;color:var(--fs-ink-3)}
.rp-table{width:100%;border-collapse:collapse;font-size:14px}
.rp-table th{white-space:nowrap;text-align:left;padding:8px 6px;font-size:11.5px;text-transform:uppercase;letter-spacing:.3px;color:var(--fs-ink-3);border-bottom:1px solid var(--fs-line)}
.rp-table td{padding:10px 6px;border-bottom:1px solid var(--fs-line);color:var(--fs-ink)}
.rp-table .n{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
.rp-table tfoot td{font-weight:800;border-bottom:0}
.rp-bar{display:block;height:6px;margin-top:5px;border-radius:3px;background:var(--fs-leaf);opacity:.75}
.rp-two{display:grid;gap:16px}
.rp-empty{padding:18px 4px;color:var(--fs-ink-3);font-size:14px}
@media (min-width:768px){.rp-kpis{grid-template-columns:repeat(4,minmax(0,1fr))}.rp-two{grid-template-columns:1fr 1fr}}
</style></head><body>
<?php adminThemeInit(); ?>
<?php adminChrome('reports', 'Reports', $admin, null); ?>
<div class="app-content">
  <?php adminHelp('reports'); ?>
  <div class="card">
    <h2>Revenue</h2>
    <nav class="rp-tabs" aria-label="Report view">
      <a href="reports.php?view=day" class="<?= $view === 'day' ? 'on' : '' ?>">By day</a>
      <a href="reports.php?view=month" class="<?= $view === 'month' ? 'on' : '' ?>">By month</a>
    </nav>
    <?php if ($view === 'day'): ?>
    <form class="rp-range" method="get"><input type="hidden" name="view" value="day">
      <label>From<input type="date" name="from" value="<?= $h($from) ?>" max="<?= $h($now->format('Y-m-d')) ?>"></label>
      <label>To<input type="date" name="to" value="<?= $h($to) ?>" max="<?= $h($now->format('Y-m-d')) ?>"></label>
      <button type="submit" class="btn-green">Show</button>
    </form>
    <?php else: ?><p style="margin:0 0 12px;font-size:13px;color:var(--fs-ink-3)">The last 12 months.</p><?php endif; ?>

    <?php if ($dbError): ?><div class="rp-empty">The report could not be loaded. Please try again.</div><?php else: ?>
    <div class="rp-kpis">
      <div class="rp-k"><b>&#8377;<?= $h(fs_money($net)) ?></b><span>Net revenue</span></div>
      <div class="rp-k"><b><?= (int)$orders ?></b><span>Delivered orders</span></div>
      <div class="rp-k"><b>&#8377;<?= $h(fs_money($orders ? $sales / $orders : 0)) ?></b><span>Average order</span></div>
      <div class="rp-k"><b>&#8377;<?= $h(fs_money($refunds)) ?></b><span>Refunded</span></div>
    </div>
    <?php if (!$buckets): ?><div class="rp-empty">No delivered orders in this period.</div><?php else:
        $maxSales = max(array_column($buckets, 'sales')) ?: 1; ?>
    <div style="overflow-x:auto"><table class="rp-table">
      <thead><tr><th><?= $view === 'month' ? 'Month' : 'Day' ?></th><th class="n">Orders</th><th class="n">Sales</th><th class="n">Refunds</th><th class="n">Net</th></tr></thead>
      <tbody>
        <?php foreach ($buckets as $k => $b): ?>
        <tr><td><?= $h($label($k)) ?><span class="rp-bar" style="width:<?= (int)round($b['sales'] / $maxSales * 100) ?>%"></span></td><td class="n"><?= (int)$b['orders'] ?></td><td class="n">&#8377;<?= $h(fs_money($b['sales'])) ?></td><td class="n"><?= $b['refunds'] > 0 ? '&#8377;' . $h(fs_money($b['refunds'])) : '-' ?></td><td class="n"><b>&#8377;<?= $h(fs_money($b['sales'] - $b['refunds'])) ?></b></td></tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td>Total</td><td class="n"><?= (int)$orders ?></td><td class="n">&#8377;<?= $h(fs_money($sales)) ?></td><td class="n">&#8377;<?= $h(fs_money($refunds)) ?></td><td class="n">&#8377;<?= $h(fs_money($net)) ?></td></tr></tfoot>
    </table></div>
    <p style="margin:12px 0 0"><a class="rp-dl btn-outline" href="<?= $h($self(['csv' => '1'])) ?>">Download CSV</a></p>
    <?php endif; endif; ?>
  </div>

  <?php if (!$dbError && $items): ?>
  <div class="rp-two">
    <div class="card">
      <h2>Top vegetables by sales</h2>
      <table class="rp-table"><tbody>
        <?php $i = 0; $maxRev = max(array_column($byRev, 'rev')) ?: 1; foreach ($byRev as $nm => $it): $i++; ?>
        <tr><td><?= $i ?>. <?= $h($nm) ?><span class="rp-bar" style="width:<?= (int)round($it['rev'] / $maxRev * 100) ?>%"></span></td><td class="n">&#8377;<?= $h(fs_money($it['rev'])) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table>
    </div>
    <div class="card">
      <h2>Top vegetables by quantity</h2>
      <table class="rp-table"><tbody>
        <?php $i = 0; foreach ($byQty as $nm => $it): $i++; ?>
        <tr><td><?= $i ?>. <?= $h($nm) ?></td><td class="n"><?= $h(fsQtyText($it['qty'], $it['unit'])) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table>
    </div>
  </div>
  <div class="card">
    <h2>How customers paid</h2>
    <table class="rp-table"><tbody>
      <tr><td>Cash</td><td class="n">&#8377;<?= $h(fs_money($pay['cash'])) ?></td></tr>
      <tr><td>UPI</td><td class="n">&#8377;<?= $h(fs_money($pay['upi'])) ?></td></tr>
      <?php if ($pay['other'] > 0): ?><tr><td>Not recorded (older orders)</td><td class="n">&#8377;<?= $h(fs_money($pay['other'])) ?></td></tr><?php endif; ?>
    </tbody></table>
  </div>
  <?php endif; ?>
</div>
<?php adminThemeScript(); ?>
</body></html>
