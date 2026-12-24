<?php
/**
 * FreshSupply — header.php
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';

$currentPage      = basename($_SERVER['PHP_SELF'], '.php');
$pageTitle        = $pageTitle ?? "Today's Order";
$publicUser       = currentPublicUser();
$anyUser          = $publicUser;
$supplierPhone    = SUPPLIER_PHONE;
$supplierWhatsapp = SUPPLIER_WHATSAPP;

// Top menu on larger screens (phones use the bottom bar). The Offers dot shows while an offer is live.
$hasOffers = false;
try { require_once BASEPATH . '/includes/offers.php'; $hasOffers = count(fs_active_offers(1)) > 0; } catch (Throwable $e) {}
$navOrdersHref = $publicUser ? 'my-account.php#acc-orders' : 'track-order.php'; // members see their orders inside My Account
$navItems = [
    ['index.php',        'Shop',                        ['index']],
    ['offers.php',       'Offers',                      ['offers']],
    [$navOrdersHref,     $publicUser ? 'My orders' : 'Track order', ['track-order', 'order-success']],
    ['customer-support.php', 'Help',                    ['customer-support', 'faq', 'about', 'privacy-policy', 'terms', 'refund-policy']],
];
?>
<?php $hasSearch = !empty($headerSearch); $logoSrc = htmlspecialchars(assetUrl('assets/images/brand/logo-full.png', true)); ?>
<header class="app-header<?= $hasSearch ? ' has-search' : ' has-search-wide' ?>">
  <div class="header-inner">
    <!-- On phones the bottom bar already has Order, so the logo is only a link on larger screens -->
    <a href="index.php" class="header-logo d-none d-md-flex" aria-label="FreshSupply Home">
      <img class="brand-wordmark" src="<?= $logoSrc ?>" alt="FreshSupply" width="135" height="34">
    </a>
    <span class="header-logo d-md-none"><img class="brand-wordmark" src="<?= $logoSrc ?>" alt="FreshSupply" width="135" height="34"></span>
    <nav class="header-nav" aria-label="Main menu">
      <?php foreach ($navItems as [$href, $label, $pages]): $on = in_array($currentPage, $pages, true); ?>
      <a href="<?= $href ?>" class="header-nav-link<?= $on ? ' active' : '' ?>"<?= $href === $navOrdersHref ? ' data-nav="orders"' : '' ?><?= $on ? ' aria-current="page"' : '' ?>><?= $label ?><?php if ($href === 'offers.php' && $hasOffers): ?><i class="header-nav-dot" aria-hidden="true"></i><span class="visually-hidden"> (new offers today)</span><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <span class="header-title d-none d-md-block" role="heading" aria-level="1"><?= htmlspecialchars($pageTitle) ?></span>
    <?php if ($hasSearch): ?>
    <div class="header-search veg-search-wrap">
      <svg class="veg-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      <input type="text" class="veg-search-input" id="vegSearch" placeholder="Search vegetables…" oninput="filterVegetables()" aria-label="Search vegetables" autocomplete="off">
    </div>
    <?php else: /* every other page keeps the box on larger screens: Enter shows the results in the shop */ ?>
    <form class="header-search veg-search-wrap d-none d-md-block" action="index.php" method="get" role="search">
      <svg class="veg-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      <input type="search" class="veg-search-input" name="q" maxlength="60" placeholder="Search vegetables…" aria-label="Search vegetables" autocomplete="off" enterkeyhint="search">
    </form>
    <?php endif; ?>
    <div class="header-actions">
      <!-- Contact: one button, two ways to reach the supplier -->
      <?php $hideContactOnPhone = in_array($currentPage, ['about', 'customer-support'], true); /* those pages already have a Call button */ ?>
      <div class="hdr-menu<?= $hideContactOnPhone ? ' d-none d-md-block' : '' ?>" data-menu>
        <button type="button" class="hdr-btn hdr-contact-btn" data-menu-btn aria-haspopup="menu" aria-expanded="false" aria-controls="contactMenu" aria-label="Contact us">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.4A2 2 0 0 1 3.6 1.22h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 8.8a16 16 0 0 0 6.29 6.29l.95-.95a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7a2 2 0 0 1 1.72 2.03z"/></svg>
          <span class="hdr-btn-text d-none d-md-inline" data-no-i18n><?= htmlspecialchars($supplierPhone) ?></span>
          <svg class="hdr-caret d-none d-md-inline" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
        </button>
        <div class="hdr-popover" id="contactMenu" role="menu" aria-label="Contact us" hidden>
          <a class="hdr-opt" role="menuitem" href="tel:+<?= fs_phone_e164($supplierPhone) ?>">
            <span class="hdr-opt-icon hdr-opt-call" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.4A2 2 0 0 1 3.6 1.22h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 8.8a16 16 0 0 0 6.29 6.29l.95-.95a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7a2 2 0 0 1 1.72 2.03z"/></svg></span>
            <span class="hdr-opt-text"><strong>Call</strong><small data-no-i18n><?= htmlspecialchars($supplierPhone) ?></small></span>
          </a>
          <a class="hdr-opt" role="menuitem" href="https://wa.me/<?= fs_phone_e164($supplierWhatsapp) ?>" target="_blank" rel="noopener">
            <span class="hdr-opt-icon hdr-opt-wa" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg></span>
            <span class="hdr-opt-text"><strong>WhatsApp</strong><small>Chat with us</small></span>
          </a>
        </div>
      </div>

      <!-- Language: English, Hindi, Telugu -->
      <div class="hdr-menu" data-menu>
        <button type="button" class="hdr-btn hdr-lang-btn" data-menu-btn aria-haspopup="menu" aria-expanded="false" aria-controls="langMenu" aria-label="Choose language">
          <span class="hdr-btn-text" data-lang-current data-no-i18n>EN</span>
        </button>
        <div class="hdr-popover hdr-lang-pop" id="langMenu" role="menu" aria-label="Choose language" hidden data-no-i18n>
          <button type="button" class="hdr-opt" role="menuitemradio" aria-checked="true" data-lang-option="en" lang="en"><span class="hdr-opt-text"><strong>English</strong></span></button>
          <button type="button" class="hdr-opt" role="menuitemradio" aria-checked="false" data-lang-option="hi" lang="hi"><span class="hdr-opt-text"><strong>हिन्दी</strong><small>Hindi</small></span></button>
          <button type="button" class="hdr-opt" role="menuitemradio" aria-checked="false" data-lang-option="te" lang="te"><span class="hdr-opt-text"><strong>తెలుగు</strong><small>Telugu</small></span></button>
        </div>
      </div>

      <!-- Desktop-Only User Menus -->
      <?php if ($publicUser): ?>
      <div class="header-user-menu d-none d-md-flex">
        <a href="my-account.php" class="header-user-pill <?= $currentPage==='my-account'?'active':'' ?>"
           aria-label="My Account - orders, profile, and saved addresses">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          <?= htmlspecialchars($publicUser['name']) ?>
        </a>
        <a href="#" class="header-logout-btn" onclick="openLogoutModal();return false;" aria-label="Logout">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        </a>
      </div>
      <?php else: ?>
      <a href="login.php" class="header-login-btn d-none d-md-flex" aria-label="Login or Sign Up">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg> Login / Sign Up </a>
      <?php endif; ?>

      <a href="cart.php" class="cart-btn d-none d-md-flex" aria-label="Shopping Cart">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        <span class="cart-badge hidden" id="cartBadge">0</span>
      </a>
    </div>

  </div>
