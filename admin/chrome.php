<?php
/**
 * FreshSupply admin: the shared frame (top bar, side menu, phone tab bar) and the icon set.
 * One place to change, so every admin page stays in step.
 */

/** Small line icons, drawn inline so they follow the text colour in light and dark. */
function adminIcon(string $name, int $size = 20): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
        'orders'    => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12h6M9 16h6"/>',
        'vegetables'=> '<path d="M12 22V12"/><path d="M12 12C12 12 6 9 4 3c4 0 8 3 8 9z"/><path d="M12 12c0 0 6-3 8-9-4 0-8 3-8 9z"/>',
        'settings'  => '<line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/><circle cx="9" cy="6" r="2" fill="currentColor"/><circle cx="15" cy="12" r="2" fill="currentColor"/><circle cx="8" cy="18" r="2" fill="currentColor"/>',
        'security'  => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'logout'    => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/>',
        'store'     => '<path d="M3 9l1.5-5h15L21 9"/><path d="M4 9v11h16V9"/><path d="M9 20v-6h6v6"/>',
        'moon'      => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
        'sun'       => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'menu'      => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'users'     => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6.5 6.5-6.5s6.5 2.9 6.5 6.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8"/><path d="M18 13.8c2.2.8 3.5 2.8 3.5 6.2"/>',
        'user'      => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8"/>',
        'refresh'   => '<path d="M21 12a9 9 0 0 1-15.5 6.2L3 16"/><path d="M3 12a9 9 0 0 1 15.5-6.2L21 8"/><path d="M21 3v5h-5M3 21v-5h5"/>',
        'download'  => '<path d="M12 3v12"/><polyline points="7 11 12 16 17 11"/><path d="M4 20h16"/>',
        'search'    => '<circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'trash'     => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/>',
        'camera'    => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
        'offers'    => '<path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
        'truck'     => '<rect x="1.5" y="6" width="12" height="10" rx="1"/><path d="M13.5 9h4l3 3.5V16h-7"/><circle cx="6" cy="17.5" r="2"/><circle cx="17" cy="17.5" r="2"/>',
        'chart'     => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
        'megaphone' => '<path d="M3 11v3a1 1 0 0 0 1 1h2l8 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M18 9a4 4 0 0 1 0 6"/>',
        'activity'  => '<polyline points="3 12 7 12 10 4 14 20 17 12 21 12"/>',
        'team'      => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c0-3.9 3.1-7 7-7s7 3.1 7 7"/><path d="M19 4l2 2-2 2"/>',
        'inventory' => '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/>',
        'more'      => '<circle cx="5" cy="12" r="1.6" fill="currentColor"/><circle cx="12" cy="12" r="1.6" fill="currentColor"/><circle cx="19" cy="12" r="1.6" fill="currentColor"/>',
        'cart'      => '<circle cx="9" cy="20" r="1.6"/><circle cx="18" cy="20" r="1.6"/><path d="M2 3h3l2.6 12h11.2L21 7H6"/>',
        'inbox'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'phone'     => '<path d="M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2C10.7 21 3 13.300 3 5a2 2 0 0 1 2-2z"/>',
        'alert'     => '<path d="M12 3l10 18H2z"/><line x1="12" y1="10" x2="12" y2="14"/><line x1="12" y1="17.5" x2="12" y2="17.6"/>',
    ];
    $p = $paths[$name] ?? '';
    return '<svg class="ai ai-' . $name . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
}

/**
 * The menu, in the order of a working day, filtered to what the signed-in person may use.
 * Each link: page, name in the menu, icon, group, access needed ('' everyone, 'owner', or a key of FS_ACCESS)
 * and the short name it takes on the phone's bottom bar.
 */
