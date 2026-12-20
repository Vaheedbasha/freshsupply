<?php
/**
 * FreshSupply Admin: one customer.
 * Their details, saved addresses, what they have ordered and spent, and every order with its payment.
 * Opened from the Customers list. The switch on/off button works here too.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/order_events.php';
require_once BASEPATH . '/includes/delivery.php';
require_once BASEPATH . '/includes/format.php';
require_once BASEPATH . '/includes/audit.php';
require_once BASEPATH . '/includes/customer_notes.php';
require_once BASEPATH . '/includes/refunds.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('full_admin');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
$h  = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$statusText = ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'processing' => 'Confirmed', 'out_for_delivery' => 'Out for delivery',
               'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'failed' => 'Failed'];
$statusClass = ['pending' => 'pending', 'confirmed' => 'confirmed', 'processing' => 'confirmed', 'out_for_delivery' => 'out',
                'delivered' => 'delivered', 'cancelled' => 'failed', 'failed' => 'failed'];
$when = fn($t) => $t ? date('j M Y, g:i A', strtotime(fs_local_time((string)$t))) : '';

// Switch on or off (the security token is checked for every POST in bootstrap.php)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id > 0 && in_array($_POST['do'] ?? '', ['note_add', 'note_delete'], true)) {
    try {
        $who = db()->prepare('SELECT name FROM public_users WHERE id = ?'); $who->execute([$id]);
        $cname = (string)$who->fetchColumn();
        if ($_POST['do'] === 'note_add') {
            if (fs_customer_note_add($id, (string)($_POST['note'] ?? ''), (string)($_SESSION['admin_username'] ?? 'admin'))) {
                fs_audit('customer.note', $cname, 'Added a note.');
                $_SESSION['cust_flash'] = ['ok', 'Note saved.'];
            } else $_SESSION['cust_flash'] = ['err', 'Write something first.'];
        } elseif (fs_customer_note_delete($id, (int)($_POST['note_id'] ?? 0))) {
            fs_audit('customer.note_delete', $cname, 'Deleted a note.');
            $_SESSION['cust_flash'] = ['ok', 'Note deleted.'];
        }
    } catch (Throwable $e) {
        error_log('[FreshSupply] customer note failed: ' . $e->getMessage());
        $_SESSION['cust_flash'] = ['err', 'That did not work. Please try again.'];
    }
    header('Location: customer.php?id=' . $id . '#notes');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id > 0) {
    $to = ($_POST['to'] ?? '') === 'on' ? 1 : (($_POST['to'] ?? '') === 'off' ? 0 : null);
    if ($to !== null) {
        try {
            db()->prepare('UPDATE public_users SET is_active = ? WHERE id = ?')->execute([$to, $id]);
            $nmQ = db()->prepare('SELECT name FROM public_users WHERE id = ?'); $nmQ->execute([$id]);
            fs_audit($to ? 'customer.on' : 'customer.off', (string)$nmQ->fetchColumn(), $to ? 'Switched on.' : 'Switched off.');
            $_SESSION['cust_flash'] = ['ok', $to ? 'Customer is switched on again.' : 'Customer is switched off. They are signed out and cannot sign in.'];
        } catch (Throwable $e) {
            error_log('[FreshSupply] customer switch failed: ' . $e->getMessage());
            $_SESSION['cust_flash'] = ['err', 'That did not work. Please try again.'];
        }
    }
    header('Location: customer.php?id=' . $id);
    exit;
}
$flash = $_SESSION['cust_flash'] ?? null; unset($_SESSION['cust_flash']);

$notes = []; $refundsBy = []; $user = null; $addresses = []; $orders = []; $guestOrders = []; $stats = null; $top = []; $dbError = false;
$page = max(1, (int)($_GET['page'] ?? 1)); $per = 15; $totalOrders = 0;
try {
    $s = db()->prepare('SELECT id, name, email, phone, is_active, email_verified, created_at FROM public_users WHERE id = ?');
    $s->execute([$id]);
    $user = $s->fetch() ?: null;
    if ($user) {
        fs_ensure_delivery_columns();
        $key = 'PUB' . (int)$user['id'];
        try {
            $a = db()->prepare('SELECT label, full_name, address_line1, address_line2, city, state, pincode, phone, is_default FROM user_addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC');
            $a->execute([$id]);
            $addresses = $a->fetchAll();
        } catch (Throwable $e) { /* the table is created the first time a customer saves an address */ }

        $all = db()->prepare('SELECT order_id, status, total, items, created_at, delivery_date FROM orders WHERE hotel_id = ? ORDER BY created_at DESC');
        $all->execute([$key]);
        $every = $all->fetchAll();
        $totalOrders = count($every);
        $stats = ['orders' => $totalOrders, 'delivered' => 0, 'spent' => 0.0, 'open' => 0, 'openValue' => 0.0, 'cancelled' => 0, 'first' => null, 'last' => null];
        foreach ($every as $r) {
            $st = (string)$r['status'];
            if ($st === 'delivered') { $stats['delivered']++; $stats['spent'] += (float)$r['total']; }
            elseif ($st === 'cancelled' || $st === 'failed') $stats['cancelled']++;
            else { $stats['open']++; $stats['openValue'] += (float)$r['total']; }
            $stats['last'] = $stats['last'] ?? $r['created_at'];
            $stats['first'] = $r['created_at'];
            if ($st === 'cancelled' || $st === 'failed') continue;
            foreach ((json_decode((string)$r['items'], true) ?: []) as $it) {
                $nm = trim((string)($it['name'] ?? '')); if ($nm === '') continue;
                $u = (string)($it['unit'] ?? '');
                $top[$nm]['qty'] = ($top[$nm]['qty'] ?? 0) + (float)($it['qty'] ?? 0);
                $top[$nm]['unit'] = $u;
                $top[$nm]['times'] = ($top[$nm]['times'] ?? 0) + 1;
            }
        }
        uasort($top, fn($x, $y) => $y['times'] <=> $x['times'] ?: $y['qty'] <=> $x['qty']);
        $top = array_slice($top, 0, 5, true);

        $notes = fs_customer_notes((int)$user['id']);
        $p = db()->prepare('SELECT * FROM orders WHERE hotel_id = ? ORDER BY created_at DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
        $p->execute([$key]);
        $orders = $p->fetchAll();
        foreach ($orders as $o) { if ($o['status'] === 'delivered') $refundsBy[$o['order_id']] = fs_order_refunds((string)$o['order_id']); }

        if ((string)$user['phone'] !== '') {
            $g = db()->prepare("SELECT order_id, status, total, created_at FROM orders WHERE contact = ? AND hotel_id LIKE 'GUEST%' ORDER BY created_at DESC LIMIT 10");
            $g->execute([$user['phone']]);
            $guestOrders = $g->fetchAll();
        }
    }
} catch (Throwable $e) {
    error_log('[FreshSupply] customer page failed: ' . $e->getMessage());
    $dbError = true;
}
$pages = max(1, (int)ceil($totalOrders / $per));
$name  = $user ? trim((string)$user['name']) : '';
$ini   = $user ? mb_strtoupper(mb_substr($name ?: '?', 0, 1)) : '?';
$on    = $user && (int)$user['is_active'] === 1;
$ver   = $user && (int)$user['email_verified'] === 1;
$digits = $user ? preg_replace('/\D+/', '', (string)$user['phone']) : '';
$wa = $digits !== '' ? 'https://wa.me/' . (strlen($digits) === 10 ? '91' . $digits : $digits) : '';
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>FreshSupply Admin: <?= $user ? $h($name) : 'Customer' ?></title>
  <?= fs_brand_icons() ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/admin-app.css">
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
<style>
.app-content{max-width:960px;margin:0 auto}
.cd-back{display:inline-flex;align-items:center;min-height:40px;margin:0 0 6px;font-weight:700;font-size:14px;color:var(--fs-leaf);text-decoration:none}
.cd-head{display:flex;gap:12px;align-items:flex-start}
.cd-av{flex:0 0 52px;width:52px;height:52px;border-radius:50%;display:grid;place-items:center;font-size:20px;font-weight:800;background:var(--fs-leaf-tint);color:var(--fs-leaf)}
.cd-head.is-off .cd-av{background:var(--fs-danger-bg);color:var(--fs-danger)}
.cd-id{flex:1;min-width:0}
.cd-name{margin:0;font-size:19px;line-height:1.25;font-weight:800;color:var(--fs-ink);overflow-wrap:anywhere}
.cd-pills{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}
.pill{display:inline-block;padding:2px 9px;border-radius:var(--fs-r-pill);font-size:11px;font-weight:800;border:1px solid currentColor;white-space:nowrap}
.pill.ok{color:var(--st-confirmed-fg);background:var(--st-confirmed-bg)}
.pill.off{color:var(--st-failed-fg);background:var(--st-failed-bg)}
.pill.wait{color:var(--st-pending-fg);background:var(--st-pending-bg)}
.cd-rows{margin:14px 0 0;display:grid;gap:0}
.cd-row{display:flex;gap:10px;justify-content:space-between;align-items:baseline;padding:9px 0;border-top:1px solid var(--fs-line);font-size:14px}
.cd-row dt{margin:0;flex:0 0 auto;font-weight:600;color:var(--fs-ink-3);font-size:13px}
.cd-row dd{margin:0;min-width:0;text-align:right;font-weight:600;color:var(--fs-ink);overflow-wrap:anywhere}
.cd-row a{color:var(--fs-leaf);text-decoration:none;font-weight:700}
.cd-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
.cd-actions a,.cd-actions button{flex:1 1 130px;display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:0 14px;font-size:14px;font-weight:700;text-decoration:none;border-radius:var(--fs-r-pill)}
.cd-actions form{display:contents}
.cd-stats{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
.cd-stat{padding:12px;border:1px solid var(--fs-line);border-radius:var(--fs-r-card);background:var(--fs-surface-2)}
.cd-stat b{display:block;font-size:19px;line-height:1.15;font-weight:800;color:var(--fs-ink)}
.cd-stat span{display:block;margin-top:3px;font-size:12px;color:var(--fs-ink-3)}
.cd-addr{list-style:none;margin:10px 0 0;padding:0;display:grid;gap:8px}
.cd-addr li{padding:10px 12px;border:1px solid var(--fs-line);border-radius:12px;font-size:13.5px;line-height:1.45;color:var(--fs-ink-2);overflow-wrap:anywhere}
.cd-addr li b{color:var(--fs-ink)}
.cd-top{list-style:none;margin:10px 0 0;padding:0;display:flex;flex-wrap:wrap;gap:6px}
.cd-top li{padding:5px 11px;border-radius:var(--fs-r-pill);background:var(--fs-leaf-tint);color:var(--fs-leaf);font-size:12.5px;font-weight:700}
.cd-orders{list-style:none;margin:10px 0 0;padding:0;display:grid;gap:10px}
.cd-o{padding:12px;border:1px solid var(--fs-line);border-radius:var(--fs-r-card);background:var(--fs-surface)}
.cd-o-top{display:flex;justify-content:space-between;gap:8px;align-items:center;flex-wrap:wrap}
.cd-o-id{font-weight:800;font-size:14px;color:var(--fs-ink)}
.cd-o-meta{margin-top:4px;font-size:12.5px;color:var(--fs-ink-3)}
.cd-o-items{margin-top:6px;font-size:13px;line-height:1.45;color:var(--fs-ink-2);overflow-wrap:anywhere}
.cd-o-bot{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:8px;flex-wrap:wrap}
.cd-o-total{font-weight:800;color:var(--fs-ink)}
.cd-o-pay{font-size:12.5px;color:var(--fs-ink-2)}
.cd-o a.inv{font-size:13px;font-weight:700;color:var(--fs-leaf);text-decoration:none;min-height:36px;display:inline-flex;align-items:center}
.st{display:inline-block;padding:2px 10px;border-radius:var(--fs-r-pill);font-size:11.5px;font-weight:800}
.st-pending{color:var(--st-pending-fg);background:var(--st-pending-bg)}
.st-confirmed{color:var(--st-confirmed-fg);background:var(--st-confirmed-bg)}
.st-out{color:var(--st-out-fg);background:var(--st-out-bg)}
.st-delivered{color:var(--st-delivered-fg);background:var(--st-delivered-bg)}
.st-failed{color:var(--st-failed-fg);background:var(--st-failed-bg)}
.cd-empty{padding:18px 4px;color:var(--fs-ink-3);font-size:14px}
.cd-pager{display:flex;justify-content:center;align-items:center;gap:14px;margin:14px 0 2px;font-size:14px;color:var(--fs-ink-2)}
.cd-pager a{font-weight:700;color:var(--fs-leaf);text-decoration:none;padding:8px 12px}
.cd-note{padding:10px 12px;border:1px solid var(--fs-line);border-radius:12px;background:var(--fs-surface-2);font-size:14px;line-height:1.45;color:var(--fs-ink);overflow-wrap:anywhere;white-space:pre-wrap}
.cd-note-meta{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:6px;font-size:12px;color:var(--fs-ink-3);white-space:normal}
.cd-note-meta button{min-height:36px;padding:0 10px;border:0;background:none;color:var(--fs-danger);font:inherit;font-weight:700;cursor:pointer}
.cd-notes{list-style:none;margin:12px 0 0;padding:0;display:grid;gap:10px}
.cd-noteform textarea{width:100%;min-height:84px;padding:10px 12px;border:1.5px solid var(--fs-line-strong);border-radius:12px;font:inherit;font-size:16px;background:var(--fs-surface);color:var(--fs-ink);resize:vertical}
.cd-noteform button{margin-top:8px}
.cd-refund{margin-top:8px;border-top:1px dashed var(--fs-line);padding-top:6px}
.cd-refund summary{cursor:pointer;min-height:38px;display:flex;align-items:center;font-size:13px;font-weight:700;color:var(--fs-ink-2)}
.cd-refund-form{display:grid;gap:8px;padding:6px 0 4px}
.cd-refund-form label{font-size:12px;font-weight:700;color:var(--fs-ink-3)}
.cd-refund-form input,.cd-refund-form select{width:100%;min-height:44px;padding:0 12px;border:1.5px solid var(--fs-line-strong);border-radius:10px;font:inherit;font-size:16px;background:var(--fs-surface);color:var(--fs-ink)}
.cd-refund-form .msg{font-size:13px;font-weight:700}
.cd-refund-list{margin:4px 0 0;padding:0;list-style:none;font-size:13px;color:var(--fs-ink-2);display:grid;gap:4px}
.cd-refund-list a{color:var(--fs-leaf);font-weight:700;text-decoration:none}
.cd-guest summary{cursor:pointer;min-height:40px;display:flex;align-items:center;font-weight:700;font-size:14px;color:var(--fs-ink-2)}
.cd-guest a{color:var(--fs-leaf);font-weight:700;text-decoration:none}
@media (min-width:768px){.cd-stats{grid-template-columns:repeat(4,minmax(0,1fr))}.cd-av{flex-basis:60px;width:60px;height:60px}.cd-name{font-size:22px}}
</style></head><body>
<?php adminThemeInit(); ?>
<?php adminChrome('customers', 'Customer', $admin, true, null); ?>
<div class="app-content">
<a class="cd-back" href="customers.php">&larr; All customers</a>
<?php if ($flash): ?><div class="app-alert app-alert-<?= $flash[0] === 'ok' ? 'success' : 'error' ?>" role="<?= $flash[0] === 'ok' ? 'status' : 'alert' ?>"><?= $h($flash[1]) ?></div><?php endif; ?>
<?php if ($dbError): ?><div class="app-alert app-alert-error" role="alert">This customer could not be loaded. Please try again.</div>
<?php elseif (!$user): ?><div class="card"><div class="cd-empty">That customer was not found.</div></div>
<?php else: ?>

<div class="card">
  <div class="cd-head<?= $on ? '' : ' is-off' ?>">
    <div class="cd-av" aria-hidden="true"><?= $h($ini) ?></div>
    <div class="cd-id">
      <h1 class="cd-name"><?= $h($name ?: 'Customer') ?></h1>
      <div class="cd-pills">
        <?php if (!$on): ?><span class="pill off">Switched off</span><?php elseif (!$ver): ?><span class="pill wait">Email not verified</span><?php else: ?><span class="pill ok">Active</span><?php endif; ?>
        <?php if ($ver && $on): ?><span class="pill ok">Email verified</span><?php endif; ?>
      </div>
    </div>
  </div>
  <dl class="cd-rows">
    <div class="cd-row"><dt>Email</dt><dd><a href="mailto:<?= $h($user['email']) ?>"><?= $h($user['email']) ?></a></dd></div>
    <div class="cd-row"><dt>Phone</dt><dd><?= $user['phone'] !== '' ? '<a href="tel:' . $h($user['phone']) . '">' . $h($user['phone']) . '</a>' : 'Not given' ?></dd></div>
    <div class="cd-row"><dt>Joined</dt><dd><?= $h($when($user['created_at'])) ?></dd></div>
    <div class="cd-row"><dt>Customer ID</dt><dd>PUB<?= (int)$user['id'] ?></dd></div>
  </dl>
  <div class="cd-actions">
    <?php if ($wa !== ''): ?><a class="btn-outline" href="<?= $h($wa) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>
    <?php if ($user['phone'] !== ''): ?><a class="btn-outline" href="tel:<?= $h($user['phone']) ?>">Call</a><?php endif; ?>
    <form method="post" action="customer.php?id=<?= (int)$user['id'] ?>" data-msg="<?= $h($on
        ? 'Switch off ' . $name . '? They will be signed out and cannot sign in until you switch them back on. Their orders are kept.'
        : 'Switch ' . $name . ' back on? They will be able to sign in again.') ?>" onsubmit="return confirm(this.dataset.msg)">
      <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
      <input type="hidden" name="to" value="<?= $on ? 'off' : 'on' ?>">
      <button type="submit" class="<?= $on ? 'btn-outline' : 'btn-green' ?>"><?= $on ? 'Switch off' : 'Switch on' ?></button>
    </form>
  </div>
