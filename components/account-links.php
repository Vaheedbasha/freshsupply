<?php
/**
 * FreshSupply, help and policy links shown inside Account.
 * Set $guest = true to include order tracking (members see their orders in My Orders).
 */
$accLinks = !empty($guest) ? ['track-order.php' => 'Track an order'] : [];
$accLinks += [
    'customer-support.php' => 'Help and support',
    'about.php'            => 'About FreshSupply',
    'faq.php'              => 'FAQ',
    'privacy-policy.php'   => 'Privacy Policy',
    'terms.php'            => 'Terms and Conditions',
    'refund-policy.php'    => 'Refund and Cancellation',
];
?>
<h2 class="acc-section-title">Help and information</h2>
<nav class="acc-list" aria-label="Help and information">
  <?php foreach ($accLinks as $href => $label): ?>
  <a class="acc-row" href="<?= htmlspecialchars($href) ?>">
    <span><?= htmlspecialchars($label) ?></span>
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
  </a>
  <?php endforeach; ?>
</nav>
