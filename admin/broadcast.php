<?php
/**
 * FreshSupply Admin: Messages.
 * 1. WhatsApp: write a message once (offers, a holiday closure), and WhatsApp opens for each customer with their
 *    name filled in, ready for a person to press send. There is no SMS and no WhatsApp API, by design.
 * 2. Saved messages: keep the ones you use again.
 * 3. Announcement bar on the shop and cart pages, and a notification to everyone who turned notifications on.
 * Full admin only.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/announce.php';
require_once BASEPATH . '/includes/audit.php';
require_once BASEPATH . '/includes/push.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('offers');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$flash = function (string $k, string $m): void { $_SESSION['bc_flash'] = [$k, $m]; };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string)($_POST['do'] ?? '');
    try {
        if ($do === 'save_template') {
            $name = trim(preg_replace('/\s+/u', ' ', (string)($_POST['name'] ?? '')));
            $body = trim(str_replace("\r\n", "\n", (string)($_POST['body'] ?? '')));
            if (mb_strlen($name) < 2 || mb_strlen($name) > 60) $flash('err', 'Give the message a name of 2 to 60 letters.');
            elseif ($body === '' || mb_strlen($body) > 1000) $flash('err', 'Write the message (up to 1000 letters).');
            elseif (fs_ensure_saved_messages()) {
                db()->prepare('INSERT INTO saved_messages (name, body) VALUES (?, ?)')->execute([$name, $body]);
                fs_audit('broadcast.save', $name, 'Saved a message.');
                $flash('ok', 'Saved. Pick it from the list next time.');
            }
        } elseif ($do === 'delete_template') {
            if (fs_ensure_saved_messages()) {
                $id = (int)($_POST['id'] ?? 0);
                $t = db()->prepare('SELECT name FROM saved_messages WHERE id = ?'); $t->execute([$id]);
                $nm = (string)$t->fetchColumn();
                db()->prepare('DELETE FROM saved_messages WHERE id = ?')->execute([$id]);
                fs_audit('broadcast.delete', $nm, 'Deleted a saved message.');
                $flash('ok', 'Deleted.');
            }
        } elseif ($do === 'announce') {
            $text = trim(str_replace("\r\n", "\n", (string)($_POST['text'] ?? '')));
            $ends = trim((string)($_POST['ends'] ?? ''));
            if (mb_strlen($text) > 240) { $flash('err', 'Keep the announcement under 240 letters.'); }
            elseif ($ends !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ends)) { $flash('err', 'The last day is not a valid date.'); }
            else {
                $st = db()->prepare('INSERT INTO admin_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?');
                $st->execute(['store_announcement', $text, $text]);
                $st->execute(['store_announcement_ends', $ends, $ends]);
                fs_audit('broadcast.announce', 'Announcement', $text === '' ? 'Removed the announcement.' : 'Set: ' . mb_substr($text, 0, 120));
                $flash('ok', $text === '' ? 'The announcement is removed.' : 'The announcement is on the shop and cart pages now.');
            }
        } elseif ($do === 'push') {
            $title = trim((string)($_POST['title'] ?? ''));
            $body  = trim((string)($_POST['body'] ?? ''));
            if (mb_strlen($title) < 2 || mb_strlen($title) > 60 || $body === '' || mb_strlen($body) > 180) $flash('err', 'Write a title (up to 60 letters) and a message (up to 180).');
            else {
                @set_time_limit(120);
                [$sent, $failed] = fs_push_notify(['title' => $title, 'body' => $body, 'url' => 'index.php', 'tag' => 'announce-' . date('YmdHi'), 'kind' => 'announce']);
                fs_audit('broadcast.push', $title, 'Notification sent to ' . $sent . ' phone' . ($sent === 1 ? '' : 's') . ($failed ? ', ' . $failed . ' could not be reached' : '') . '.');
                $flash('ok', 'Sent to ' . $sent . ' phone' . ($sent === 1 ? '' : 's') . ($failed ? ' (' . $failed . ' could not be reached)' : '') . '.');
            }
        }
    } catch (Throwable $e) {
        error_log('[FreshSupply] messages failed: ' . $e->getMessage());
        $flash('err', 'That did not work. Please try again.');
    }
    header('Location: broadcast.php');
    exit;
}
$note = $_SESSION['bc_flash'] ?? null; unset($_SESSION['bc_flash']);

$aud = in_array($_GET['aud'] ?? '', ['recent', 'lapsed'], true) ? (string)$_GET['aud'] : 'all';
$customers = []; $templates = []; $subs = 0; $dbError = false;
try {
    $where = "u.is_active = 1 AND u.phone <> ''";
    $sql = "SELECT u.id, u.name, u.phone, MAX(o.created_at) AS last_order
            FROM public_users u LEFT JOIN orders o ON o.hotel_id = CONCAT('PUB', u.id) AND o.status NOT IN ('cancelled','failed')
            WHERE $where GROUP BY u.id, u.name, u.phone";
    if ($aud === 'recent') $sql .= ' HAVING last_order >= NOW() - INTERVAL 30 DAY';
    if ($aud === 'lapsed') $sql .= ' HAVING last_order IS NULL OR last_order < NOW() - INTERVAL 30 DAY';
    $sql .= ' ORDER BY u.name LIMIT 500';
    foreach (db()->query($sql)->fetchAll() as $c) {
        $e164 = fs_phone_e164((string)$c['phone']);
        if ($e164 !== '') $customers[] = ['name' => trim((string)$c['name']), 'phone' => $e164];
    }
    if (fs_ensure_saved_messages()) $templates = db()->query('SELECT id, name, body FROM saved_messages ORDER BY name')->fetchAll();
    if (fs_ensure_push()) $subs = (int)db()->query('SELECT COUNT(*) FROM push_subscriptions')->fetchColumn();
} catch (Throwable $e) {
    error_log('[FreshSupply] messages page failed: ' . $e->getMessage());
    $dbError = true;
}
$shop = defined('APP_NAME') ? APP_NAME : 'FreshSupply';
$annText = (string)getStoreSetting('store_announcement', ''); $annEnds = (string)getStoreSetting('store_announcement_ends', '');
$starters = fs_message_starters();
$offersText = fs_offers_as_text();
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>FreshSupply Admin: Messages</title>
  <?= fs_brand_icons() ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/admin-app.css">
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
<style>
.app-content{max-width:760px;margin:0 auto}
.bc-help{margin:0 0 12px;font-size:14px;line-height:1.5;color:var(--fs-ink-2)}
.bc-form{display:grid;gap:10px}
.bc-form label{display:grid;gap:4px;font-size:12px;font-weight:700;color:var(--fs-ink-3)}
.bc-form input,.bc-form select,.bc-form textarea{width:100%;min-height:46px;padding:10px 12px;border:1.5px solid var(--fs-line-strong);border-radius:12px;font:inherit;font-size:16px;background:var(--fs-surface);color:var(--fs-ink)}
.bc-form textarea{min-height:130px;resize:vertical;line-height:1.45}
.bc-row{display:flex;gap:8px;flex-wrap:wrap}
.bc-row>*{flex:1 1 150px}
.bc-chip{display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:0 14px;border-radius:var(--fs-r-pill);border:1px solid var(--fs-line-strong);background:var(--fs-surface);color:var(--fs-ink-2);font:inherit;font-size:13px;font-weight:700;cursor:pointer;text-decoration:none}
.bc-chip.on{background:var(--fs-leaf);border-color:var(--fs-leaf);color:var(--fs-on-leaf)}
.bc-aud{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px}
.bc-prev{white-space:pre-wrap;padding:12px 14px;border-radius:14px;background:#E7FFDB;color:#10260F;font-size:14px;line-height:1.45;overflow-wrap:anywhere;border:1px solid #BFE5AE}
.bc-list{list-style:none;margin:10px 0 0;padding:0;display:grid;gap:8px}
.bc-c{display:flex;align-items:center;gap:10px;padding:10px 12px;border:1px solid var(--fs-line);border-radius:14px;background:var(--fs-surface)}
.bc-c.is-sent{opacity:.55}
.bc-c .who{flex:1;min-width:0;font-weight:700;font-size:14px;color:var(--fs-ink);overflow-wrap:anywhere}
.bc-c .who small{display:block;font-weight:500;color:var(--fs-ink-3);font-size:12px}
.bc-send{flex:none;min-height:44px;padding:0 16px;border-radius:12px;background:#1FA855;color:#fff;font-weight:800;font-size:14px;text-decoration:none;display:inline-flex;align-items:center}
.bc-tpl{display:flex;align-items:center;gap:8px;padding:10px 12px;border:1px solid var(--fs-line);border-radius:14px;background:var(--fs-surface)}
.bc-tpl b{flex:1;min-width:0;overflow-wrap:anywhere;font-size:14px}
.bc-tpl button{min-height:40px;padding:0 12px;border-radius:10px;font:inherit;font-weight:700;cursor:pointer}
.bc-count{font-size:13px;color:var(--fs-ink-3);font-weight:600}
</style></head><body>
<?php adminThemeInit(); ?>
<?php adminChrome('broadcast', 'Messages', $admin, null); ?>
<div class="app-content">
  <?php adminHelp('broadcast'); ?>
  <?php if ($note): ?><div class="app-alert app-alert-<?= $note[0] === 'ok' ? 'success' : 'error' ?>" role="<?= $note[0] === 'ok' ? 'status' : 'alert' ?>"><?= $h($note[1]) ?></div><?php endif; ?>
  <?php if ($dbError): ?><div class="app-alert app-alert-error" role="alert">Some of this page could not be loaded. Please try again.</div><?php endif; ?>

  <div class="card">
    <h2>WhatsApp offers and notices</h2>
    <p class="bc-help">Write the message once. For each customer, tap <b>WhatsApp</b>: it opens with their name filled in, and you press send. Nothing is sent by the site itself.</p>
    <div class="bc-form">
      <label>Start from
        <select id="bcStart"><option value="">Write my own</option>
          <?php foreach ($starters as $k => $v): ?><option value="s<?= $h(array_search($k, array_keys($starters))) ?>"><?= $h($k) ?></option><?php endforeach; ?>
          <?php foreach ($templates as $t): ?><option value="t<?= (int)$t['id'] ?>">Saved: <?= $h($t['name']) ?></option><?php endforeach; ?>
        </select></label>
      <label>Message <textarea id="bcBody" maxlength="1000" placeholder="Hi {name}, ..."></textarea></label>
      <div class="bc-row">
        <button type="button" class="bc-chip" data-ins="{name}">Insert customer name</button>
        <button type="button" class="bc-chip" data-ins="{offers}">Insert today's offers</button>
        <button type="button" class="bc-chip" data-ins="{shop}">Insert shop name</button>
      </div>
      <div class="bc-prev" id="bcPrev" aria-live="polite">Your message appears here, as the first customer will see it.</div>
    </div>
    <form method="post" class="bc-form" style="margin-top:12px" id="bcSave">
      <input type="hidden" name="do" value="save_template"><input type="hidden" name="body" id="bcSaveBody">
      <div class="bc-row"><input type="text" name="name" maxlength="60" placeholder="Name to save it as, e.g. Diwali closure" aria-label="Name to save this message as" required><button type="submit" class="btn-outline" style="min-height:46px">Save this message</button></div>
    </form>
  </div>

  <div class="card">
    <h2>Who to send to <span class="bc-count">(<?= count($customers) ?>)</span></h2>
    <nav class="bc-aud" aria-label="Audience">
      <a class="bc-chip<?= $aud === 'all' ? ' on' : '' ?>" href="broadcast.php">Everyone with a phone</a>
      <a class="bc-chip<?= $aud === 'recent' ? ' on' : '' ?>" href="broadcast.php?aud=recent">Ordered in the last 30 days</a>
      <a class="bc-chip<?= $aud === 'lapsed' ? ' on' : '' ?>" href="broadcast.php?aud=lapsed">Not ordered for 30 days</a>
    </nav>
    <?php if (!$customers): ?><p class="bc-help">No customers with a phone number here yet.</p><?php else: ?>
    <ul class="bc-list" id="bcList">
      <?php foreach ($customers as $i => $c): ?>
      <li class="bc-c" data-i="<?= $i ?>"><span class="who"><?= $h($c['name'] ?: 'Customer') ?><small>+<?= $h($c['phone']) ?></small></span><a class="bc-send" href="#" data-send>WhatsApp</a></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>Announcement on the shop</h2>
    <p class="bc-help">A short bar customers see on the shop and cart pages, for example a holiday closure. They can close it. Leave it empty to remove it.</p>
    <form method="post" class="bc-form">
      <input type="hidden" name="do" value="announce">
      <label>Announcement<textarea name="text" maxlength="240" style="min-height:90px" placeholder="We are closed on 14 Nov for Diwali. Orders open again on 15 Nov."><?= $h($annText) ?></textarea></label>
      <label>Hide it after this day (optional)<input type="date" name="ends" value="<?= $h($annEnds) ?>"></label>
      <button type="submit" class="btn-green" style="min-height:46px">Save announcement</button>
    </form>
  </div>

  <div class="card">
    <h2>Notification to phones <span class="bc-count">(<?= (int)$subs ?> turned on)</span></h2>
    <p class="bc-help">Goes to everyone who allowed notifications. Phones play their own notification sound. Use it for real news, not every day.</p>
    <form method="post" class="bc-form" onsubmit="return confirm('Send this notification to everyone who turned notifications on?')">
      <input type="hidden" name="do" value="push">
      <label>Title<input type="text" name="title" maxlength="60" required placeholder="Fresh stock today"></label>
      <label>Message<input type="text" name="body" maxlength="180" required placeholder="Sweet corn and green peas are in. Order before 11 AM."></label>
      <button type="submit" class="btn-green" style="min-height:46px"<?= $subs ? '' : ' disabled' ?>>Send notification</button>
    </form>
  </div>

  <?php if ($templates): ?>
  <div class="card">
    <h2>Saved messages</h2>
    <ul class="bc-list">
      <?php foreach ($templates as $t): ?>
      <li class="bc-tpl"><b><?= $h($t['name']) ?></b>
        <form method="post" onsubmit="return confirm('Delete this saved message?')"><input type="hidden" name="do" value="delete_template"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button type="submit" class="btn-outline">Delete</button></form></li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>
</div>
<script>
(function () {
  var customers = <?= json_encode($customers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
  var starters = <?= json_encode(array_values($starters), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
  var saved = <?= json_encode(array_column($templates, 'body', 'id'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
  var shop = <?= json_encode($shop, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var offers = <?= json_encode($offersText, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
  var body = document.getElementById('bcBody'), prev = document.getElementById('bcPrev');
  function fill(text, c) {
    var first = ((c && c.name) || 'there').trim().split(/\s+/)[0] || 'there';
    return text.replace(/\{name\}/g, first).replace(/\{offers\}/g, offers).replace(/\{shop\}/g, shop);
  }
  function refresh() { prev.textContent = body.value.trim() ? fill(body.value, customers[0]) : 'Your message appears here, as the first customer will see it.'; }
  body.addEventListener('input', refresh);
  document.getElementById('bcStart').addEventListener('change', function () {
    var v = this.value; if (!v) return;
    body.value = v.charAt(0) === 's' ? starters[parseInt(v.slice(1), 10)] : (saved[v.slice(1)] || '');
    refresh();
  });
  document.querySelectorAll('[data-ins]').forEach(function (b) {
    b.addEventListener('click', function () {
      var s = body.selectionStart || body.value.length; body.value = body.value.slice(0, s) + b.dataset.ins + body.value.slice(body.selectionEnd || s);
      body.focus(); body.selectionStart = body.selectionEnd = s + b.dataset.ins.length; refresh();
    });
  });
  document.getElementById('bcSave').addEventListener('submit', function (e) {
    if (!body.value.trim()) { e.preventDefault(); body.focus(); return; }
    document.getElementById('bcSaveBody').value = body.value;
  });
  var list = document.getElementById('bcList');
  if (list) list.addEventListener('click', function (e) {
    var a = e.target.closest('[data-send]'); if (!a) return;
    e.preventDefault();
    if (!body.value.trim()) { body.focus(); alert('Write the message first.'); return; }
    var li = a.closest('.bc-c'), c = customers[parseInt(li.dataset.i, 10)];
    window.open('https://wa.me/' + c.phone + '?text=' + encodeURIComponent(fill(body.value, c)), '_blank', 'noopener');
    li.classList.add('is-sent'); a.textContent = 'Opened';
  });
})();
</script>
<?php adminThemeScript(); ?>
</body></html>
