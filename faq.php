<?php
/**
 * FreshSupply, FAQ
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/store.php';

$pageTitle = "FAQ";

$faqs = [
  ['q' => 'What time do orders need to be placed by?', 'a' => 'Orders placed before ' . getStoreSetting('same_day_cutoff_time', '11:00') . ' AM qualify for next-day delivery. Orders placed after that time will be delivered the day after next.'],
  ['q' => 'What is the minimum order amount?', 'a' => 'The minimum order value is ₹' . getMinOrderValue() . '. Your cart must reach this amount before you can place an order.'],
  ['q' => 'How can I cancel my order?', 'a' => 'You can cancel your order within 30 minutes of placing it if the status is still "Pending". Go to My Account, open Orders and choose Cancel. After that, please contact us by WhatsApp or phone.'],
  ['q' => 'Can I change my order after placing it?', 'a' => 'You can change your order within 30 minutes of placing it if it is still "Pending". After that, please contact us.'],
  ['q' => 'What payment methods are accepted?', 'a' => 'Cash on Delivery is the only payment method at the moment.'],
  ['q' => 'Is there a delivery charge?', 'a' => 'A delivery charge of ₹' . TRANSPORT_FEE . ' applies to orders below ₹' . number_format((int)getStoreSetting('free_delivery_threshold', '500')) . '. Orders above this amount get free delivery.'],
  ['q' => 'What areas do you deliver to?', 'a' => 'We deliver to select areas. Enter your delivery address at checkout, or call us to check your area.'],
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