</div>

<div class="card">
  <h2>Orders at a glance</h2>
  <div class="cd-stats">
    <div class="cd-stat"><b><?= (int)$stats['orders'] ?></b><span>Orders placed</span></div>
    <div class="cd-stat"><b>&#8377;<?= $h(fs_money($stats['spent'])) ?></b><span>Spent on <?= (int)$stats['delivered'] ?> delivered</span></div>
    <div class="cd-stat"><b>&#8377;<?= $h(fs_money($stats['delivered'] ? $stats['spent'] / $stats['delivered'] : 0)) ?></b><span>Average delivered order</span></div>
    <div class="cd-stat"><b><?= (int)$stats['open'] ?></b><span>Open now<?= $stats['open'] ? ' (&#8377;' . $h(fs_money($stats['openValue'])) . ')' : '' ?></span></div>
  </div>
  <dl class="cd-rows">
    <div class="cd-row"><dt>First order</dt><dd><?= $stats['first'] ? $h($when($stats['first'])) : 'None yet' ?></dd></div>
    <div class="cd-row"><dt>Last order</dt><dd><?= $stats['last'] ? $h($when($stats['last'])) : 'None yet' ?></dd></div>
    <div class="cd-row"><dt>Cancelled or failed</dt><dd><?= (int)$stats['cancelled'] ?></dd></div>
  </dl>
  <?php if ($top): ?>
  <h3 style="font-size:13px;margin:14px 0 0;color:var(--fs-ink-3);font-weight:700">Most ordered</h3>
  <ul class="cd-top"><?php foreach ($top as $nm => $t): ?><li><?= $h($nm) ?> &times;<?= (int)$t['times'] ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
