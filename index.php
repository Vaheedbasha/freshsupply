<?php
/**
 * FreshSupply — index.php
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/store.php';

$storeOpen  = isStoreOpen();
$openTime   = getStoreOpenTime();
$minOrder   = getMinOrderValue();
$transport  = TRANSPORT_FEE;

$pageTitle   = "Today's Order";
$pageScripts = ['assets/js/app.js'];

ob_start();
?>

<?php if (!$storeOpen): ?>
<!-- Store closed banner -->
<div class="store-banner visible" id="storeBanner">
  <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
       stroke="currentColor" stroke-width="2.2"
       stroke-linecap="round" stroke-linejoin="round">
    <circle cx="12" cy="12" r="10"/>
    <polyline points="12 6 12 12 16 14"/>
  </svg>
  <span>We are currently <strong>closed</strong>.
    We open at <strong><?= htmlspecialchars($openTime) ?></strong>.
    You can browse and add items to cart.
  </span>
</div>
<?php endif; ?>



<!-- Hero: greeting, search and free-delivery progress -->
<section class="fs-hero-wrap">
  <div class="fs-hero-inner">
    <h1 class="fs-hero-title">Fresh vegetables, delivered tomorrow</h1>
    <p class="fs-hero-sub"><?= date('l, d M') ?>. Order today, delivered next day.</p>
    <div class="veg-search-wrap">
      <svg class="veg-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none"
           stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="11" cy="11" r="8"/>
        <line x1="21" y1="21" x2="16.65" y2="16.65"/>
      </svg>
      <input type="text" class="veg-search-input" id="vegSearch"
             placeholder="Search vegetables…" oninput="filterVegetables()"
             aria-label="Search vegetables" autocomplete="off">
    </div>
    <div class="fs-delivery">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 3h15v13H1z"/><path d="M16 8h4l3 3v5h-7"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
      <div class="fs-delivery-body">
        <div id="fsDeliveryText">Free delivery on orders above &#8377;<?= (int)getStoreSetting('free_delivery_threshold', '500') ?></div>
        <div class="fs-delivery-track" aria-hidden="true"><div class="fs-delivery-fill" id="fsDeliveryFill"></div></div>
      </div>
    </div>
  </div>
</section>

<div id="main-content" tabindex="-1">

<!-- Install offer: shown on phones until installed or closed -->
<div class="install-bar d-md-none" id="installBar" hidden>
  <img src="<?= htmlspecialchars(assetUrl('assets/images/icons/icon-192.png', true)) ?>" alt="" width="32" height="32">
  <div class="install-bar-text" aria-live="polite">
    <strong>Get the FreshSupply app</strong>
    <span id="installBarHint">Open it from your home screen</span>
  </div>
  <button type="button" class="install-bar-btn" id="installBarBtn">Install</button>
  <button type="button" class="install-bar-close" id="installBarClose" aria-label="Close install offer">&times;</button>
</div>

<!-- ── MOBILE ─────────────────────────────────────────────── -->
<main class="page-wrapper d-md-none">
  <div class="page-section-title">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
      <div>
        <h2>Vegetables</h2>
        <p>Today's prices</p>
      </div>
      <button class="refresh-prices-btn" id="refreshBtn" onclick="refreshPrices()"
              aria-label="Refresh vegetable prices">
  <svg width="13" height="13" viewBox="0 0 24 24" fill="none"
       stroke="currentColor" stroke-width="2.5"
       stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <polyline points="23 4 23 10 17 10"/>
    <polyline points="1 20 1 14 7 14"/>
    <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>
  </svg>
  <!-- Wrap the text here -->
  <span class="btn-text">Refresh Prices</span>
</button>

    </div>
  </div>
  <div class="veggie-list" id="veggieListMobile">
    <div class="veggie-loading">Loading catalogue…</div>
  </div>
</main>

<!-- Sticky cart bar (mobile) -->
<div class="sticky-cart-bar d-md-none" id="stickyCartBar">
  <a href="cart.php" class="sticky-cart-btn">
    <div class="cart-bar-left">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
           stroke="currentColor" stroke-width="2.2"
           stroke-linecap="round" stroke-linejoin="round">
        <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
      </svg>
      <span class="cart-bar-text">
        <span class="cart-bar-count">0 Items</span>
        <span class="cart-bar-note"></span>
      </span>
    </div>
    <span class="cart-bar-total">&#8377;0</span>
  </a>
</div>

<!-- ── DESKTOP SPLIT ──────────────────────────────────────── -->
<div class="desktop-split d-none d-md-flex">
  <div class="desktop-split-inner">

    <!-- LEFT: product list -->
    <div class="split-products">
      <div class="split-products-header">
        <div>
          <h2 class="split-title">Vegetables</h2>
          <span class="split-sub">Today's prices</span>
        </div>
        <button class="refresh-prices-btn" id="refreshBtnDesktop" onclick="refreshPrices()"
                aria-label="Refresh vegetable prices">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none"
               stroke="currentColor" stroke-width="2.5"
               stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="23 4 23 10 17 10"/>
            <polyline points="1 20 1 14 7 14"/>
            <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>
          </svg>
          Refresh Prices
        </button>
      </div>
      <!-- Desktop search -->
      <!--<div class="veg-search-wrap" style="padding:10px 14px 0;border-bottom:1px solid var(--border);">-->
      <!--  <svg class="veg-search-icon" width="15" height="15" viewBox="0 0 24 24" fill="none"-->
      <!--       stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"-->
      <!--       style="left:24px;">-->
      <!--    <circle cx="11" cy="11" r="8"/>-->
      <!--    <line x1="21" y1="21" x2="16.65" y2="16.65"/>-->
      <!--  </svg>-->
      <!--  <input type="text" class="veg-search-input" id="vegSearchDesktop"-->
      <!--         placeholder="Search vegetables…" oninput="filterVegetables()"-->
      <!--         aria-label="Search vegetables" autocomplete="off">-->
      <!--</div>-->
      <div class="veggie-list-desktop" id="veggieListDesktop">
        <div class="veggie-loading">Loading catalogue…</div>
      </div>
    </div>

    <!-- RIGHT: live order summary -->
    <div class="split-summary">
      <div class="split-summary-inner">

        <div class="summary-header">
          <h3 class="summary-title">Order Summary</h3>
          <div style="display:flex;align-items:center;gap:8px;">
            <span class="summary-count-chip" id="summaryCountChip">0 items</span>
            <span class="summary-date"><?= date('d M Y') ?></span>
          </div>
        </div>

        <div class="summary-items" id="summaryItems">
          <div class="summary-empty">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none"
                 stroke="var(--text-muted)" stroke-width="1.3"
                 stroke-linecap="round" stroke-linejoin="round">
              <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
              <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
            </svg>
            <p>No items yet</p>
            <span>Add vegetables from the list</span>
          </div>
        </div>

        <div class="summary-bill" id="summaryBill" style="display:none;">
          <div class="summary-bill-row">
            <span>Subtotal</span>
            <span id="summarySubtotal">&#8377;0</span>
          </div>
          <div class="summary-bill-row" id="summaryTransportRow">
            <span>Transport</span>
            <span id="summaryTransportPrice">&#8377;<?= $transport ?></span>
          </div>
          <div class="summary-bill-row summary-total">
            <span>Total</span>
            <span id="summaryTotal">&#8377;0</span>
          </div>
        </div>

        <div class="summary-action" id="summaryAction" style="display:none;">
          <a href="cart.php" class="summary-proceed-btn">
            Proceed to Order
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2.5"
                 stroke-linecap="round" stroke-linejoin="round">
              <path d="M5 12h14M12 5l7 7-7 7"/>
            </svg>
          </a>
          <button class="summary-clear-btn" onclick="clearCartDesktop()">
            Clear all items
          </button>
        </div>

      </div>
    </div>

  </div>
</div>

</div><!-- /main-content -->

<script>
window.TRANSPORT_FEE     = <?= $transport ?>;
window.FREE_DELIVERY_MIN = <?= (int)getStoreSetting('free_delivery_threshold', '500') ?>;
window.STORE_OPEN        = <?= $storeOpen ? 'true' : 'false' ?>;
window.MIN_ORDER         = <?= $minOrder ?>;

async function refreshPrices() {
  ['refreshBtn','refreshBtnDesktop'].forEach(id => {
    const btn = document.getElementById(id);
    if (btn) btn.classList.add('spinning');
  });

  await loadVegetables();
  renderMobileList();
  renderDesktopList();
  updateSummaryPanel();

  ['refreshBtn','refreshBtnDesktop'].forEach(id => {
    const btn = document.getElementById(id);
    if (btn) btn.classList.remove('spinning');
  });

  showToast('Prices updated!');
}
</script>

<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
?>