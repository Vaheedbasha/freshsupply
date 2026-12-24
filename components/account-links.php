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
<div class="acc-list acc-install" id="pwaInstallBox" hidden>
  <button type="button" class="acc-row" id="pwaInstallBtn" aria-expanded="false">
    <span>Install app</span>
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><polyline points="7 10 12 15 17 10"/><path d="M5 21h14"/></svg>
  </button>
  <p class="acc-install-help" id="pwaInstallHelp" hidden>Tap the <strong>Share</strong> button in your browser, then <strong>Add to Home Screen</strong>.</p>
</div>
<div class="acc-list" data-push-row>
  <button type="button" class="acc-row acc-push" data-push-allow hidden>
    <span>Allow notifications<small class="acc-push-sub">Order updates, offers and announcements</small></span>
  </button>
  <div class="acc-row acc-push" data-push-blocked hidden>
    <span>Notifications are blocked<small class="acc-push-sub">Allow them for this site in your browser settings.</small></span>
  </div>
  <button type="button" class="acc-row acc-push-test" data-push-test hidden>Send a test notification</button>
</div>
<h2 class="acc-section-title acc-appearance">Appearance</h2>
<div class="acc-theme acc-appearance" role="radiogroup" aria-label="Appearance">
  <button type="button" class="acc-theme-opt" role="radio" aria-checked="false" data-theme-choice="auto">Match my phone</button>
  <button type="button" class="acc-theme-opt" role="radio" aria-checked="true" data-theme-choice="light">Light</button>
  <button type="button" class="acc-theme-opt" role="radio" aria-checked="false" data-theme-choice="dark">Dark</button>
</div>
<h2 class="acc-section-title">Help and information</h2>
<nav class="acc-list" aria-label="Help and information">
  <?php foreach ($accLinks as $href => $label): ?>
  <a class="acc-row" href="<?= htmlspecialchars($href) ?>">
    <span><?= htmlspecialchars($label) ?></span>
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
  </a>
  <?php endforeach; ?>
</nav>
