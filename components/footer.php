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

  <!-- Account: guests and members; the help and policy pages live inside it -->
  <?php $inAccount = in_array($currentPage, ['my-account', 'track-order', 'customer-support', 'about', 'faq', 'privacy-policy', 'terms', 'refund-policy'], true); ?>
  <a href="my-account.php"
     class="bottom-nav-item <?= $inAccount ? 'active' : '' ?>"
     <?= $currentPage === 'my-account' ? 'aria-current="page"' : '' ?>
     aria-label="Account, help and policies">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="1.8"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
      <circle cx="12" cy="7" r="4"/>
    </svg>
    <span>Account</span>
  </a>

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