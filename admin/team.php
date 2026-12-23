<?php
/**
 * FreshSupply Admin: Team.
 * Three roles: Admin (everything), Order manager and Delivery person. A role ticks its usual access; more can be
 * ticked for one person. New and reset passwords are temporary: the person sets their own at the next sign-in.
 * Admins only. Your own account is changed under "My account", not here.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/audit.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('owner');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

require_once BASEPATH . '/includes/admin_recovery.php';
fs_ensure_admin_roles();
$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

/** The ticks on this page. "Vegetables" stands for both prices and stock. */
const TEAM_TICKS = [
    'orders'    => ['Orders', 'See, confirm and change orders, take phone orders'],
    'delivery'  => ['Deliveries', 'Route list: call, map, deliver'],
    'refunds'   => ['Refunds', 'Give money back on a delivered order'],
    'veg'       => ['Vegetables', 'Prices, stock, photos and shop order'],
    'customers' => ['Customers', 'Customer details, switch accounts off'],
    'offers'    => ['Offers and messages', 'Banners, coupons, messages'],
    'reports'   => ['Sales and money', 'Reports and totals'],
    'settings'  => ['Shop settings', 'Fees, times, areas, open or closed'],
];

/** Ticks to access keys. Refunds are given from an order, so they need Orders or Customers. */
function teamAreas(array $ticks): array {
    $ticks = array_map('strval', $ticks);
    if (in_array('veg', $ticks, true)) array_push($ticks, 'prices', 'stock');
    $areas = array_values(array_intersect(array_keys(FS_ACCESS), $ticks));
    if (in_array('refunds', $areas, true) && !array_intersect(['orders', 'customers'], $areas)) array_unshift($areas, 'orders');
    return $areas;
}
/** What is stored: the role, and the person's own list only when it differs from the role's usual one. */
function teamStore(string $role, array $areas): array {
    if ($role === 'full_admin') return ['full_admin', null];
    $usual = FS_ROLES[$role][2];
    return [$role, (!array_diff($areas, $usual) && !array_diff($usual, $areas)) ? null : implode(',', $areas)];
}
/** Role and access as posted, or an error sentence. */
function teamRead(array $post, bool $creating): array {
    $role  = (string)($post['role'] ?? '');
    $areas = teamAreas((array)($post['access'] ?? []));
    if (!isset(FS_ROLES[$role])) $role = in_array('orders', $areas, true) ? 'order_manager' : 'delivery';
    elseif ($creating && !isset($post['access']) && $role !== 'full_admin') $areas = FS_ROLES[$role][2];
    if ($role === 'full_admin') $areas = array_keys(FS_ACCESS);
    if (!$areas) return [null, null, 'Tick at least one thing, or switch the person off instead.'];
    return [$role, $areas, null];
}
/** "Orders, Deliveries" for a person's access. */
function teamWords(array $areas): string {
    $words = [];
    foreach (TEAM_TICKS as $key => [$name]) {
        if ($key === 'veg' ? (bool)array_intersect(['prices', 'stock'], $areas) : in_array($key, $areas, true)) $words[] = $name;
    }
    return implode(', ', $words);
}
/** How many other admins can still sign in. */
function teamOtherAdmins(int $id): int {
    $q = db()->prepare("SELECT COUNT(*) FROM admins WHERE role = 'full_admin' AND is_active = 1 AND id <> ?");
    $q->execute([$id]);
    return (int)$q->fetchColumn();
}