</header>

<div class="app-toast" id="appToast"></div>

<?php if ($anyUser): ?>
<div class="fs-dialog-backdrop" id="logoutBackdrop" onclick="closeLogoutModal()"></div>
<div class="fs-dialog" id="logoutDialog">
  <div class="fs-dialog-icon" style="background:#FEF2F2;">
    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#E53935" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
  </div>
  <h3 class="fs-dialog-title">Logout?</h3>
  <p class="fs-dialog-msg">You're logged in as <strong><?= htmlspecialchars($publicUser['name']??'') ?></strong>. Are you sure?</p>
  <div class="fs-dialog-actions">
    <button class="fs-dialog-btn fs-dialog-cancel" onclick="closeLogoutModal()">Stay Logged In</button>
    <button class="fs-dialog-btn fs-dialog-confirm" id="logoutConfirmBtn" onclick="doLogout()">Yes, Logout</button>
  </div>
</div>
<script>
function openLogoutModal(){document.getElementById('logoutBackdrop').classList.add('visible');document.getElementById('logoutDialog').classList.add('visible');}
function closeLogoutModal(){document.getElementById('logoutBackdrop').classList.remove('visible');document.getElementById('logoutDialog').classList.remove('visible');}
function doLogout(){
  const btn=document.getElementById('logoutConfirmBtn');btn.textContent='Logging out…';btn.disabled=true;
  window.location.href='api/public-auth.php?action=logout';
}
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeLogoutModal();});
</script>
<?php endif; ?>