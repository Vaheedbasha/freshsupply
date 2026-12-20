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
requireAdminLogin('full_admin');
if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

fs_ensure_admin_roles();
$admin = currentAdmin();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$roleText = ['delivery' => 'Delivery', 'order_manager' => 'Order manager', 'full_admin' => 'Full admin'];

// The security token is checked for every POST in bootstrap.php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string)($_POST['do'] ?? '');
    $flash = ['err', 'That did not work. Please try again.'];
    try {
        if ($do === 'create') {
            $user = trim((string)($_POST['username'] ?? ''));
            $pass = (string)($_POST['password'] ?? '');
            $role = (string)($_POST['role'] ?? '');
            if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $user)) $flash = ['err', 'The username needs 3 to 30 letters, numbers, dots or dashes.'];
            elseif (!in_array($role, ['delivery', 'order_manager'], true)) $flash = ['err', 'Choose a role.'];
            elseif (strlen($pass) < 10) $flash = ['err', 'The password needs at least 10 characters.'];
            else {
                $dup = db()->prepare('SELECT COUNT(*) FROM admins WHERE username = ?'); $dup->execute([$user]);
                if ((int)$dup->fetchColumn() > 0) $flash = ['err', 'That username is already used.'];
                else {
                    db()->prepare('INSERT INTO admins (username, password_hash, role, is_active) VALUES (?, ?, ?, 1)')->execute([$user, password_hash($pass, PASSWORD_DEFAULT), $role]);
                    fs_audit('staff.create', $user, 'New ' . strtolower($roleText[$role]) . ' sign-in.');
                    $flash = ['ok', $user . ' can now sign in at the admin page.'];
                }
            }
        } elseif (in_array($do, ['off', 'on', 'password'], true)) {
            $id = (int)($_POST['id'] ?? 0);
            $t = db()->prepare('SELECT id, username, role FROM admins WHERE id = ?'); $t->execute([$id]);
            $row = $t->fetch();
            if (!$row || $row['role'] === 'full_admin') $flash = ['err', 'That account cannot be changed here.'];
            elseif ($do === 'password') {
                $pass = (string)($_POST['password'] ?? '');
                if (strlen($pass) < 10) $flash = ['err', 'The password needs at least 10 characters.'];
                else {
                    db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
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
try { $people = db()->query("SELECT id, username, role, is_active, created_at FROM admins ORDER BY FIELD(role,'full_admin','order_manager','delivery'), username")->fetchAll(); }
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
.tm-role{padding:2px 10px;border-radius:var(--fs-r-pill);font-size:11.5px;font-weight:800;background:var(--fs-leaf-tint);color:var(--fs-leaf)}
.tm-acts{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}
.tm-acts form{display:flex;gap:8px;flex:1 1 220px}
.tm-acts input[type=password]{flex:1;min-width:0;min-height:44px;padding:0 12px;border:1.5px solid var(--fs-line-strong);border-radius:12px;font:inherit;font-size:16px;background:var(--fs-surface);color:var(--fs-ink)}
.tm-acts button{min-height:44px;padding:0 14px;border-radius:12px;font:inherit;font-weight:700;cursor:pointer}
</style></head><body>
<?php adminThemeInit(); ?>
<?php adminChrome('team', 'Team', $admin, true, null); ?>
<div class="app-content">
  <?php if ($flash): ?><div class="app-alert app-alert-<?= $flash[0] === 'ok' ? 'success' : 'error' ?>" role="<?= $flash[0] === 'ok' ? 'status' : 'alert' ?>"><?= $h($flash[1]) ?></div><?php endif; ?>

  <div class="card">
    <h2>Add a person</h2>
    <p class="tm-intro">A <b>delivery</b> person sees only the Route list: call, map, start a delivery and confirm it with Cash or UPI. An <b>order manager</b> sees Orders, the Dashboard and the Route list, but not vegetables, customers, reports or settings.</p>
    <form method="post" class="tm-form" autocomplete="off">
      <input type="hidden" name="do" value="create">
      <label>Username<input type="text" name="username" required minlength="3" maxlength="30" autocapitalize="none" autocomplete="off"></label>
      <label>Password (10 or more characters)<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
      <label>Role<select name="role"><option value="delivery">Delivery person</option><option value="order_manager">Order manager</option></select></label>
      <button type="submit" class="btn-green">Add person</button>
    </form>
  </div>

  <div class="card">
    <h2>Everyone with a sign-in</h2>
    <ul class="tm-list">
      <?php foreach ($people as $p): $on = (int)$p['is_active'] === 1; $isMe = (int)$p['id'] === (int)$admin['id']; $locked = $p['role'] === 'full_admin'; ?>
      <li class="tm-p<?= $on ? '' : ' is-off' ?>">
        <div class="tm-top"><span class="tm-name"><?= $h($p['username']) ?><?= $isMe ? ' (you)' : '' ?><?= $on ? '' : ' &middot; switched off' ?></span><span class="tm-role"><?= $h($roleText[$p['role']] ?? $p['role']) ?></span></div>
        <?php if (!$locked): ?>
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
<?php adminThemeScript(); ?>
</body></html>