// The security token is checked for every POST in bootstrap.php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string)($_POST['do'] ?? '');
    $flash = ['err', 'That did not work. Please try again.'];
    try {
        if ($do === 'create') {
            $user = trim((string)($_POST['username'] ?? ''));
            $pass = (string)($_POST['password'] ?? '');
            [$role, $areas, $problem] = teamRead($_POST, true);
            if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $user)) $flash = ['err', 'The username needs 3 to 30 letters, numbers, dots or dashes.'];
            elseif ($problem) $flash = ['err', $problem];
            elseif (strlen($pass) < FS_ADMIN_MIN_PASSWORD) $flash = ['err', 'The password needs at least ' . FS_ADMIN_MIN_PASSWORD . ' characters.'];
            else {
                $dup = db()->prepare('SELECT COUNT(*) FROM admins WHERE username = ?'); $dup->execute([$user]);
                if ((int)$dup->fetchColumn() > 0) $flash = ['err', 'That username is already used.'];
                else {
                    [$role, $own] = teamStore($role, $areas);
                    db()->prepare('INSERT INTO admins (username, password_hash, role, access, is_active, must_change) VALUES (?, ?, ?, ?, 1, 1)')->execute([$user, password_hash($pass, PASSWORD_DEFAULT), $role, $own]);
                    fs_audit('staff.create', $user, 'New sign-in: ' . FS_ROLES[$role][0] . ' (' . teamWords($areas) . ').');
                    $_SESSION['team_new'] = ['user' => $user, 'pass' => $pass];
                    $flash = ['ok', $user . ' is added.'];
                }
            }
        } elseif (in_array($do, ['off', 'on', 'password', 'access'], true)) {
            $id = (int)($_POST['id'] ?? 0);
            $t = db()->prepare('SELECT id, username, role, is_active FROM admins WHERE id = ?'); $t->execute([$id]);
            $row = $t->fetch();
            if (!$row) $flash = ['err', 'That person is no longer on the list.'];
            elseif ($id === (int)$admin['id']) $flash = ['err', 'You cannot change your own account here. Use My account.'];
            elseif ($do === 'access') {
                [$role, $areas, $problem] = teamRead($_POST, false);
                if ($problem) $flash = ['err', $problem];
                elseif ($row['role'] === 'full_admin' && $role !== 'full_admin' && !teamOtherAdmins($id)) $flash = ['err', 'At least one Admin must stay.'];
                else {
                    [$role, $own] = teamStore($role, $areas);
                    db()->prepare('UPDATE admins SET role = ?, access = ? WHERE id = ?')->execute([$role, $own, $id]);
                    fs_audit('staff.access', $row['username'], 'Now ' . FS_ROLES[$role][0] . ' (' . teamWords($areas) . ').');
                    $flash = ['ok', 'Saved for ' . $row['username'] . '. It applies from their next tap.'];
                }
            } elseif ($do === 'password') {
                $pass = (string)($_POST['password'] ?? '');
                if (strlen($pass) < FS_ADMIN_MIN_PASSWORD) $flash = ['err', 'The password needs at least ' . FS_ADMIN_MIN_PASSWORD . ' characters.'];
                else {
                    db()->prepare('UPDATE admins SET password_hash = ?, must_change = 1 WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
                    fs_admin_forget_all($id);
                    fs_audit('staff.password', $row['username'], 'Password reset by an admin.');
                    $_SESSION['team_new'] = ['user' => $row['username'], 'pass' => $pass];
                    $flash = ['ok', 'New password saved for ' . $row['username'] . '.'];
                }
            } elseif ($do === 'off' && $row['role'] === 'full_admin' && !teamOtherAdmins($id)) {
                $flash = ['err', 'At least one Admin must stay.'];
            } else {
                db()->prepare('UPDATE admins SET is_active = ? WHERE id = ?')->execute([$do === 'on' ? 1 : 0, $id]);
                if ($do === 'off') fs_admin_forget_all($id);
                fs_audit($do === 'on' ? 'staff.on' : 'staff.off', $row['username'], $do === 'on' ? 'Switched on.' : 'Switched off. Signed out at once.');
                $flash = ['ok', $row['username'] . ($do === 'on' ? ' is switched on.' : ' is switched off and signed out.')];
            }
        }
    } catch (Throwable $e) {
        error_log('[FreshSupply] team change failed: ' . $e->getMessage());
    }
    $_SESSION['team_flash'] = $flash;
    header('Location: team.php');
    exit;
}
$flash = $_SESSION['team_flash'] ?? null; unset($_SESSION['team_flash']);
$new   = $_SESSION['team_new'] ?? null; unset($_SESSION['team_new']);   // the password is shown this one time

$people = [];
try { $people = db()->query("SELECT id, username, role, access, is_active, must_change FROM admins ORDER BY is_active DESC, FIELD(role,'full_admin','order_manager','delivery'), username")->fetchAll(); }
catch (Throwable $e) { error_log('[FreshSupply] team list failed: ' . $e->getMessage()); }