function adminNavItems(): array
{
    $all = [
        ['index',      'Home',                  'dashboard',  'Daily work', '',          'Home'],
        ['orders',     'Orders',                'orders',     'Daily work', 'orders',    'Orders'],
        ['phone-order','Phone order',           'phone',      'Daily work', 'orders',    ''],
        ['delivery',   'Route list',            'truck',      'Daily work', 'delivery',  'Route'],
        ['carts',      'Unfinished carts',      'cart',       'Daily work', 'orders',    ''],
        ['inbox',      'Inbox',                 'inbox',      'Daily work', 'orders',    ''],
        ['vegetables', 'Vegetables',            'vegetables', 'Shop',       'vegetables', 'Vegetables'],
        ['stock',      'Stock',                 'inventory',  'Shop',       'stock',      ''],
        ['offers',     'Offers',                'offers',     'Shop',       'offers',    'Offers'],
        ['broadcast',  'Messages',              'megaphone',  'Shop',       'offers',    ''],
        ['customers',  'Customers',             'users',      'People',     'customers', 'Customers'],
        ['team',       'Team',                  'team',       'People',     'owner',     ''],
        ['reports',    'Reports',               'chart',      'Business',   'reports',   'Reports'],
        ['activity',   'Activity log',          'activity',   'Business',   'owner',     ''],
        ['settings',   'Shop settings',         'settings',   'Business',   'settings',  'Settings'],
        ['security',   'My account',            'security',   'You',        '',          ''],
    ];
    $onlyDelivers = adminAccess() === ['delivery'];
    $items = [];
    foreach ($all as [$key, $label, $icon, $group, $need, $tab]) {
        if (!fs_admin_allowed($need)) continue;
        if ($key === 'index' && $onlyDelivers) continue;   // their home is the route list
        $items[$key] = ['key' => $key, 'href' => $key . '.php', 'label' => $label, 'icon' => $icon, 'group' => $group, 'tabLabel' => $tab,
                        'badge' => $key === 'orders', 'stock' => $key === 'vegetables' && adminCan('stock')];
    }
    return $items;
}

/** The bottom bar: the four places this person goes most. Everything else is under "More". */
function adminTabItems(array $items): array
{
    $tabs = [];
    foreach (['index', 'orders', 'vegetables', 'delivery', 'customers', 'offers', 'reports', 'settings'] as $key) {
        if (isset($items[$key]) && count($tabs) < 4) $tabs[$key] = $items[$key];
    }
    return $tabs;
}

/** One plain sentence at the top of a page: what it is for and what to press. */
function adminHelp(string $key): void
{
    $help = [
        'stock'      => 'Record what you buy, throw away or count. Profit under Reports is worked out from this.',
        'orders'     => 'Confirm new orders. Open one to see it, change it or give a refund.',
        'delivery'   => 'Your stops, area by area. Start a delivery, then mark it delivered.',
        'carts'      => 'Customers who filled a cart but did not order. Send a reminder.',
        'inbox'      => 'Messages from the Customer support form. Answer, then tap Done.',
        'vegetables' => 'Change a price or switch a vegetable off here. Tap its name for the rest.',
        'phone-order'=> 'Take an order for a customer on the phone.',
        'offers'     => 'Make a banner. Customers see it in the shop.',
        'broadcast'  => 'Send one message to many customers.',
        'customers'  => 'Find a customer and open their orders.',
        'team'       => 'Who can sign in, and what each person may do.',
        'reports'    => 'What you sold, and when.',
        'activity'   => 'Who changed what, and when.',
        'settings'   => 'Change how the shop works, then press Save.',
        'security'   => 'Your own password and two-step sign-in.',
    ];
    if (isset($help[$key])) echo '<p class="page-help">' . htmlspecialchars($help[$key], ENT_QUOTES, 'UTF-8') . '</p>';
}

/**
 * The start of every signed-in admin page: the Tabler UI kit (MIT licence, pinned version),
 * then our own skin, then the script that draws our dialogs and messages.
 */
function adminHead(string $title): void
{
    ?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#ffffff">
  <title>FreshSupply Admin: <?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
  <?= fs_brand_icons(true) ?>
  <script>try{if(localStorage.getItem('fs_dark_mode')==='1')document.documentElement.setAttribute('data-bs-theme','dark');}catch(e){}</script>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.8.5/dist/css/tabler.min.css" integrity="sha256-uNj6NW97d4rpywd1zEkzwBWNRWIV/pLHw2cXlAM4MQY=" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
  <script src="<?= htmlspecialchars(assetUrl('assets/js/admin-ui.js', true)) ?>" defer></script>
  <script src="<?= htmlspecialchars(assetUrl('assets/js/admin-push.js', true)) ?>" defer></script>
</head>
<body>
    <?php
}

