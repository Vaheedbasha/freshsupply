<?php
/**
 * FreshSupply — Privacy Policy
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/store.php';

$pageTitle = "Privacy Policy";
ob_start();
?>
<main class="page-wrapper" id="main-content" tabindex="-1">
  <div style="max-width:720px;margin:0 auto;">
    <div style="text-align:center;margin-bottom:32px;">
      <h1 style="font-size:26px;font-weight:700;color:var(--text-primary);margin-bottom:8px;">Privacy Policy</h1>
      <p style="font-size:14px;color:var(--text-secondary);">Last updated: December 2026</p>
    </div>

    <div style="background:var(--card-bg);border-radius:var(--radius-card);padding:24px;box-shadow:var(--shadow-card);margin-bottom:20px;">
      <h2 style="font-size:16px;font-weight:700;color:var(--text-primary);margin-bottom:12px;">1. Information We Collect</h2>
      <p style="font-size:14px;color:var(--text-secondary);line-height:1.8;">We collect information you provide directly:</p>
      <ul style="font-size:14px;color:var(--text-secondary);line-height:1.8;padding-left:20px;margin-top:8px;">
        <li>Name, email address, and phone number when you create an account</li>
        <li>Delivery address and contact details for order fulfillment</li>
        <li>Your current location, if you allow your browser to share it. We ask once when you first open the site, and at checkout it is added to your order as a map pin; there you can tap &ldquo;Fetch location&rdquo; to take it again, or &ldquo;Remove&rdquo; to leave it out. The coordinates stay on your own phone (up to 6 hours) and reach us only with an order, so the delivery person can find your door. If you are signed in, an exact location is also kept with that saved address in your account and used again when you order to it; tap &ldquo;Remove&rdquo; to delete it. You can see and move the pin on a map in the cart. The map loads only when it opens (after &ldquo;Fetch location&rdquo;, &ldquo;Pick on map&rdquo; or &ldquo;See on map&rdquo;), from OpenStreetMap (pictures) and jsDelivr (code); like any website, they see your connection details, and OpenStreetMap sees which part of the map you look at. Your name and address are not sent to them. You can say no: you always type your address yourself.</li>
        <li>Checkout details you type on the cart page (name, phone, address, a note) and any location pin. They are kept only on your own phone so they are still there if you leave the page and come back: a pin for up to 6 hours, the rest for up to 24 hours. They are deleted when you place the order, and they are never sent to us until you do.</li>
        <li>When you are signed in, the vegetables in your cart are saved to your account, so we can remind you on WhatsApp if you do not finish the order. It is removed when you order, empty the cart or delete your account.</li>
        <li>Order history and preferences to improve your experience</li>
        <li>Communication data when you contact our support team</li>
      </ul>
    </div>

    <div style="background:var(--card-bg);border-radius:var(--radius-card);padding:24px;box-shadow:var(--shadow-card);margin-bottom:20px;">
      <h2 style="font-size:16px;font-weight:700;color:var(--text-primary);margin-bottom:12px;">2. How We Use Your Information</h2>
      <ul style="font-size:14px;color:var(--text-secondary);line-height:1.8;padding-left:20px;">
        <li>To process and deliver your orders</li>
        <li>To send order updates and delivery notifications</li>
        <li>To improve our products and services</li>
        <li>To communicate with you about your account</li>
        <li>To prevent fraud and ensure security</li>
      </ul>
    </div>

    <div style="background:var(--card-bg);border-radius:var(--radius-card);padding:24px;box-shadow:var(--shadow-card);margin-bottom:20px;">
      <h2 style="font-size:16px;font-weight:700;color:var(--text-primary);margin-bottom:12px;">3. Data Security</h2>
      <p style="font-size:14px;color:var(--text-secondary);line-height:1.8;">
        We implement industry-standard security measures to protect your personal information. 
        Your data is encrypted during transmission and stored securely. We never share your 
        personal information with third parties without your consent.
      </p>
    </div>

    <div style="background:var(--card-bg);border-radius:var(--radius-card);padding:24px;box-shadow:var(--shadow-card);margin-bottom:20px;">
      <h2 style="font-size:16px;font-weight:700;color:var(--text-primary);margin-bottom:12px;">4. Your Rights</h2>
      <p style="font-size:14px;color:var(--text-secondary);line-height:1.8;">You have the right to:</p>
      <ul style="font-size:14px;color:var(--text-secondary);line-height:1.8;padding-left:20px;margin-top:8px;">
        <li>Access your personal data</li>
        <li>Correct inaccurate data</li>
        <li>Delete your account and associated data. You can do this yourself in Account, Profile, Password &amp; account. It removes your profile, saved addresses and reviews. We keep past orders as shop records for delivery and tax purposes, no longer linked to your account.</li>
        <li>Opt out of marketing communications</li>
        <li>Request a copy of your data</li>
      </ul>
    </div>

    <div style="background:var(--card-bg);border-radius:var(--radius-card);padding:24px;box-shadow:var(--shadow-card);margin-bottom:20px;">
      <h2 style="font-size:16px;font-weight:700;color:var(--text-primary);margin-bottom:12px;">5. Contact Us</h2>
      <p style="font-size:14px;color:var(--text-secondary);line-height:1.8;">
        For any questions about this privacy policy, please contact us at:<br>
        Phone: <?= SUPPLIER_PHONE ?><br>
        WhatsApp: <?= SUPPLIER_WHATSAPP ?>
      </p>
    </div>
  </div>
</main>
<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
?>