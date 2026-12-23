<?php
/**
 * FreshSupply Admin: Team.
 * Make a sign-in for a delivery person or an order manager, switch one off, or set a new password.
 * Full admin only. Full admin accounts are not changed here (use Two-factor and Forgot password for yours).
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
/** The ticked areas, or the ready-made set for a role when the form sends none. Refunds are given from an order, so they need Orders or Customers. */
function teamAccess(array $post): array {
    $role = (string)($post['role'] ?? '');
    if (!isset($post['access'])) return FS_ACCESS_PRESETS[$role][1] ?? [];
    $areas = array_values(array_intersect(array_keys(FS_ACCESS), array_map('strval', (array)$post['access'])));
    if (in_array('refunds', $areas, true) && !array_intersect(['orders', 'customers'], $areas)) array_unshift($areas, 'orders');
    return $areas;
}
/** How a person's access is stored: the role (kept for older code, never more than they have) and their own list when it differs from it. */
function teamStore(array $areas): array {
    $role = in_array('orders', $areas, true) ? 'order_manager' : 'delivery';
    $usual = FS_ACCESS_PRESETS[$role][1];
    return [$role, (!array_diff($areas, $usual) && !array_diff($usual, $areas)) ? null : implode(',', $areas)];
}
/** The boxes for one person. */
function teamBoxes(array $ticked, string $idPrefix): void {
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    echo '<div class="tm-boxes">';
    foreach (FS_ACCESS as $key => [$name, $what]) {
        echo '<label class="tm-box" for="' . $h($idPrefix . $key) . '"><input type="checkbox" id="' . $h($idPrefix . $key) . '" name="access[]" value="' . $h($key) . '"'
            . (in_array($key, $ticked, true) ? ' checked' : '') . '><span><b>' . $h($name) . '</b><small>' . $h($what) . '</small></span></label>';
    }
    echo '</div>';
}

