<?php
/**
 * FreshSupply — FAQ
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/store.php';

$pageTitle = "FAQ";
ob_start();

$faqs = [
  ['q' => 'What time do orders need to be placed by?', 'a' => 'Orders placed before ' . getStoreSetting('same_day_cutoff_time', '11:00') . ' AM qualify for next-day delivery. Orders placed after that time will be delivered the day after next.'],
  ['q' => 'What is the minimum order amount?', 'a' => 'The minimum order value is ₹' . getMinOrderValue() . '. Your cart must reach this amount before you can place an order.'],
  ['q' => 'How can I cancel my order?', 'a' => 'You can cancel your order within 30 minutes of placing it if the status is still "Pending". Go to My Account → Orders and click "Cancel". After that, please contact us via WhatsApp or phone.'],
  ['q' => 'Can I modify my order after placing it?', 'a' => 'You can modify your order within 30 minutes of placing it if it is still in "Pending" status. After that, please contact us for changes.'],
  ['q' => 'What payment methods are accepted?', 'a' => 'We accept Cash on Delivery (COD) as our primary payment method. Online payment via Razorpay may be available in select areas.'],
  ['q' => 'Is there a delivery charge?', 'a' => 'A delivery charge of ₹' . TRANSPORT_FEE . ' applies to orders below ₹' . number_format((int)getStoreSetting('free_delivery_threshold', '500')) . '. Orders above this threshold get free delivery.'],
  ['q' => 'What areas do you deliver to?', 'a' => 'Currently we deliver to select areas. Please enter your delivery address during checkout to check if delivery is available in your area.'],
  ['q' => 'How can I track my order?', 'a' => 'You can track your order by visiting the Track Order page and entering your Order ID and Phone number. Logged-in users can view all orders in My Account.'],
  ['q' => 'What if I receive damaged or poor quality items?', 'a' => 'We strive to provide the freshest vegetables. If you receive any damaged or unsatisfactory items, please contact us within 24 hours of delivery for a resolution.'],
  ['q' => 'Can I create an account after placing a guest order?', 'a' => 'Yes! You can create an account anytime. However, guest orders cannot be linked to your account. We recommend creating an account first for better order tracking.'],
];

ob_start();
?>
<main class="page-wrapper" id="main-content" tabindex="-1">
  <div style="max-width:720px;margin:0 auto;">
    <div style="text-align:center;margin-bottom:32px;">
      <div style="width:72px;height:72px;background:var(--green-light);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;font-size:32px;">
        ❓
      </div>
      <h1 style="font-size:26px;font-weight:700;color:var(--text-primary);margin-bottom:8px;">Frequently Asked Questions</h1>
      <p style="font-size:14px;color:var(--text-secondary);">Quick answers to common questions about FreshSupply</p>
    </div>

    <div style="display:flex;flex-direction:column;gap:10px;">
      <?php foreach ($faqs as $i => $faq): ?>
      <div style="background:var(--card-bg);border-radius:var(--radius-card);box-shadow:var(--shadow-card);overflow:hidden;">
        <button onclick="toggleFaq(this)" style="width:100%;padding:16px 18px;background:none;border:none;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:12px;font-family:'Poppins',sans-serif;font-size:14px;font-weight:600;color:var(--text-primary);text-align:left;transition:0.2s;">
          <span><?= htmlspecialchars($faq['q']) ?></span>
          <svg class="faq-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;transition:transform 0.25s;">
            <polyline points="6 9 12 15 18 9"/>
          </svg>
        </button>
        <div class="faq-answer" style="max-height:0;overflow:hidden;transition:max-height 0.3s ease, padding 0.3s ease;padding:0 18px;">
          <p style="font-size:13.5px;color:var(--text-secondary);line-height:1.7;padding-bottom:16px;margin:0;"><?= htmlspecialchars($faq['a']) ?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <div style="text-align:center;margin-top:32px;padding:24px;background:var(--card-bg);border-radius:var(--radius-card);box-shadow:var(--shadow-card);">
      <p style="font-size:14px;color:var(--text-secondary);margin-bottom:14px;">Still have questions? We're here to help!</p>
      <a href="customer-support.php" style="display:inline-flex;align-items:center;gap:8px;padding:12px 24px;background:var(--green-primary);color:#fff;border-radius:10px;font-size:14px;font-weight:600;text-decoration:none;">✉️ Contact Us</a>
    </div>
  </div>
</main>

<script>
function toggleFaq(btn) {
  const answer = btn.nextElementSibling;
  const chevron = btn.querySelector('.faq-chevron');
  const isOpen = answer.style.maxHeight !== '0px' && answer.style.maxHeight !== '';
  
  // Close all others
  document.querySelectorAll('.faq-answer').forEach(a => {
    if (a !== answer) {
      a.style.maxHeight = '0';
      a.style.padding = '0 18px';
      const ch = a.previousElementSibling?.querySelector('.faq-chevron');
      if (ch) ch.style.transform = 'rotate(0deg)';
    }
  });

  if (isOpen) {
    answer.style.maxHeight = '0';
    answer.style.padding = '0 18px';
    chevron.style.transform = 'rotate(0deg)';
  } else {
    answer.style.maxHeight = answer.scrollHeight + 'px';
    answer.style.padding = '0 18px';
    chevron.style.transform = 'rotate(180deg)';
  }
}
</script>
<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
?>