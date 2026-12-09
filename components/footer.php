<?php
/**
 * FreshSupply — footer.php
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';

$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$publicUser  = currentPublicUser();
$anyUser     = $publicUser;
?>

<!-- ── Mobile Bottom Navigation ── -->
<nav class="bottom-nav" id="bottomNav">

  <!-- Order -->
  <a href="index.php"
     class="bottom-nav-item <?= $currentPage === 'index' ? 'active' : '' ?>"
     <?= $currentPage === 'index' ? 'aria-current="page"' : '' ?>
     aria-label="Order vegetables">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="1.8"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
      <polyline points="9 22 9 12 15 12 15 22"/>
    </svg>
    <span>Order</span>
  </a>

  <!-- Cart -->
  <a href="cart.php"
     class="bottom-nav-item <?= $currentPage === 'cart' ? 'active' : '' ?>"
     style="position:relative;"
     <?= $currentPage === 'cart' ? 'aria-current="page"' : '' ?>
     aria-label="View cart">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="1.8"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <circle cx="9" cy="21" r="1"/>
      <circle cx="20" cy="21" r="1"/>
      <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
    </svg>
    <span>Cart</span>
    <span class="bottom-nav-badge hidden" id="navCartBadge" aria-hidden="true">0</span>
  </a>

  <?php if ($publicUser): ?>
  <!-- Account (logged-in users): Orders + Profile + Addresses -->
  <a href="my-account.php"
     class="bottom-nav-item <?= $currentPage === 'my-account' ? 'active' : '' ?>"
     <?= $currentPage === 'my-account' ? 'aria-current="page"' : '' ?>
     aria-label="My Account - orders, profile, and saved addresses">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="1.8"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
      <circle cx="12" cy="7" r="4"/>
    </svg>
    <span>Account</span>
  </a>
  <?php else: ?>
  <!-- Call supplier (shown for guests) -->
  <a href="tel:+<?= fs_phone_e164(SUPPLIER_PHONE) ?>"
     class="bottom-nav-item"
     aria-label="Call supplier at <?= htmlspecialchars(SUPPLIER_PHONE) ?>">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="1.8"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.4A2 2 0 0 1 3.6 1.22h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 8.8a16 16 0 0 0 6.29 6.29l.95-.95a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7a2 2 0 0 1 1.72 2.03z"/>
    </svg>
    <span>Call</span>
  </a>
  <?php endif; ?>

  <?php if (!$publicUser): ?>
  <!-- Guest: Login -->
  <a href="login.php"
     class="bottom-nav-item <?= $currentPage === 'login' ? 'active' : '' ?>"
     <?= $currentPage === 'login' ? 'aria-current="page"' : '' ?>
     aria-label="Login or sign up">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="1.8"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>
      <polyline points="10 17 15 12 10 7"/>
      <line x1="15" y1="12" x2="3" y2="12"/>
    </svg>
    <span>Login</span>
  </a>
  <?php endif; ?>

</nav>

<!-- Back to top -->
<button class="back-to-top" id="backToTop"
        onclick="window.scrollTo({top:0,behavior:'smooth'})"
        aria-label="Back to top of page">
  <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
       stroke="currentColor" stroke-width="2.5"
       stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M18 15l-6-6-6 6"/>
  </svg>
</button>