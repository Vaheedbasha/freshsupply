<?php
/**
 * FreshSupply — footer.php
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';

$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$publicUser  = currentPublicUser();
$anyUser     = $publicUser;

// The Offers tab shows a small dot while an offer is live; the Orders tab opens My Orders, or Track order for a guest
if (!isset($hasOffers)) { // the header already worked it out on most pages
    $hasOffers = false;
    try { require_once BASEPATH . '/includes/offers.php'; $hasOffers = count(fs_active_offers(1)) > 0; } catch (Throwable $e) {}
}
$ordersHref = $publicUser ? 'my-account.php#acc-orders' : 'track-order.php'; // members see their orders inside My Account
$inOrders   = in_array($currentPage, ['track-order', 'order-success'], true);
?>

<!-- ── Mobile Bottom Navigation ── -->
<nav class="bottom-nav" id="bottomNav">

  <!-- Shop -->
  <a href="index.php"
     class="bottom-nav-item <?= $currentPage === 'index' ? 'active' : '' ?>"
     <?= $currentPage === 'index' ? 'aria-current="page"' : '' ?>
     aria-label="Shop vegetables">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="1.8"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
      <polyline points="9 22 9 12 15 12 15 22"/>
    </svg>
    <span>Shop</span>
  </a>

  <!-- Offers -->
  <a href="offers.php"
     class="bottom-nav-item <?= $currentPage === 'offers' ? 'active' : '' ?>"
     style="position:relative;"
     <?= $currentPage === 'offers' ? 'aria-current="page"' : '' ?>
     aria-label="<?= $hasOffers ? 'Offers, new offers today' : 'Offers' ?>">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="1.8"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/>
      <circle cx="7.5" cy="7.5" r="1.2" fill="currentColor" stroke="none"/>
    </svg>
    <span>Offers</span>
    <?php if ($hasOffers): ?><i class="bottom-nav-dot" aria-hidden="true"></i><?php endif; ?>
  </a>

  <!-- Orders -->
  <a href="<?= $ordersHref ?>" data-nav="orders"
     class="bottom-nav-item <?= $inOrders ? 'active' : '' ?>"
     <?= $inOrders ? 'aria-current="page"' : '' ?>
     aria-label="<?= $publicUser ? 'My orders' : 'Track an order' ?>">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="1.8"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M9 3h6a1 1 0 0 1 1 1v1H8V4a1 1 0 0 1 1-1z"/>
      <path d="M8 5H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/>
      <path d="M8 12h8M8 16h5"/>
    </svg>
    <span>Orders</span>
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
  <?php $inAccount = in_array($currentPage, ['my-account', 'customer-support', 'about', 'faq', 'privacy-policy', 'terms', 'refund-policy'], true); ?>
  <a href="my-account.php" data-nav="account"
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
<?php if ($publicUser && $currentPage === 'my-account'): ?>
<script>
// My Orders is a page inside My Account (#acc-orders): light up Orders instead of Account while it is open
(function () {
  function sync() {
    var onOrders = location.hash === '#acc-orders';
    var o = document.querySelectorAll('[data-nav="orders"]'), a = document.querySelector('.bottom-nav [data-nav="account"]');
    for (var i = 0; i < o.length; i++) {
      o[i].classList.toggle('active', onOrders);
      if (onOrders) o[i].setAttribute('aria-current', 'page'); else o[i].removeAttribute('aria-current');
    }
    if (a) a.classList.toggle('active', !onOrders);
  }
  var orig = window.accNav;
  if (typeof orig === 'function') window.accNav = function () { var r = orig.apply(this, arguments); sync(); return r; };
  window.addEventListener('hashchange', function () {
    if (typeof orig === 'function') { if (location.hash === '#acc-orders') orig('orders'); else if (location.hash === '') orig('hub'); }
    sync();
  });
  sync();
})();
</script>
<?php endif; ?>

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