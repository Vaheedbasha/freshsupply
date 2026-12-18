<?php
/**
 * FreshSupply — index.php
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/offers.php';

$storeOpen  = isStoreOpen();
$openTime   = getStoreOpenTime();
$minOrder   = getMinOrderValue();
$transport  = TRANSPORT_FEE;

$pageTitle   = "Today's Order";
$pageScripts = ['assets/js/app.js', 'assets/js/offers.js'];
$offers      = fs_active_offers();   // the strip above the vegetables; empty means no strip

/** Grey placeholder cards, drawn with the page so something is on screen before the catalogue arrives. */
function fsSkeletonCards(int $n): string {
    $card = '<div class="fs-sk" aria-hidden="true"><div class="fs-sk-img"></div><div class="fs-sk-line"></div><div class="fs-sk-line fs-sk-short"></div><div class="fs-sk-chips"><i></i><i></i><i></i></div></div>';
    return '<span class="visually-hidden">Loading catalogue…</span>' . str_repeat($card, $n);
}
/** The Sort & filter drop-down beside "Refresh prices"; $n keeps ids unique (phone and desktop each have one). */
function fsViewMenu(string $n): string {
    $opt = fn(string $attr, string $val, string $label, bool $on = false) =>
        '<button type="button" class="fs-view-opt' . ($on ? ' is-on' : '') . '" ' . $attr . '="' . $val . '" aria-pressed="' . ($on ? 'true' : 'false') . '">' . $label . '</button>';
    return '<div class="hdr-menu fs-view" data-menu>'
        . '<button type="button" class="fs-view-btn" data-menu-btn aria-haspopup="true" aria-expanded="false" aria-controls="viewMenu' . $n . '">'
        . '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>'
        . '<span>Sort &amp; filter</span><i class="fs-view-dot" aria-hidden="true"></i></button>'
        . '<div class="hdr-popover fs-view-pop" id="viewMenu' . $n . '" hidden>'
        . '<div class="fs-view-h">Sort by</div><div class="fs-view-grp">'
        . $opt('data-sort', 'default', 'Recommended', true) . $opt('data-sort', 'low', 'Price: low to high') . $opt('data-sort', 'high', 'Price: high to low') . $opt('data-sort', 'az', 'A to Z')
        . '</div><div class="fs-view-h">Show</div><div class="fs-view-grp">'
        . $opt('data-show', 'all', 'All', true) . $opt('data-show', 'fav', 'Favourites') . $opt('data-show', 'kg', 'Sold by kg') . $opt('data-show', 'pc', 'Pieces &amp; bunches') . $opt('data-show', 'cart', 'In my cart')
        . '</div><button type="button" class="fs-view-clear" data-view-clear hidden>Clear</button></div></div>';
}
$headerSearch = true;   // the search box lives in the sticky header on this page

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



<!-- Hero: greeting and free-delivery progress (the search box is in the header) -->
<section class="fs-hero-wrap">
  <div class="fs-hero-inner">
    <h1 class="fs-hero-title">Fresh vegetables, delivered tomorrow</h1>
    <p class="fs-hero-sub"><?= date('l, d M') ?>. Order today, delivered next day.</p>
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

<?php if ($offers): $sig = md5(json_encode($offers)); ?>
<!-- Offers: a slim strip that slides by itself when there is more than one; the cross closes it until the offers change -->
<section class="fs-offers" id="fsOffers" data-sig="<?= htmlspecialchars($sig) ?>" aria-label="Offers" aria-roledescription="carousel">
  <div class="fs-offers-track" id="fsOffersTrack">
    <?php foreach ($offers as $i => $o): $price = fs_offer_price_text($o['price']); ?>
    <div class="fs-offer" role="group" aria-roledescription="slide" aria-label="<?= $i + 1 ?> / <?= count($offers) ?>">
      <span class="fs-offer-tag">Offer</span>
      <span class="fs-offer-title"><?= htmlspecialchars($o['title']) ?></span>
      <?php if ($price !== ''): ?><span class="fs-offer-price"><?= htmlspecialchars($price) ?><?= $o['unit'] !== '' ? '/' . htmlspecialchars($o['unit']) : '' ?></span><?php endif; ?>
      <?php if (!empty($o['veg_id'])): ?><button type="button" class="fs-offer-add" data-veg="<?= htmlspecialchars($o['veg_id']) ?>" aria-label="Add <?= htmlspecialchars($o['title']) ?> to cart"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></button><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <button type="button" class="fs-offers-close" id="fsOffersClose" aria-label="Close offers">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
  </button>
</section>
<script>try{var fo=document.getElementById('fsOffers');if(localStorage.getItem('fs_offers_closed')===fo.dataset.sig)fo.hidden=true;}catch(e){}</script>
<?php endif; ?>

<!-- ── MOBILE ─────────────────────────────────────────────── -->
<main class="page-wrapper d-md-none">
  <div class="page-section-title">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
      <div>
        <h2>Vegetables</h2>
        <p>Today's prices</p>
      </div>
      <div class="fs-title-actions">
      <?= fsViewMenu('M') ?>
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
  </div>
  <div class="veggie-list" id="veggieListMobile">
    <?= fsSkeletonCards(9) ?>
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
        <div class="fs-title-actions">
        <?= fsViewMenu('D') ?>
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
        <?= fsSkeletonCards(10) ?>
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