// The security token is checked for every POST in bootstrap.php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string)($_POST['do'] ?? '');
    $flash = ['err', 'That did not work. Please try again.'];
    try {
        if ($do === 'create') {
            $user = trim((string)($_POST['username'] ?? ''));
            $pass = (string)($_POST['password'] ?? '');
            $areas = teamAccess($_POST);
            if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $user)) $flash = ['err', 'The username needs 3 to 30 letters, numbers, dots or dashes.'];
            elseif (($_POST['role'] ?? '') === 'full_admin' || !$areas) $flash = ['err', 'Tick at least one thing this person may do.'];
            elseif (strlen($pass) < 10) $flash = ['err', 'The password needs at least 10 characters.'];
            else {
                $dup = db()->prepare('SELECT COUNT(*) FROM admins WHERE username = ?'); $dup->execute([$user]);
                if ((int)$dup->fetchColumn() > 0) $flash = ['err', 'That username is already used.'];
                else {
                    [$role, $own] = teamStore($areas);
                    db()->prepare('INSERT INTO admins (username, password_hash, role, access, is_active) VALUES (?, ?, ?, ?, 1)')->execute([$user, password_hash($pass, PASSWORD_DEFAULT), $role, $own]);
                    fs_audit('staff.create', $user, 'New sign-in: ' . fs_access_name($areas) . ' (' . implode(', ', $areas) . ').');
                    $flash = ['ok', $user . ' can now sign in at the admin page.'];
                }
            }
        } elseif (in_array($do, ['off', 'on', 'password', 'access'], true)) {
            $id = (int)($_POST['id'] ?? 0);
            $t = db()->prepare('SELECT id, username, role FROM admins WHERE id = ?'); $t->execute([$id]);
            $row = $t->fetch();
            if (!$row || $row['role'] === 'full_admin') $flash = ['err', 'That account cannot be changed here.'];
            elseif ($do === 'access') {
                $areas = teamAccess(['access' => $_POST['access'] ?? []]);
                if (!$areas) $flash = ['err', 'Tick at least one thing, or switch the person off instead.'];
                else {
                    [$role, $own] = teamStore($areas);
                    db()->prepare('UPDATE admins SET role = ?, access = ? WHERE id = ?')->execute([$role, $own, $id]);
                    fs_audit('staff.access', $row['username'], 'Access is now ' . fs_access_name($areas) . ' (' . implode(', ', $areas) . ').');
                    $flash = ['ok', 'Access saved for ' . $row['username'] . '. It applies from their next tap.'];
                }
            }
            elseif ($do === 'password') {
                $pass = (string)($_POST['password'] ?? '');
                if (strlen($pass) < 10) $flash = ['err', 'The password needs at least 10 characters.'];
                else {
                    db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
                    fs_admin_forget_all($id);
                    fs_audit('staff.password', $row['username'], 'Password changed.');
                    $flash = ['ok', 'New password saved for ' . $row['username'] . '.'];
                }
            } else {
                db()->prepare('UPDATE admins SET is_active = ? WHERE id = ?')->execute([$do === 'on' ? 1 : 0, $id]);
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

$people = [];
try { $people = db()->query("SELECT id, username, role, access, is_active, created_at FROM admins ORDER BY FIELD(role,'full_admin','order_manager','delivery'), username")->fetchAll(); }
catch (Throwable $e) { error_log('[FreshSupply] team list failed: ' . $e->getMessage()); }
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>FreshSupply Admin: Team</title>
  <?= fs_brand_icons() ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/admin-app.css">
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
<style>
.app-content{max-width:760px;margin:0 auto}
.tm-intro{margin:0 0 14px;font-size:14px;line-height:1.5;color:var(--fs-ink-2)}
.tm-form{display:grid;gap:10px}
.tm-form label{display:grid;gap:4px;font-size:12px;font-weight:700;color:var(--fs-ink-3)}
.tm-form input,.tm-form select{width:100%;min-height:46px;padding:0 12px;border:1.5px solid var(--fs-line-strong);border-radius:12px;font:inherit;font-size:16px;background:var(--fs-surface);color:var(--fs-ink)}
.tm-list{list-style:none;margin:0;padding:0;display:grid;gap:10px}
.tm-p{padding:12px;border:1px solid var(--fs-line);border-radius:var(--fs-r-card);background:var(--fs-surface)}
.tm-p.is-off{opacity:.65}
.tm-top{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.tm-name{font-weight:800;font-size:15px;color:var(--fs-ink);overflow-wrap:anywhere}
.tm-has{margin-top:4px;font-size:12.5px;line-height:1.4;color:var(--fs-ink-2)}
.tm-can{margin:0;padding:0;border:0;min-width:0}
.tm-can legend{float:none;width:auto;margin:0 0 6px;padding:0;font-size:14px;font-weight:800;color:var(--fs-ink)}
.tm-presets{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px}
.tm-preset{min-height:36px;padding:0 12px;border:1px solid var(--fs-line-strong);border-radius:var(--fs-r-pill);background:var(--fs-surface);color:var(--fs-ink);font:inherit;font-size:12.5px;font-weight:700;cursor:pointer}
.tm-preset.on{background:var(--fs-leaf);border-color:var(--fs-leaf);color:var(--fs-on-leaf)}
.tm-boxes{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:6px}
.tm-form .tm-box,.tm-box{display:flex;gap:10px;align-items:flex-start;padding:8px 10px;border:1px solid var(--fs-line);border-radius:12px;cursor:pointer;font-weight:400}
.tm-box input,.tm-form .tm-box input{width:20px;height:20px;min-height:0;flex:0 0 20px;margin:1px 0 0;accent-color:var(--fs-leaf)}
.tm-box b{display:block;font-size:13.5px;color:var(--fs-ink)}
.tm-box small{display:block;font-size:11.5px;line-height:1.35;color:var(--fs-ink-3)}
.tm-box:has(input:checked){border-color:var(--fs-leaf);background:var(--fs-leaf-tint)}
.tm-edit{margin-top:8px}
.tm-edit summary{cursor:pointer;min-height:36px;display:flex;align-items:center;font-size:13px;font-weight:800;color:var(--fs-leaf)}
.tm-edit button[type=submit]{margin-top:8px;min-height:44px;padding:0 16px}
.tm-role{padding:2px 10px;border-radius:var(--fs-r-pill);font-size:11.5px;font-weight:800;background:var(--fs-leaf-tint);color:var(--fs-leaf)}
.tm-acts{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}
.tm-acts form{display:flex;gap:8px;flex:1 1 220px}
.tm-acts input[type=password]{flex:1;min-width:0;min-height:44px;padding:0 12px;border:1.5px solid var(--fs-line-strong);border-radius:12px;font:inherit;font-size:16px;background:var(--fs-surface);color:var(--fs-ink)}
.tm-acts button{min-height:44px;padding:0 14px;border-radius:12px;font:inherit;font-weight:700;cursor:pointer}
</style></head><body>
<?php adminThemeInit(); ?>
<?php adminChrome('team', 'Team and access', $admin, null); ?>
<div class="app-content">
  <?php adminHelp('team'); ?>
  <?php if ($flash): ?><div class="app-alert app-alert-<?= $flash[0] === 'ok' ? 'success' : 'error' ?>" role="<?= $flash[0] === 'ok' ? 'status' : 'alert' ?>"><?= $h($flash[1]) ?></div><?php endif; ?>

  <div class="card">
    <h2>Add a person</h2>
    <form method="post" class="tm-form" autocomplete="off">
      <input type="hidden" name="do" value="create">
      <label>Username<input type="text" name="username" required minlength="3" maxlength="30" autocapitalize="none" autocomplete="off"></label>
      <label>Password (10 or more characters)<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
      <fieldset class="tm-can"><legend>What can this person do?</legend>
        <div class="tm-presets" role="group" aria-label="Ready-made sets">
          <?php foreach (FS_ACCESS_PRESETS as $key => [$name, $areas]): ?><button type="button" class="tm-preset" data-areas="<?= $h(implode(',', $areas)) ?>"><?= $h($name) ?></button><?php endforeach; ?>
        </div>
        <?php teamBoxes(FS_ACCESS_PRESETS['delivery'][1], 'new-'); ?>
      </fieldset>
      <button type="submit" class="btn-green">Add person</button>
    </form>
    <p class="tm-intro">Team, access and the activity log stay with the owner.</p>
  </div>

  <div class="card">
    <h2>Everyone with a sign-in</h2>
    <ul class="tm-list">
      <?php foreach ($people as $p): $on = (int)$p['is_active'] === 1; $isMe = (int)$p['id'] === (int)$admin['id']; $locked = $p['role'] === 'full_admin';
            $has = $locked ? array_keys(FS_ACCESS) : ($p['access'] !== null ? explode(',', (string)$p['access']) : (FS_ACCESS_PRESETS[$p['role']][1] ?? [])); ?>
      <li class="tm-p<?= $on ? '' : ' is-off' ?>">
        <div class="tm-top"><span class="tm-name"><?= $h($p['username']) ?><?= $isMe ? ' (you)' : '' ?><?= $on ? '' : ' &middot; switched off' ?></span><span class="tm-role"><?= $h(fs_access_name($has, $locked)) ?></span></div>
        <div class="tm-has"><?= $locked ? 'Everything' : $h(implode(', ', array_map(fn($k) => FS_ACCESS[$k][0] ?? $k, $has))) ?></div>
        <?php if (!$locked): ?>
        <details class="tm-edit">
          <summary>Change access</summary>
          <form method="post">
            <input type="hidden" name="do" value="access"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <?php teamBoxes($has, 'p' . (int)$p['id'] . '-'); ?>
            <button type="submit" class="btn-green">Save access</button>
          </form>
        </details>
        <div class="tm-acts">
          <form method="post" onsubmit="return confirm('<?= $on ? 'Switch off ' . $h($p['username']) . '? They are signed out at once.' : 'Switch ' . $h($p['username']) . ' back on?' ?>')">
            <input type="hidden" name="do" value="<?= $on ? 'off' : 'on' ?>"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <button type="submit" class="<?= $on ? 'btn-outline' : 'btn-green' ?>"><?= $on ? 'Switch off' : 'Switch on' ?></button>
          </form>
          <form method="post" autocomplete="off">
            <input type="hidden" name="do" value="password"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <input type="password" name="password" minlength="10" required placeholder="New password" aria-label="New password for <?= $h($p['username']) ?>" autocomplete="new-password">
            <button type="submit" class="btn-outline">Set</button>
          </form>
        </div>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
<script>
// A ready-made set ticks its boxes; changing a box by hand clears the highlight unless it still matches one.
(function () {
  var presets = document.querySelectorAll('.tm-preset'), boxes = document.querySelectorAll('.tm-can input[type=checkbox]');
  function mark() {
    var have = Array.prototype.filter.call(boxes, function (b) { return b.checked; }).map(function (b) { return b.value; }).sort().join(',');
    presets.forEach(function (p) { p.classList.toggle('on', p.dataset.areas.split(',').sort().join(',') === have); });
  }
  presets.forEach(function (p) {
    p.addEventListener('click', function () {
      var want = p.dataset.areas.split(',');
      boxes.forEach(function (b) { b.checked = want.indexOf(b.value) !== -1; });
      mark();
    });
  });
  boxes.forEach(function (b) { b.addEventListener('change', mark); });
  mark();
})();
</script>
<?php adminThemeScript(); ?>
</body></html>
