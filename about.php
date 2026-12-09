<?php
/**
 * FreshSupply — About Us
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/store.php';

$pageTitle = "About Us";
ob_start();
?>
<main class="page-wrapper" id="main-content" tabindex="-1">
  <div style="max-width:720px;margin:0 auto;">
    <div style="text-align:center;margin-bottom:32px;">
      <div style="width:72px;height:72px;background:var(--green-light);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;font-size:32px;">
        🥬
      </div>
      <h1 style="font-size:26px;font-weight:700;color:var(--text-primary);margin-bottom:8px;">About FreshSupply</h1>
      <p style="font-size:14px;color:var(--text-secondary);max-width:500px;margin:0 auto;line-height:1.7;">
        Your trusted partner for fresh, high-quality vegetable delivery since 2024.
      </p>
    </div>

    <div style="background:var(--card-bg);border-radius:var(--radius-card);padding:24px;box-shadow:var(--shadow-card);margin-bottom:20px;">
      <h2 style="font-size:16px;font-weight:700;color:var(--text-primary);margin-bottom:12px;">🌿 Our Story</h2>
      <p style="font-size:14px;color:var(--text-secondary);line-height:1.8;">
        FreshSupply was born from a simple idea: make farm-fresh vegetables accessible to every household with just a few taps. 
        We connect local farmers and suppliers directly to your kitchen, eliminating middlemen and ensuring you get the 
        freshest produce at the best prices.
      </p>
    </div>

    <div style="background:var(--card-bg);border-radius:var(--radius-card);padding:24px;box-shadow:var(--shadow-card);margin-bottom:20px;">
      <h2 style="font-size:16px;font-weight:700;color:var(--text-primary);margin-bottom:12px;">🎯 Our Mission</h2>
      <p style="font-size:14px;color:var(--text-secondary);line-height:1.8;">
        To revolutionize the way India buys vegetables — making it convenient, transparent, and reliable. 
        We're committed to reducing food waste, supporting local farmers, and delivering freshness to your doorstep every single day.
      </p>
    </div>

    <div style="background:var(--card-bg);border-radius:var(--radius-card);padding:24px;box-shadow:var(--shadow-card);margin-bottom:20px;">
      <h2 style="font-size:16px;font-weight:700;color:var(--text-primary);margin-bottom:16px;">✨ Why Choose FreshSupply?</h2>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
        <div style="background:var(--bg);border-radius:12px;padding:16px;text-align:center;">
          <div style="font-size:24px;margin-bottom:6px;">🥦</div>
          <div style="font-size:13px;font-weight:600;color:var(--text-primary);">Farm Fresh</div>
          <div style="font-size:11px;color:var(--text-muted);">Direct from suppliers</div>
        </div>
        <div style="background:var(--bg);border-radius:12px;padding:16px;text-align:center;">
          <div style="font-size:24px;margin-bottom:6px;">🚚</div>
          <div style="font-size:13px;font-weight:600;color:var(--text-primary);">Timely Delivery</div>
          <div style="font-size:11px;color:var(--text-muted);">Before 8 AM guaranteed</div>
        </div>
        <div style="background:var(--bg);border-radius:12px;padding:16px;text-align:center;">
          <div style="font-size:24px;margin-bottom:6px;">💰</div>
          <div style="font-size:13px;font-weight:600;color:var(--text-primary);">Best Prices</div>
          <div style="font-size:11px;color:var(--text-muted);">No middlemen markup</div>
        </div>
        <div style="background:var(--bg);border-radius:12px;padding:16px;text-align:center;">
          <div style="font-size:24px;margin-bottom:6px;">💚</div>
          <div style="font-size:13px;font-weight:600;color:var(--text-primary);">Easy Returns</div>
          <div style="font-size:11px;color:var(--text-muted);">Satisfaction guaranteed</div>
        </div>
      </div>
    </div>

    <div style="background:var(--card-bg);border-radius:var(--radius-card);padding:24px;box-shadow:var(--shadow-card);">
      <h2 style="font-size:16px;font-weight:700;color:var(--text-primary);margin-bottom:12px;">📞 Get in Touch</h2>
      <p style="font-size:14px;color:var(--text-secondary);line-height:1.8;">
        Have questions or feedback? We'd love to hear from you!
      </p>
      <div style="display:flex;gap:10px;margin-top:14px;flex-wrap:wrap;">
        <a href="tel:+<?= fs_phone_e164(SUPPLIER_PHONE) ?>" style="display:inline-flex;align-items:center;gap:6px;padding:10px 18px;background:var(--green-light);color:var(--green-primary);border-radius:10px;font-size:13px;font-weight:600;text-decoration:none;">📞 <?= SUPPLIER_PHONE ?></a>
        <a href="https://wa.me/<?= fs_phone_e164(SUPPLIER_WHATSAPP) ?>" style="display:inline-flex;align-items:center;gap:6px;padding:10px 18px;background:#E8F5E9;color:#1A7D2E;border-radius:10px;font-size:13px;font-weight:600;text-decoration:none;">💬 WhatsApp</a>
        <a href="customer-support.php" style="display:inline-flex;align-items:center;gap:6px;padding:10px 18px;background:var(--bg);color:var(--text-secondary);border-radius:10px;font-size:13px;font-weight:600;text-decoration:none;">✉️ Feedback Form</a>
      </div>
    </div>
  </div>
</main>
<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
?>