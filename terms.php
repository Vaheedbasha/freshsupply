<?php
/**
 * FreshSupply | Terms and Conditions
 * Billing (the checkout total, as ordered) and the courts (Guntakal) are the owner's own rules.
 * The delivery times come from the settings, so this page stays right when they change.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/areas.php';

$pageTitle = "Terms and Conditions";
ob_start();
?>
<main class="policy" id="main-content" tabindex="-1">
  <h1>Terms and Conditions</h1>
  <p class="updated">Last updated: 23 December 2026</p>
  <section>
    <h2>Who we are</h2>
    <p>FreshSupply sells vegetables and related produce to hotels, restaurants and households through this website. By placing an order you agree to these terms.</p>
  </section>
  <section>
    <h2>Orders</h2>
    <ul>
      <li>An order is accepted when we confirm it. We may decline an order, for example if an item is out of stock.</li>
      <li>Prices on the website are in Indian rupees and are set by us. The total you see at checkout, including any delivery charge, is the amount you pay.</li>
      <li>Minimum order value and delivery charges are shown at checkout and may change.</li>
      <li>Loose produce is weighed when it is packed, and we pack at least the weight you order. You pay the checkout total for the quantity ordered; it does not change for small differences in weight.</li>
    </ul>
  </section>
  <section>
    <h2>Delivery</h2>
    <p>We deliver only in Guntakal, to the areas listed at checkout. Deliveries start at <?= htmlspecialchars(fs_clock(FS_DAY_START)) ?>, and orders placed by <?= htmlspecialchars(fs_clock(fs_last_order_time())) ?> can be delivered the same day. You can ask for delivery as soon as possible or pick a time slot. The arrival time we show is an estimate. Someone must be available to receive the order.</p>
  </section>
  <section>
    <h2>Payment</h2>
    <p>You pay on delivery, in cash or by UPI, and the delivery person records how you paid. Where it is offered at checkout, you can also pay by any UPI app before delivery; we treat that payment as received once we see it in our account. We do not take or store card details.</p>
  </section>
  <section>
    <h2>Your account</h2>
    <p>Keep your password private. You are responsible for orders placed from your account.</p>
  </section>
  <section>
    <h2>Limits</h2>
    <p>We do our best to deliver fresh produce on time. Produce depends on weather and the market, so we cannot promise supply of every item every day. Our liability is limited to the value of the order concerned.</p>
  </section>
  <section>
    <h2>Changes and law</h2>
    <p>We may update these terms. The version on this page applies. These terms are governed by the laws of India. Courts at Guntakal have jurisdiction.</p>
  </section>
  <section>
    <h2>Contact</h2>
    <p>Questions about this page: call or WhatsApp <a href="tel:+<?= fs_phone_e164(SUPPLIER_PHONE) ?>"><?= htmlspecialchars(SUPPLIER_PHONE) ?></a>, or use the <a href="customer-support.php">contact page</a>.</p>
    <p>FreshSupply, Guntakal, Andhra Pradesh 515801.</p>
  </section>
</main>
<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