/** Role cards, then the ticks. */
function teamRoleFields(string $role, array $areas, string $id): void {
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    echo '<fieldset class="tm-roles"><legend>Role</legend>';
    foreach (FS_ROLES as $key => [$name, $what, $usual]) {
        echo '<label class="tm-rolecard"><input type="radio" name="role" value="' . $h($key) . '" data-usual="' . $h(implode(',', $usual)) . '"' . ($key === $role ? ' checked' : '') . '>'
           . '<span><b>' . $h($name) . '</b><small>' . $h($what) . '</small></span></label>';
    }
    echo '</fieldset><p class="tm-all"' . ($role === 'full_admin' ? '' : ' hidden') . '>An Admin can do everything.</p>';
    echo '<fieldset class="tm-can"' . ($role === 'full_admin' ? ' hidden disabled' : '') . '><legend>Can do</legend><div class="tm-boxes">';
    foreach (TEAM_TICKS as $key => [$name, $what]) {
        $on = $key === 'veg' ? (bool)array_intersect(['prices', 'stock'], $areas) : in_array($key, $areas, true);
        echo '<label class="tm-box" for="' . $h($id . $key) . '"><input type="checkbox" id="' . $h($id . $key) . '" name="access[]" value="' . $h($key) . '"' . ($on ? ' checked' : '') . '>'
           . '<span><b>' . $h($name) . '</b><small>' . $h($what) . '</small></span></label>';
    }
    echo '</div></fieldset>';
}
/** A password box with a button that makes one up. */
function teamPasswordField(string $id, string $label): void {
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    echo '<div class="tm-pw"><label for="' . $h($id) . '">' . $h($label) . '</label>'
       . '<div class="tm-pwrow"><input type="password" id="' . $h($id) . '" name="password" required minlength="' . FS_ADMIN_MIN_PASSWORD . '" autocomplete="new-password" placeholder="Type one, or press Generate">'
       . '<button type="button" class="btn-outline" data-generate="' . $h($id) . '">Generate</button></div>'
       . '<small>At least ' . FS_ADMIN_MIN_PASSWORD . ' characters. They set their own when they first sign in.</small></div>';
}
?><?php adminHead('Team'); ?>
<?php adminThemeInit(); ?>
<?php adminChrome('team', 'Team', $admin, null); ?>
<div class="app-content tm">
  <?php adminHelp('team'); ?>
  <?php if ($flash): ?><div class="app-alert app-alert-<?= $flash[0] === 'ok' ? 'success' : 'error' ?>" role="<?= $flash[0] === 'ok' ? 'status' : 'alert' ?>"><?= $h($flash[1]) ?></div><?php endif; ?>

  <?php if ($new): ?>
  <div class="card tm-new">
    <h2>Give these to <?= $h($new['user']) ?></h2>
    <dl><dt>Username</dt><dd><?= $h($new['user']) ?></dd><dt>Password</dt><dd><?= $h($new['pass']) ?></dd></dl>
    <p>Shown only this once. They choose their own password at the first sign-in.</p>
    <button type="button" class="btn-green" data-copy="<?= $h("FreshSupply admin\n" . fs_site_url() . "/admin/\nUsername: " . $new['user'] . "\nPassword: " . $new['pass']) ?>">Copy to send</button>
  </div>
  <?php endif; ?>

  <details class="card tm-add">
    <summary class="btn-green">Add a person</summary>
    <form method="post" class="tm-form" autocomplete="off">
      <input type="hidden" name="do" value="create">
      <label class="tm-user">Username<input type="text" name="username" required minlength="3" maxlength="30" autocapitalize="none" autocomplete="off" placeholder="e.g. ravi"></label>
      <?php teamRoleFields('delivery', FS_ROLES['delivery'][2], 'new-'); ?>
      <?php teamPasswordField('new-pass', 'Password'); ?>
      <button type="submit" class="btn-green">Add person</button>
    </form>
  </details>

  <ul class="tm-list">
    <?php foreach ($people as $p):
        $on = (int)$p['is_active'] === 1; $isMe = (int)$p['id'] === (int)$admin['id']; $boss = $p['role'] === 'full_admin';
        $has = $boss ? array_keys(FS_ACCESS) : ($p['access'] !== null ? explode(',', (string)$p['access']) : (FS_ROLES[$p['role']][2] ?? []));
        $name = (string)$p['username']; $pid = (int)$p['id']; ?>
    <li class="tm-p<?= $on ? '' : ' is-off' ?>">
      <div class="tm-top">
        <span class="tm-avatar" aria-hidden="true"><?= $h(mb_strtoupper(mb_substr($name, 0, 1))) ?></span>
        <span class="tm-who"><b><?= $h($name) ?><?= $isMe ? ' (you)' : '' ?></b><small><?= $boss ? 'Can do everything' : $h(teamWords($has)) ?></small>
          <?php if (!$on): ?><small class="tm-flag">Switched off</small><?php elseif ((int)$p['must_change']): ?><small class="tm-flag">Has not set their own password yet</small><?php endif; ?></span>
        <span class="tm-role"><?= $h(fs_access_name($has, (string)$p['role'])) ?></span>
      </div>
      <?php if (!$isMe): ?>
      <details class="tm-edit">
        <summary>Change</summary>
        <form method="post" class="tm-form">
          <input type="hidden" name="do" value="access"><input type="hidden" name="id" value="<?= $pid ?>">
          <?php teamRoleFields((string)$p['role'], $has, 'p' . $pid . '-'); ?>
          <button type="submit" class="btn-green">Save role and access</button>
        </form>
        <form method="post" class="tm-form tm-sep" autocomplete="off" data-confirm="<?= $h('Reset the password of ' . $name . '?') ?>" data-confirm-text="The old password stops working and they are signed out." data-confirm-ok="Reset">
          <input type="hidden" name="do" value="password"><input type="hidden" name="id" value="<?= $pid ?>">
          <?php teamPasswordField('p' . $pid . '-pass', 'Reset password'); ?>
          <button type="submit" class="btn-outline">Reset password</button>
        </form>
        <form method="post" class="tm-sep" data-confirm="<?= $h(($on ? 'Switch off ' : 'Switch on ') . $name . '?') ?>" data-confirm-text="<?= $on ? 'They are signed out at once.' : 'They can sign in again.' ?>" data-confirm-ok="<?= $on ? 'Switch off' : 'Switch on' ?>"<?= $on ? ' data-confirm-danger' : '' ?>>
          <input type="hidden" name="do" value="<?= $on ? 'off' : 'on' ?>"><input type="hidden" name="id" value="<?= $pid ?>">
          <button type="submit" class="<?= $on ? 'btn-outline tm-off' : 'btn-green' ?>"><?= $on ? 'Switch off this sign-in' : 'Switch on' ?></button>
        </form>
      </details>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
