<?php
/**
 * FreshSupply - the "we are closed" notice shown above the shop and on the cart page.
 * Needs includes/store.php. Shows nothing while the store is open.
 */
if (isStoreOpen()) return;
$closedReason = fs_store_closed_reason();
?>
<section class="store-closed" id="storeBanner" role="status" aria-live="polite">
  <span class="sc-icon" aria-hidden="true">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
  </span>
  <div class="sc-body">
    <p class="sc-title">We are closed right now</p>
    <?php if ($closedReason !== ''): ?><p class="sc-reason"><?= nl2br(htmlspecialchars($closedReason)) ?></p><?php endif; ?>
    <p class="sc-open">Opens at <strong><?= htmlspecialchars(fs_store_open_text()) ?></strong></p>
    <p class="sc-hint">You can fill your cart now and place your order when we open.</p>
  </div>
</section>
