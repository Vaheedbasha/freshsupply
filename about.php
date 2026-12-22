<?php
/**
 * FreshSupply, About Us
 * Only states things the site itself does (prices, cutoff, fees, payment).
 * Owner: add your own story here when you are ready, in your own words.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/areas.php';
require_once BASEPATH . '/includes/store.php';

$pageTitle = "About Us";
$freeFrom  = number_format((int)getStoreSetting('free_delivery_threshold', '500'));
ob_start();
?>
<main class="page-wrapper" id="main-content" tabindex="-1">
  <div class="info-page">
    <header class="info-head">
      <h1>About FreshSupply</h1>
      <p>FreshSupply takes vegetable orders online for hotels, restaurants and households.</p>
    </header>

    <section class="info-card">
      <h2>How ordering works</h2>
      <p>Pick vegetables and quantities on the order page, review your cart, and place the order. You can order as a guest or with an account. Logged-in customers can see past orders and reorder.</p>
      <p>Orders placed by <?= htmlspecialchars(fs_clock(fs_last_order_time())) ?> can be delivered the same day. Deliveries start at <?= htmlspecialchars(fs_clock(FS_DAY_START)) ?>. See the <a href="faq.php">FAQ</a> for the rest.</p>
    </section>

    <section class="info-card">
      <h2>Prices, delivery and payment</h2>
      <ul class="info-list">
        <li>Prices on the order page are the current prices.</li>
        <li>Minimum order: &#8377;<?= (int)getMinOrderValue() ?>.</li>
        <li>Delivery charge: &#8377;<?= (int)TRANSPORT_FEE ?> below &#8377;<?= $freeFrom ?>, free above.</li>
        <li>Payment: Cash on Delivery.</li>
      </ul>
    </section>

    <section class="info-card">
      <h2>Contact</h2>
      <p>Questions about an order or your account? Call or message us.</p>
      <div class="info-actions">
        <a class="btn-fill" href="tel:+<?= fs_phone_e164(SUPPLIER_PHONE) ?>">Call <?= htmlspecialchars(SUPPLIER_PHONE) ?></a>
        <a class="btn-line" href="https://wa.me/<?= fs_phone_e164(SUPPLIER_WHATSAPP) ?>" target="_blank" rel="noopener">WhatsApp</a>
        <a class="btn-line" href="customer-support.php">Send a message</a>
      </div>
    </section>
  </div>
</main>
<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
?>