/**
 * Print the top bar, side menu and phone tab bar.
 *
 * @param string   $active       key of the current page, as in adminNavItems()
 * @param string   $title        page name shown in the top bar
 * @param array    $admin        currentAdmin()
 * @param int|null $pendingCount pending orders to show on the Orders link (counted here when not given)
 */
function adminChrome(string $active, string $title, array $admin, ?int $pendingCount = null): void
{
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $role = fs_access_name(adminAccess(), adminRole());
    $items = adminNavItems();
    $tabItems = adminTabItems($items);
    if ($pendingCount === null && adminCan('orders')) {
        try { $pendingCount = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status='pending'")->fetchColumn(); } catch (Throwable $e) {}
    }
    $stockCount = 0;
    if (adminCan('stock')) { require_once BASEPATH . '/includes/stock.php'; $stockCount = fs_stock_alert_count(); }
    $stockBadge = function (string $cls) use ($stockCount) { return $stockCount > 0 ? '<span class="' . $cls . ' show stock-badge" title="Low or out of stock">' . $stockCount . '</span>' : ''; };
    $badge = function (string $id, string $cls) use ($pendingCount) {
        $show = ($pendingCount !== null && $pendingCount > 0) ? ' show' : '';
        $txt = ($pendingCount !== null && $pendingCount > 0) ? (string)$pendingCount : '';
        return '<span class="' . $cls . $show . '" id="' . $id . '">' . $txt . '</span>';
    };
    ?>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<header class="app-bar">
  <div class="app-bar-left">
    <div class="app-bar-logo" aria-hidden="true"><img src="<?= $h(assetUrl('assets/images/icons/admin-icon-192.png', true)) ?>" alt="" width="28" height="28"></div>
    <div class="app-bar-title"><?= $h($title) ?></div>
  </div>
  <div class="app-bar-actions">
    <a href="../index.php" class="app-bar-btn app-bar-store" target="_blank" rel="noopener" aria-label="View store" title="View store"><?= adminIcon('store', 18) ?><span>View store</span></a>
    <button class="app-bar-btn dark-toggle-btn" id="adminThemeToggle" type="button" onclick="toggleAdminTheme()" aria-label="Switch to dark theme" aria-pressed="false" title="Switch theme">
      <span class="theme-icon-moon"><?= adminIcon('moon', 18) ?></span><span class="theme-icon-sun"><?= adminIcon('sun', 18) ?></span>
    </button>
    <a href="security.php" class="app-bar-me" aria-label="My account" title="My account"><?= $h(mb_strtoupper(mb_substr((string)$admin['username'], 0, 1))) ?></a>
  </div>
</header>

<aside class="sidebar-drawer" id="sidebarDrawer" aria-label="Admin menu">
  <div class="sidebar-header">
    <img src="<?= $h(assetUrl('assets/images/icons/admin-icon-192.png', true)) ?>" alt="" width="32" height="32">
    <div class="sidebar-user-info">
      <div class="sidebar-user-name"><?= $h($admin['username']) ?></div>
      <div class="sidebar-user-role"><?= $h($role) ?></div>
    </div>
    <a href="?logout=1" class="sidebar-logout-btn"><?= adminIcon('logout', 16) ?> Log out</a>
  </div>
  <nav class="sidebar-nav">
    <?php $group = ''; foreach ($items as $it): ?>
    <?php if ($it['group'] !== $group): $group = $it['group']; ?><div class="sidebar-group"><?= $h($group) ?></div><?php endif; ?>
    <a href="<?= $it['href'] ?>" class="sidebar-nav-item<?= $active === $it['key'] ? ' active' : '' ?>"<?= $active === $it['key'] ? ' aria-current="page"' : '' ?>>
      <span class="sidebar-nav-icon"><?= adminIcon($it['icon'], 20) ?></span>
      <span class="sidebar-nav-label"><?= $h($it['label']) ?></span>
      <?= $it['badge'] ? $badge('sidebarPendingBadge', 'sidebar-nav-badge') : '' ?>
      <?= $it['stock'] ? $stockBadge('sidebar-nav-badge') : '' ?>
    </a>
    <?php endforeach; ?>
  </nav>
</aside>

<nav class="tab-bar" aria-label="Admin sections">
  <?php foreach ($tabItems as $it): ?>
  <?php $isCur = $active === $it['key']; ?>
  <a href="<?= $it['href'] ?>" class="tab-item<?= $isCur ? ' active' : '' ?>"<?= $isCur ? ' aria-current="page"' : '' ?>>
    <span class="tab-icon"><?= adminIcon($it['icon'], 22) ?></span>
    <span class="tab-label"><?= $h($it['tabLabel']) ?></span>
    <?= $it['badge'] ? $badge('navPendingBadge', 'tab-badge') : '' ?>
    <?= $it['stock'] ? $stockBadge('tab-badge') : '' ?>
  </a>
  <?php endforeach; ?>
  <button type="button" class="tab-item tab-more<?= isset($tabItems[$active]) ? '' : ' active' ?>" onclick="toggleSidebar()" aria-label="More pages" aria-haspopup="true">
    <span class="tab-icon"><?= adminIcon('more', 22) ?></span>
    <span class="tab-label">More</span>
  </button>
</nav>
<?php /* Alerts: who this is, and the bar that asks for permission (admin-push.js shows it) */ ?>
<script>window.FS_STAFF = <?= json_encode(['id' => (int)($admin['id'] ?? 0), 'kind' => adminCan('orders') ? 'orders' : (adminCan('delivery') ? 'delivery' : '')]) ?>;</script>
<div class="staff-alert-bar" id="staffAlertBar" role="region" aria-label="Alerts" hidden>
  <p id="staffAlertText"></p>
  <button type="button" class="btn-green" data-staff-on>Turn on</button>
  <button type="button" class="btn-outline" data-staff-later>Not now</button>
</div>
    <?php
}

/** Theme script for the admin: runs once the page body exists. adminHead() is followed by this. */
function adminThemeInit(): void
{
    ?>
<script>try{if(localStorage.getItem('fs_dark_mode')==='1')document.body.classList.add('dark-mode');}catch(e){}</script>
    <?php
}

/** Theme button and the menu sheet. Put it once near the end of the page. */
function adminThemeScript(): void
{
    ?>
<script>
function syncAdminThemeButton(){
  var dark=document.body.classList.contains('dark-mode');
  document.documentElement.setAttribute('data-bs-theme',dark?'dark':'light');
  var b=document.getElementById('adminThemeToggle');
  if(b){b.setAttribute('aria-pressed',dark?'true':'false');b.setAttribute('aria-label',dark?'Switch to light theme':'Switch to dark theme');}
  var m=document.querySelector('meta[name="theme-color"]');if(m)m.setAttribute('content',dark?'#182433':'#ffffff');
}
function toggleAdminTheme(){
  document.body.classList.toggle('dark-mode');
  try{localStorage.setItem('fs_dark_mode',document.body.classList.contains('dark-mode')?'1':'0');}catch(e){}
  syncAdminThemeButton();
  if(typeof window.onAdminThemeChange==='function')window.onAdminThemeChange();
}
syncAdminThemeButton();
window.toggleSidebar=function(force){
  var d=document.getElementById('sidebarDrawer'),o=document.getElementById('sidebarOverlay');
  var open=typeof force==='boolean'?force:!d.classList.contains('open');
  d.classList.toggle('open',open);o.classList.toggle('show',open);
  document.body.classList.toggle('ui-locked',open);
};
document.addEventListener('keydown',function(e){if(e.key==='Escape'&&document.querySelector('.sidebar-drawer.open'))window.toggleSidebar(false);});
</script>
    <?php
}
