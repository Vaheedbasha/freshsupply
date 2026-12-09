<?php
/**
 * FreshSupply | Terms and Conditions
 * DRAFT wording with [placeholders]. Owner must review before relying on it.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/store.php';

$pageTitle = "Terms and Conditions";
ob_start();
?>
<main class="policy" id="main-content" tabindex="-1">
  <h1>Terms and Conditions</h1>
  <p class="updated">Last updated: [date]</p>
  <p class="draft">Draft text. The owner must fill in the [bracketed] details and check it before this page is relied on.</p>
  <section>
    <h2>Who we are</h2>
    <p>[Business name] sells vegetables and related produce to hotels, restaurants and households through this website. By placing an order you agree to these terms.</p>
  </section>
  <section>
    <h2>Orders</h2>
    <ul>
      <li>An order is accepted when we confirm it. We may decline an order, for example if an item is out of stock.</li>
      <li>Prices on the website are in Indian rupees and are set by us. The total you see at checkout, including any delivery charge, is the amount you pay.</li>
      <li>Minimum order value and delivery charges are shown at checkout and may change.</li>
      <li>Quantities of loose produce can vary slightly. Billing follows the weight delivered. [Confirm how you bill.]</li>
    </ul>
  </section>
  <section>
    <h2>Delivery</h2>
    <p>Orders placed before the cut-off time shown at checkout are delivered on the day you pick. Delivery areas and time windows: [areas and time windows]. Someone must be available to receive the order.</p>
  </section>
  <section>
    <h2>Payment</h2>
    <p>You can pay by cash on delivery. Online payment is processed by Razorpay when it is turned on. We do not store card details.</p>
  </section>
  <section>
    <h2>Your account</h2>
    <p>Keep your password private. You are responsible for orders placed from your account.</p>
  </section>
  <section>
    <h2>Limits</h2>
    <p>We do our best to deliver fresh produce on time. Produce depends on weather and the market, so we cannot promise supply of every item every day. Our liability is limited to the value of the order concerned. [Have a lawyer review this section.]</p>
  </section>
  <section>
    <h2>Changes and law</h2>
    <p>We may update these terms. The version on this page applies. These terms are governed by the laws of India. Courts at [city] have jurisdiction.</p>
  </section>
  <section>
    <h2>Contact</h2>
    <p>Questions about this page: call or WhatsApp <a href="tel:+<?= fs_phone_e164(SUPPLIER_PHONE) ?>"><?= htmlspecialchars(SUPPLIER_PHONE) ?></a>, or use the <a href="customer-support.php">contact page</a>. [Business name], [registered address].</p>
  </section>
</main>
<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
