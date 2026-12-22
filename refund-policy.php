<?php
/**
 * FreshSupply | Refund and Cancellation
 * The rules here (3 hours to report, UPI or credit, 2 working days) are the owner's own.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/store.php';

$pageTitle = "Refund and Cancellation";
ob_start();
?>
<main class="policy" id="main-content" tabindex="-1">
  <h1>Refund and Cancellation</h1>
  <p class="updated">Last updated: 23 December 2026</p>
  <section>
    <h2>Cancelling an order</h2>
    <p>If you have an account, you can cancel from My Account within 30 minutes of placing the order, while it is still pending. After 30 minutes, once we have confirmed the order, or if you ordered as a guest, please call or WhatsApp us with your Order ID and we will try to help.</p>
  </section>
  <section>
    <h2>Problems with your delivery</h2>
    <p>If an item is damaged, spoiled or missing, tell us within 3 hours of delivery with your Order ID and, if possible, a photo. We will replace the item or refund its value, at our choice.</p>
  </section>
  <section>
    <h2>How refunds are paid</h2>
    <ul>
      <li>Refunds are paid by UPI, or as credit on your next order, whichever you prefer. This applies whether you paid in cash or by UPI.</li>
      <li>You receive it within 2 working days after we approve it.</li>
      <li>If you paid by UPI before delivery and the order is then cancelled or not delivered, we return the full amount the same way.</li>
    </ul>
  </section>
  <section>
    <h2>What we cannot refund</h2>
    <p>Produce that was delivered in good condition and then not wanted, or items spoiled by storage after delivery.</p>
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