</div>

<div class="card" id="notes">
  <h2>Notes <span style="font-weight:600;color:var(--fs-ink-3);font-size:14px;">(<?= count($notes) ?>, only staff see these)</span></h2>
  <form method="post" action="customer.php?id=<?= (int)$user['id'] ?>" class="cd-noteform">
    <input type="hidden" name="id" value="<?= (int)$user['id'] ?>"><input type="hidden" name="do" value="note_add">
    <label for="cdNote" class="visually-hidden" style="position:absolute;left:-9999px">Add a note</label>
    <textarea id="cdNote" name="note" maxlength="1000" placeholder="For example: gate code 4321, call before delivery, prefers small onions"></textarea>
    <button type="submit" class="btn-green">Save note</button>
  </form>
  <?php if ($notes): ?><ul class="cd-notes">
    <?php foreach ($notes as $n): ?>
    <li><div class="cd-note"><?= $h($n['note']) ?></div>
      <div class="cd-note-meta"><span><?= $h($n['admin_name']) ?> &middot; <?= $h($when($n['created_at'])) ?></span>
        <form method="post" action="customer.php?id=<?= (int)$user['id'] ?>" onsubmit="return confirm('Delete this note?')"><input type="hidden" name="id" value="<?= (int)$user['id'] ?>"><input type="hidden" name="do" value="note_delete"><input type="hidden" name="note_id" value="<?= (int)$n['id'] ?>"><button type="submit">Delete</button></form></div></li>
    <?php endforeach; ?>
  </ul><?php endif; ?>