</div>
<script>
(function () {
  // Choosing a role ticks its usual access; an Admin needs no ticks.
  document.addEventListener('change', function (e) {
    var r = e.target;
    if (r.name !== 'role') return;
    var form = r.form, boss = r.value === 'full_admin', can = form.querySelector('.tm-can'), usual = r.dataset.usual.split(',');
    can.hidden = can.disabled = boss;
    form.querySelector('.tm-all').hidden = !boss;
    can.querySelectorAll('input').forEach(function (b) { b.checked = usual.indexOf(b.value) !== -1; });
  });
  // A made-up password that is easy to read out: no letters or numbers that look alike.
  function makePassword() {
    var abc = 'abcdefghjkmnpqrstuvwxyz23456789', n = new Uint32Array(12), out = '';
    crypto.getRandomValues(n);
    for (var i = 0; i < 12; i++) out += (i && i % 4 === 0 ? '-' : '') + abc[n[i] % abc.length];
    return out;
  }
  document.addEventListener('click', function (e) {
    var g = e.target.closest('[data-generate]');
    if (g) {
      var box = document.getElementById(g.dataset.generate);
      box.value = makePassword();
      box.dispatchEvent(new Event('input', { bubbles: true }));
      if (window.adminShowPassword) window.adminShowPassword(box, true);
      return;
    }
    var c = e.target.closest('[data-copy]');
    if (c && navigator.clipboard) navigator.clipboard.writeText(c.dataset.copy).then(function () { adminToast('Copied'); }, function () { adminToast('Could not copy. Write it down.', 'bad'); });
  });
})();
</script>
<?php adminThemeScript(); ?>
</body></html>
