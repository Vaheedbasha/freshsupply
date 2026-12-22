<?php
/**
 * FreshSupply, FAQ
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/areas.php';
require_once BASEPATH . '/includes/upi.php';

$pageTitle = "FAQ";

$faqs = [
  ['q' => 'What time do orders need to be placed by?', 'a' => 'Orders placed by ' . fs_clock(fs_last_order_time()) . ' can be delivered the same day. Deliveries start at ' . fs_clock(FS_DAY_START) . '. After that time, choose the next day.'],
  ['q' => 'What is the minimum order amount?', 'a' => 'The minimum order value is ₹' . getMinOrderValue() . '. Your cart must reach this amount before you can place an order.'],
  ['q' => 'How can I cancel my order?', 'a' => 'You can cancel your order within 30 minutes of placing it if the status is still "Pending". Go to My Account, open Orders and choose Cancel. After that, please contact us by WhatsApp or phone.'],
  ['q' => 'Can I change my order after placing it?', 'a' => 'You cannot change an order yourself. Call or WhatsApp us with your Order ID and what to change, and we will change it for you before it is delivered.'],
  ['q' => 'What payment methods are accepted?', 'a' => fs_upi_account() ? 'Pay by any UPI app after ordering, or pay in cash or by UPI when your order arrives.' : 'Pay in cash or by UPI when your order arrives.'],
  ['q' => 'Is there a delivery charge?', 'a' => 'A delivery charge of ₹' . TRANSPORT_FEE . ' applies to orders below ₹' . number_format((int)getStoreSetting('free_delivery_threshold', '500')) . '. Orders above this amount get free delivery.'],
  ['q' => 'What areas do you deliver to?', 'a' => 'We deliver only in Guntakal, to the areas listed at checkout. If yours is not listed, pick the nearest one.'],
  ['q' => 'How can I track my order?', 'a' => 'Open the Track Order page and enter your Order ID and phone number. If you are logged in, all your orders are in My Account.'],
  ['q' => 'What if an item is damaged or not fresh?', 'a' => 'Contact us by phone or WhatsApp as soon as you notice it, with your Order ID, and we will look into it.'],
  ['q' => 'Can I link a guest order to an account later?', 'a' => 'No. Guest orders cannot be linked to an account afterwards. Create an account before ordering if you want to see your order history.'],
];

ob_start();
?>
<main class="page-wrapper" id="main-content" tabindex="-1">
  <div class="info-page">
    <header class="info-head">
      <h1>Frequently asked questions</h1>
      <p>Quick answers about ordering, delivery and payment.</p>
    </header>

    <div class="faq-list">
      <?php foreach ($faqs as $faq): ?>
      <details class="faq-item">
        <summary><?= htmlspecialchars($faq['q']) ?></summary>
        <p><?= htmlspecialchars($faq['a']) ?></p>
      </details>
      <?php endforeach; ?>
    </div>

    <section class="info-card info-card-end">
      <p>Did not find your answer?</p>
      <a class="btn-fill" href="customer-support.php">Contact us</a>
    </section>
  </div>
</main>
<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