</div>

<div class="card">
  <h2>Saved addresses <span style="font-weight:600;color:var(--fs-ink-3);font-size:14px;">(<?= count($addresses) ?>)</span></h2>
  <?php if (!$addresses): ?><div class="cd-empty">No saved addresses. Their orders still carry the address they typed.</div>
  <?php else: ?><ul class="cd-addr">
    <?php foreach ($addresses as $a): ?>
    <li><b><?= $h($a['label'] ?: 'Address') ?></b><?= (int)$a['is_default'] === 1 ? ' <span class="pill ok">Default</span>' : '' ?><br>
      <?= $h(trim(implode(', ', array_filter([$a['address_line1'], $a['address_line2'], $a['city'], $a['state']])) . ($a['pincode'] ? ' - ' . $a['pincode'] : ''))) ?>
      <?php if (!empty($a['phone'])): ?><br>Phone: <?= $h($a['phone']) ?><?php endif; ?></li>
    <?php endforeach; ?>
  </ul><?php endif; ?>
</div>

<div class="card">
  <h2>Orders <span style="font-weight:600;color:var(--fs-ink-3);font-size:14px;">(<?= (int)$totalOrders ?>)</span></h2>
  <?php if (!$orders): ?><div class="cd-empty">This customer has not placed an order yet.</div>
  <?php else: ?><ul class="cd-orders">
    <?php foreach ($orders as $o):
        $st = (string)$o['status'];
        $paid = fs_order_paid($o);
        $payLine = $st === 'delivered'
            ? ($paid['mode'] !== '' ? 'Paid by ' . strtolower(fs_pay_mode_label($paid['mode'])) . ($paid['ref'] !== '' ? ', ref ' . $paid['ref'] : '') : 'Delivered')
            : (($st === 'cancelled' || $st === 'failed') ? '' : 'Pay on delivery');
        $lines = [];
        foreach ((json_decode((string)$o['items'], true) ?: []) as $it) {
            $q = fsQtyText($it['qty'] ?? 0, (string)($it['unit'] ?? ''));
            $lines[] = trim(($it['name'] ?? '') . ' ' . $q);
        }
        $itemsText = $lines ? implode(', ', $lines) : (string)($o['items_text'] ?? '');
    ?>
    <li class="cd-o">
      <div class="cd-o-top"><span class="cd-o-id"><?= $h($o['order_id']) ?></span><span class="st st-<?= $h($statusClass[$st] ?? 'pending') ?>"><?= $h($statusText[$st] ?? ucfirst($st)) ?></span></div>
      <div class="cd-o-meta">Placed <?= $h($when($o['created_at'])) ?><?= !empty($o['delivery_date']) ? ' &middot; for ' . $h(date('j M', strtotime($o['delivery_date']))) : '' ?></div>
      <?php if ($itemsText !== ''): ?><div class="cd-o-items"><?= $h($itemsText) ?></div><?php endif; ?>
      <div class="cd-o-bot">
        <span><span class="cd-o-total">&#8377;<?= $h(fs_money($o['total'])) ?></span><?php if ($payLine !== ''): ?> <span class="cd-o-pay">&middot; <?= $h($payLine) ?></span><?php endif; ?></span>
        <?php if ($st === 'delivered'): ?><a class="inv" href="../invoice.php?order=<?= rawurlencode($o['order_id']) ?>" download>Download invoice</a><?php endif; ?>
      </div>
      <?php if ($st === 'delivered'):
          $rf = $refundsBy[$o['order_id']] ?? []; $refunded = 0.0; foreach ($rf as $x) $refunded += (float)$x['amount'];
          $left = round((float)$o['total'] - $refunded, 2);
      ?>
      <details class="cd-refund">
        <summary>Refund<?= $refunded > 0 ? ' (&#8377;' . $h(fs_money($refunded)) . ' given back)' : '' ?></summary>
        <?php if ($rf): ?><ul class="cd-refund-list"><?php foreach ($rf as $x): ?>
          <li><a href="../credit-note.php?id=<?= $h($x['credit_no']) ?>" download><?= $h($x['credit_no']) ?></a> &middot; &#8377;<?= $h(fs_money($x['amount'])) ?> by <?= $h(strtolower(FS_REFUND_METHODS[$x['method']] ?? $x['method'])) ?> &middot; <?= $h($x['reason']) ?></li>
        <?php endforeach; ?></ul><?php endif; ?>
        <?php if ($left > 0): ?>
        <div class="cd-refund-form" data-order="<?= $h($o['order_id']) ?>">
          <label>Amount (up to &#8377;<?= $h(fs_money($left)) ?>)<input type="number" inputmode="decimal" min="1" max="<?= $h($left) ?>" step="0.01" data-f="amount" value="<?= $h($left) ?>"></label>
          <label>Why<select data-f="reason"><?php foreach (FS_REFUND_REASONS as $rs): ?><option><?= $h($rs) ?></option><?php endforeach; ?></select></label>
          <label>Given back by<select data-f="method"><?php foreach (FS_REFUND_METHODS as $k => $lbl): ?><option value="<?= $h($k) ?>"><?= $h($lbl) ?></option><?php endforeach; ?></select></label>
          <label>UPI reference (optional)<input type="text" maxlength="60" data-f="ref" autocomplete="off"></label>
          <button type="button" class="btn-green" data-refund-go>Give refund and make credit note</button>
          <div class="msg" role="status"></div>
        </div>
        <?php else: ?><div class="cd-o-meta">Fully refunded.</div><?php endif; ?>
      </details>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($pages > 1): ?>
  <div class="cd-pager">
    <?php if ($page > 1): ?><a href="customer.php?id=<?= (int)$user['id'] ?><?= $page - 1 > 1 ? '&amp;page=' . ($page - 1) : '' ?>">&larr; Newer</a><?php endif; ?>
    <span>Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a href="customer.php?id=<?= (int)$user['id'] ?>&amp;page=<?= $page + 1 ?>">Older &rarr;</a><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>

  <?php if ($guestOrders): ?>
  <details class="cd-guest" style="margin-top:12px">
    <summary><?= count($guestOrders) ?> guest order<?= count($guestOrders) === 1 ? '' : 's' ?> used this phone number</summary>
    <ul class="cd-orders">
      <?php foreach ($guestOrders as $g): $gs = (string)$g['status']; ?>
      <li class="cd-o"><div class="cd-o-top"><span class="cd-o-id"><?= $h($g['order_id']) ?></span><span class="st st-<?= $h($statusClass[$gs] ?? 'pending') ?>"><?= $h($statusText[$gs] ?? ucfirst($gs)) ?></span></div>
        <div class="cd-o-meta">Placed <?= $h($when($g['created_at'])) ?> &middot; &#8377;<?= $h(fs_money($g['total'])) ?></div></li>
      <?php endforeach; ?>
    </ul>
  </details>
  <?php endif; ?>
</div>
<?php endif; ?>
</div>
<script>
document.querySelectorAll('[data-refund-go]').forEach(function (btn) {
  btn.addEventListener('click', async function () {
    var box = btn.closest('.cd-refund-form'), msg = box.querySelector('.msg'), f = function (k) { return box.querySelector('[data-f="' + k + '"]').value; };
    var amount = parseFloat(f('amount'));
    if (!(amount > 0)) { msg.style.color = 'var(--fs-danger)'; msg.textContent = 'Enter the amount.'; return; }
    if (!confirm('Give back \u20B9' + amount.toFixed(2) + ' for ' + box.dataset.order + '? This makes a credit note and cannot be undone.')) return;
    btn.disabled = true; msg.style.color = 'var(--fs-ink-2)'; msg.textContent = 'Saving...';
    try {
      var r = await fetch('../api/admin-orders.php?action=refund', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ order_id: box.dataset.order, amount: amount, reason: f('reason'), method: f('method'), ref: f('ref') }) });
      var d = await r.json();
      if (d.success) { msg.style.color = 'var(--fs-leaf)'; msg.textContent = 'Done. Credit note ' + d.credit_no + '.'; setTimeout(function () { location.reload(); }, 900); }
      else { msg.style.color = 'var(--fs-danger)'; msg.textContent = d.message || 'Could not save.'; btn.disabled = false; }
    } catch (e) { msg.style.color = 'var(--fs-danger)'; msg.textContent = 'Network problem. Try again.'; btn.disabled = false; }
  });
});
</script>
<?php adminThemeScript(); ?>
</body></html>
