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
require_once __DIR__ . '/refund-box.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('customers');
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
?><?php adminHead($user ? $name : 'Customer'); ?>
<?php adminThemeInit(); ?>
<?php adminChrome('customers', 'Customer', $admin, null); ?>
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
    <form method="post" action="customer.php?id=<?= (int)$user['id'] ?>" data-confirm="<?= $h(($on ? 'Switch off ' : 'Switch on ') . $name . '?') ?>" data-confirm-text="<?= $on ? 'They will be signed out and cannot sign in until you switch them back on. Their orders are kept.' : 'They will be able to sign in again.' ?>" data-confirm-ok="<?= $on ? 'Switch off' : 'Switch on' ?>"<?= $on ? ' data-confirm-danger' : '' ?>>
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
        <form method="post" action="customer.php?id=<?= (int)$user['id'] ?>" data-confirm="Delete this note?" data-confirm-ok="Delete" data-confirm-danger><input type="hidden" name="id" value="<?= (int)$user['id'] ?>"><input type="hidden" name="do" value="note_delete"><input type="hidden" name="note_id" value="<?= (int)$n['id'] ?>"><button type="submit">Delete</button></form></div></li>
    <?php endforeach; ?>
  </ul><?php endif; ?>
</div>

<div class="card">
  <h2>Saved addresses <span style="font-weight:600;color:var(--fs-ink-3);font-size:14px;">(<?= count($addresses) ?>)</span></h2>
  <?php if (!$addresses): ?><div class="cd-empty">No saved addresses. Their orders still carry the address they typed.</div>
  <?php else: ?><ul class="cd-addr">
    <?php foreach ($addresses as $a): ?>
    <li><b><?= $h($a['label'] ?: 'Address') ?></b><?= (int)$a['is_default'] === 1 ? ' <span class="pill ok">Default</span>' : '' ?><br>
      <?= $h(trim(html_entity_decode(implode(', ', array_filter([$a['address_line1'], $a['address_line2'], $a['city'], $a['state']])), ENT_QUOTES) . ($a['pincode'] ? ' - ' . $a['pincode'] : ''))) ?>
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
        <?php if ($st === 'delivered'): ?><a class="cd-inv" href="../invoice.php?order=<?= rawurlencode($o['order_id']) ?>" download>Download invoice</a><?php endif; ?>
      </div>
      <?php if ($st === 'delivered') adminRefundBox($o, $refundsBy[$o['order_id']] ?? [], adminCan('refunds')); ?>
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
<?php adminRefundScript(); ?>
<?php adminThemeScript(); ?>
</body></html>
