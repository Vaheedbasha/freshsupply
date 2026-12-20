<?php
/**
 * FreshSupply, Offers
 * Every live offer in one list: photo, price, old price with the saving, and how long is left.
 * The Offers tab in the bottom bar opens this page; ordering happens on the shop page.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/offers.php';

$pageTitle = 'Offers';
$offers = fs_active_offers(30);

ob_start();
?>
<main class="page-wrapper" id="main-content" tabindex="-1">
  <div class="info-page">
    <header class="ofp-head">
      <h1>Offers today</h1>
      <p>Live offers and their last day.</p>
    </header>

    <?php if (!$offers): ?>
      <div class="ofp-empty">There are no offers right now. Check back soon.</div>
    <?php else: ?>
    <ul class="ofp-list">
      <?php foreach ($offers as $o): $price = fs_offer_price_text($o['price']); ?>
      <li class="ofp-card">
        <span class="ofp-photo" aria-hidden="true">
          <?php if (!empty($o['photo'])): ?><img src="<?= htmlspecialchars($o['photo']) ?>" alt="" loading="lazy" width="72" height="72" onerror="this.remove()">
          <?php else: ?><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.2" fill="currentColor" stroke="none"/></svg><?php endif; ?>
        </span>
        <div class="ofp-main">
          <span class="ofp-title"><?= htmlspecialchars($o['title']) ?></span>
          <?php if ($price !== ''): ?>
          <span class="ofp-price"><b><?= htmlspecialchars($price) ?><?= $o['unit'] !== '' ? '/' . htmlspecialchars($o['unit']) : '' ?></b><?php if (!empty($o['save'])): ?><span class="was">Was <s><?= htmlspecialchars(fs_offer_price_text($o['was_price'])) ?></s></span><span class="save">Save <?= (int)$o['save'] ?>%</span><?php endif; ?></span>
          <?php endif; ?>
          <?php if (!empty($o['left'])): ?><span class="ofp-left"><?= htmlspecialchars($o['left']) ?></span><?php endif; ?>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <a class="ofp-cta" href="index.php" onclick="try{localStorage.removeItem('fs_offers_closed')}catch(e){}">Order from the shop</a>
  </div>
</main>
<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
