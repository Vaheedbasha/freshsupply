<?php
/**
 * FreshSupply | Refund and Cancellation
 * DRAFT wording with [placeholders]. Owner must review before relying on it.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/store.php';

$pageTitle = "Refund and Cancellation";
ob_start();
?>
<main class="policy" id="main-content" tabindex="-1">
  <h1>Refund and Cancellation</h1>
  <p class="updated">Last updated: [date]</p>
  <p class="draft">Draft text. The owner must fill in the [bracketed] details and check it before this page is relied on.</p>
  <section>
    <h2>Cancelling an order</h2>
    <p>You can cancel an order from My Account while it is still pending, and up to [time limit] after you placed it. Once we have confirmed or started packing it, please call us and we will try to help. [Confirm your rule.]</p>
  </section>
  <section>
    <h2>Problems with your delivery</h2>
    <p>If an item is damaged, spoiled or missing, tell us within [hours] hours of delivery with your order ID and, if possible, a photo. We will replace the item or refund its value, at our choice. [Confirm your rule.]</p>
  </section>
  <section>
    <h2>How refunds are paid</h2>
    <ul>
      <li>Cash on delivery orders: refund by [bank transfer or UPI] or credit on your next order.</li>
      <li>Online payments: refunded to the original payment method within [number] working days after we approve it.</li>
    </ul>
  </section>
  <section>
    <h2>What we cannot refund</h2>
    <p>Produce that was delivered in good condition and then not wanted, or items spoiled by storage after delivery. [Confirm your rule.]</p>
  </section>
  <section>
    <h2>Contact</h2>
    <p>Questions about this page: call or WhatsApp <a href="tel:+<?= fs_phone_e164(SUPPLIER_PHONE) ?>"><?= htmlspecialchars(SUPPLIER_PHONE) ?></a>, or use the <a href="customer-support.php">contact page</a>. [Business name], [registered address].</p>
  </section>
</main>
<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
