<?php
/**
 * FreshSupply — my-account.php
 * Mobile-first Account hub with separate page navigation.
 * Pages: Hub (default), My Orders, Profile, Saved Addresses,
 *        Track Order, Customer Support, About, FAQ, Privacy Policy
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';

requirePublicLogin();

$user        = currentPublicUser();
$pageTitle   = 'My Account';
$pageScripts = ['assets/js/dashboard.js'];

$freshConfig = json_encode([
    'transport'         => TRANSPORT_FEE,
    'supplier_phone'    => SUPPLIER_PHONE,
    'supplier_whatsapp' => SUPPLIER_WHATSAPP,
    'edit_cutoff'       => ORDER_EDIT_CUTOFF,
    'user_type'         => 'public',
    'user_name'         => $user['name'],
    'user_email'        => $user['email'],
    'user_phone'        => $user['phone'],
    'user_id'           => $user['id'],
]);

ob_start();
?>
<style>
/* ── Page Navigation System ── */
.acc-pages { position: relative; overflow: hidden; min-height: 60vh; }
.acc-page {
  display: none;
  animation: accFadeIn 0.25s ease;
}
.acc-page.active { display: block; }
@keyframes accFadeIn {
  from { opacity: 0; transform: translateY(10px); }
  to { opacity: 1; transform: translateY(0); }
}

/* ── Hub Menu Cards ── */
.acc-hub-grid {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.acc-hub-card {
  display: flex;
  align-items: center;
  gap: 14px;
  background: var(--card-bg);
  border-radius: var(--radius-card);
  padding: 16px 18px;
  box-shadow: var(--shadow-card);
  border: 1.5px solid var(--border);
  cursor: pointer;
  transition: all 0.2s;
  text-decoration: none;
  color: var(--text-primary);
  -webkit-tap-highlight-color: transparent;
}
.acc-hub-card:active {
  transform: scale(0.98);
  border-color: var(--green-soft);
  background: #F6FBF6;
}
.acc-hub-card:hover { border-color: var(--green-soft); }
.acc-hub-icon {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 20px;
  flex-shrink: 0;
}
.acc-hub-info { flex: 1; min-width: 0; }
.acc-hub-title {
  font-size: 14px;
  font-weight: 600;
  color: var(--text-primary);
  margin-bottom: 2px;
}
.acc-hub-desc {
  font-size: 12px;
  color: var(--text-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.acc-hub-arrow {
  color: var(--text-muted);
  flex-shrink: 0;
  transition: transform 0.2s;
}
.acc-hub-card:active .acc-hub-arrow { transform: translateX(3px); }

/* ── Page Header with Back Button ── */
.acc-page-header {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 16px;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--border);
}
.acc-back-btn {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  border: 1.5px solid var(--border);
  background: var(--card-bg);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--text-secondary);
  transition: all 0.2s;
  flex-shrink: 0;
}
.acc-back-btn:active {
  transform: scale(0.9);
  background: var(--bg);
}
.acc-back-btn:hover { border-color: var(--green-soft); color: var(--green-primary); }
.acc-page-title {
  font-size: 16px;
  font-weight: 700;
  color: var(--text-primary);
  flex: 1;
}

/* ── User Welcome Header ── */
.acc-welcome {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 20px;
  padding: 16px 18px;
  background: linear-gradient(135deg, var(--green-primary), #1B5E20);
  border-radius: var(--radius-card);
  color: #fff;
}
.acc-avatar {
  width: 48px;
  height: 48px;
  border-radius: 50%;
  background: rgba(255,255,255,0.2);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 22px;
  font-weight: 700;
  flex-shrink: 0;
}
.acc-user-info { flex: 1; min-width: 0; }
.acc-user-name {
  font-size: 16px;
  font-weight: 700;
  margin-bottom: 2px;
}
.acc-user-detail {
  font-size: 12px;
  opacity: 0.85;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* ── Quick Stats Row ── */
.acc-stats {
  display: grid;
  grid-template-columns: 1fr 1fr 1fr;
  gap: 10px;
  margin-bottom: 20px;
}
.acc-stat {
  background: var(--card-bg);
  border-radius: 12px;
  padding: 14px 10px;
  text-align: center;
  box-shadow: var(--shadow-card);
  border: 1px solid var(--border);
}
.acc-stat-value {
  font-size: 20px;
  font-weight: 700;
  color: var(--green-primary);
}
.acc-stat-label {
  font-size: 10px;
  color: var(--text-muted);
  margin-top: 2px;
  font-weight: 500;
}

/* ── Existing dash styles kept for compatibility ── */
.dash-tabs { display: none; }
.dash-panel { display: block; }
.dash-panel.active { display: block; }
</style>

<?php
// Fetch stats for hub display
try {
    require_once BASEPATH . '/includes/db.php';
    $stats['total'] = (int)db()->query("SELECT COUNT(*) FROM orders WHERE hotel_id='" . publicOrderKey((int)$user['id']) . "'")->fetchColumn();
    $stats['delivered'] = (int)db()->query("SELECT COUNT(*) FROM orders WHERE hotel_id='" . publicOrderKey((int)$user['id']) . "' AND status='delivered'")->fetchColumn();
    $stats['pending'] = (int)db()->query("SELECT COUNT(*) FROM orders WHERE hotel_id='" . publicOrderKey((int)$user['id']) . "' AND (status='pending' OR status='confirmed' OR status='processing' OR status='out_for_delivery')")->fetchColumn();
} catch (Exception $e) {
    $stats = ['total'=>0, 'delivered'=>0, 'pending'=>0];
}
?>
<main class="page-wrapper" id="main-content">

  <!-- ══════════════════════════════════════════════ -->
  <!-- WELCOME HEADER -->
  <!-- ══════════════════════════════════════════════ -->
  <div class="acc-welcome">
    <div class="acc-avatar"><?= htmlspecialchars(strtoupper(substr($user['name'], 0, 1))) ?></div>
    <div class="acc-user-info">
      <div class="acc-user-name"><?= htmlspecialchars($user['name']) ?></div>
      <div class="acc-user-detail"><?= htmlspecialchars($user['phone']) ?> · <?= htmlspecialchars($user['email']) ?></div>
    </div>
    <a href="index.php" style="color:#fff;opacity:0.85;font-size:12px;font-weight:600;text-decoration:none;white-space:nowrap;display:flex;align-items:center;gap:4px;">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M12 5v14M5 12h14"/>
      </svg>
      Order
    </a>
  </div>

  <!-- ══════════════════════════════════════════════ -->
  <!-- PAGES CONTAINER -->
  <!-- ══════════════════════════════════════════════ -->
  <div class="acc-pages">

    <!-- ══ HUB (Default Page) ════════════════════ -->
    <div class="acc-page active" id="accHub">

      <div class="acc-stats" id="accStats">
        <div class="acc-stat">
          <div class="acc-stat-value" id="accStatOrders"><?= (int)$stats['total'] ?></div>
          <div class="acc-stat-label">Orders</div>
        </div>
        <div class="acc-stat">
          <div class="acc-stat-value" id="accStatDelivered"><?= (int)$stats['delivered'] ?></div>
          <div class="acc-stat-label">Delivered</div>
        </div>
        <div class="acc-stat">
          <div class="acc-stat-value" id="accStatPending"><?= (int)$stats['pending'] ?></div>
          <div class="acc-stat-label">Pending</div>
        </div>
      </div>

      <div class="acc-hub-grid">

        <div class="acc-hub-card" onclick="accNav('orders')">
          <div class="acc-hub-icon" style="background:#E8F5E9;color:#2E7D32;">📋</div>
          <div class="acc-hub-info">
            <div class="acc-hub-title">My Orders</div>
            <div class="acc-hub-desc">View order history &amp; track deliveries</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </div>

        <div class="acc-hub-card" onclick="accNav('track')">
          <div class="acc-hub-icon" style="background:#E3F2FD;color:#1565C0;">📍</div>
          <div class="acc-hub-info">
            <div class="acc-hub-title">Track Order</div>
            <div class="acc-hub-desc">Track any order by ID and phone</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </div>

        <div class="acc-hub-card" onclick="accNav('profile')">
          <div class="acc-hub-icon" style="background:#FFFBEB;color:#F59E0B;">👤</div>
          <div class="acc-hub-info">
            <div class="acc-hub-title">My Profile</div>
            <div class="acc-hub-desc">Manage personal information</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </div>

        <div class="acc-hub-card" onclick="accNav('addresses')">
          <div class="acc-hub-icon" style="background:#F3E5F5;color:#7B1FA2;">📍</div>
          <div class="acc-hub-info">
            <div class="acc-hub-title">Saved Addresses</div>
            <div class="acc-hub-desc">Manage delivery addresses</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </div>

        <div class="acc-hub-card" onclick="accNav('support')">
          <div class="acc-hub-icon" style="background:#E8F5E9;color:#2E7D32;">💬</div>
          <div class="acc-hub-info">
            <div class="acc-hub-title">Customer Support</div>
            <div class="acc-hub-desc">Call, WhatsApp, or send feedback</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </div>

        <div class="acc-hub-card" onclick="accNav('about')">
          <div class="acc-hub-icon" style="background:#F3F4F6;color:#6B7280;">ℹ️</div>
          <div class="acc-hub-info">
            <div class="acc-hub-title">About &amp; Help</div>
            <div class="acc-hub-desc">About us, FAQ, privacy policy</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </div>

      </div>
    </div>

    <!-- ══ MY ORDERS PAGE ════════════════════════ -->
    <div class="acc-page" id="accOrders">
      <div class="acc-page-header">
        <button class="acc-back-btn" onclick="accNav('hub')">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="15 18 9 12 15 6"/>
          </svg>
        </button>
        <div class="acc-page-title">My Orders</div>
      </div>
      <div class="dash-cutoff-notice" style="margin-bottom:14px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
        </svg>
        Orders can be cancelled within <strong>30 minutes</strong>.
        <a href="https://wa.me/<?= fs_phone_e164(SUPPLIER_WHATSAPP) ?>" style="color:var(--green-primary);font-weight:600;">Contact us</a> after that.
      </div>
      <div id="ordersContainer">
        <div class="dash-loading"><div class="dash-loading-spinner"></div><span>Loading your orders…</span></div>
      </div>
    </div>

    <!-- ══ TRACK ORDER PAGE ═══════════════════════ -->
    <div class="acc-page" id="accTrack">
      <div class="acc-page-header">
        <button class="acc-back-btn" onclick="accNav('hub')">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="15 18 9 12 15 6"/>
          </svg>
        </button>
        <div class="acc-page-title">Track Order</div>
      </div>
      <div id="accTrackContent">
        <div style="background:var(--card-bg);border-radius:var(--radius-card);padding:20px;box-shadow:var(--shadow-card);">
          <p style="font-size:13px;color:var(--text-secondary);margin-bottom:14px;">Enter your Order ID and Phone number to track any order.</p>
          <div class="form-group">
            <label class="form-label" for="accTrackId">Order ID</label>
            <input type="text" class="form-control" id="accTrackId" placeholder="e.g. ORD-XXXXXX">
          </div>
          <div class="form-group">
            <label class="form-label" for="accTrackPhone">Phone Number</label>
            <input type="tel" class="form-control" id="accTrackPhone" placeholder="10-digit mobile number">
          </div>
          <button class="submit-btn" onclick="doAccTrack()" style="height:46px;font-size:14px;">Track Order</button>
          <div id="accTrackResult" style="margin-top:14px;"></div>
        </div>
      </div>
    </div>

    <!-- ══ PROFILE PAGE ══════════════════════════ -->
    <div class="acc-page" id="accProfile">
      <div class="acc-page-header">
        <button class="acc-back-btn" onclick="accNav('hub')">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="15 18 9 12 15 6"/>
          </svg>
        </button>
        <div class="acc-page-title">My Profile</div>
      </div>
      <div id="profileMsg" class="profile-msg"></div>
      <div class="profile-card">
        <div class="profile-card-header">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
          </svg>
          Personal Information
        </div>
        <div class="profile-form-grid">
          <div class="pf-group">
            <label class="pf-label" for="pfName">Full Name</label>
            <input type="text" class="pf-input" id="pfName" value="<?= htmlspecialchars($user['name']) ?>" placeholder="Your full name" maxlength="100">
          </div>
          <div class="pf-group">
            <label class="pf-label" for="pfEmail">Email Address</label>
            <input type="email" class="pf-input" id="pfEmail" value="<?= htmlspecialchars($user['email']) ?>" placeholder="your@email.com" maxlength="200">
          </div>
          <div class="pf-group">
            <label class="pf-label" for="pfPhone">Phone Number</label>
            <input type="tel" class="pf-input" id="pfPhone" value="<?= htmlspecialchars($user['phone']) ?>" placeholder="10-digit mobile number" maxlength="15">
          </div>
        </div>
        <div class="pf-actions">
          <button class="pf-save-btn" onclick="saveProfile()">
            <span id="pfSaveText">Save Changes</span>
            <div class="spinner" id="pfSpinner"></div>
          </button>
        </div>
      </div>
    </div>

    <!-- ══ ADDRESSES PAGE ════════════════════════ -->
    <div class="acc-page" id="accAddresses">
      <div class="acc-page-header">
        <button class="acc-back-btn" onclick="accNav('hub')">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="15 18 9 12 15 6"/>
          </svg>
        </button>
        <div class="acc-page-title">Saved Addresses</div>
        <button class="dash-new-order-btn" style="border:none;font-family:Poppins,sans-serif;padding:6px 14px;font-size:12px;height:34px;" onclick="showAddressForm()">+ Add</button>
      </div>

      <div class="inline-addr-form" id="addrForm">
        <div class="addr-form-title" id="addrFormTitle">Add Address</div>
        <input type="hidden" id="addrId" value="">
        <div class="edit-field-group">
          <label class="edit-label">Label</label>
          <select class="edit-select" id="addrLabel">
            <option value="Home">🏠 Home</option>
            <option value="Office">🏢 Office</option>
            <option value="Other">📍 Other</option>
          </select>
        </div>
        <div class="edit-field-group">
          <label class="edit-label">Full Name (Recipient) *</label>
          <input class="edit-input" type="text" id="addrFullName" placeholder="Recipient full name" maxlength="100">
        </div>
        <div class="edit-field-group">
          <label class="edit-label">Address Line 1 *</label>
          <input class="edit-input" type="text" id="addrLine1" placeholder="House/Flat/Apartment No. and Building Name" maxlength="255">
        </div>
        <div class="edit-field-group">
          <label class="edit-label">Address Line 2</label>
          <input class="edit-input" type="text" id="addrLine2" placeholder="Street Name, Area, or Locality" maxlength="255">
        </div>
        <div class="inline-addr-grid">
          <div class="edit-field-group">
            <label class="edit-label">City / Town *</label>
            <input class="edit-input" type="text" id="addrCity" placeholder="City" maxlength="100">
          </div>
          <div class="edit-field-group">
            <label class="edit-label">State *</label>
            <select class="edit-select" id="addrState">
              <option value="">Select State</option>
              <option value="Andhra Pradesh">Andhra Pradesh</option>
              <option value="Arunachal Pradesh">Arunachal Pradesh</option>
              <option value="Assam">Assam</option>
              <option value="Bihar">Bihar</option>
              <option value="Chhattisgarh">Chhattisgarh</option>
              <option value="Goa">Goa</option>
              <option value="Gujarat">Gujarat</option>
              <option value="Haryana">Haryana</option>
              <option value="Himachal Pradesh">Himachal Pradesh</option>
              <option value="Jharkhand">Jharkhand</option>
              <option value="Karnataka">Karnataka</option>
              <option value="Kerala">Kerala</option>
              <option value="Madhya Pradesh">Madhya Pradesh</option>
              <option value="Maharashtra">Maharashtra</option>
              <option value="Manipur">Manipur</option>
              <option value="Meghalaya">Meghalaya</option>
              <option value="Mizoram">Mizoram</option>
              <option value="Nagaland">Nagaland</option>
              <option value="Odisha">Odisha</option>
              <option value="Punjab">Punjab</option>
              <option value="Rajasthan">Rajasthan</option>
              <option value="Sikkim">Sikkim</option>
              <option value="Tamil Nadu">Tamil Nadu</option>
              <option value="Telangana">Telangana</option>
              <option value="Tripura">Tripura</option>
              <option value="Uttar Pradesh">Uttar Pradesh</option>
              <option value="Uttarakhand">Uttarakhand</option>
              <option value="West Bengal">West Bengal</option>
              <option value="Delhi">Delhi</option>
            </select>
          </div>
        </div>
        <div class="inline-addr-grid">
          <div class="edit-field-group">
            <label class="edit-label">PIN Code *</label>
            <input class="edit-input" type="text" id="addrPincode" placeholder="6-digit pincode" maxlength="6" pattern="[0-9]{6}">
          </div>
          <div class="edit-field-group">
            <label class="edit-label">Phone (for delivery)</label>
            <input class="edit-input" type="tel" id="addrPhone" placeholder="Optional" maxlength="15">
          </div>
        </div>
        <div class="edit-field-group" style="display:flex;align-items:center;gap:10px;">
          <input type="checkbox" id="addrDefault" style="width:18px;height:18px;cursor:pointer;">
          <label for="addrDefault" style="font-size:13px;color:var(--text-secondary);cursor:pointer;">Set as default address</label>
        </div>
        <div class="form-actions">
          <button class="btn-cancel" onclick="hideAddressForm()">Cancel</button>
          <button class="btn-save" id="addrSaveBtn" onclick="saveAddress()">
            <span id="addrSaveTxt">Save Address</span>
            <div class="spinner" id="addrSpinner" style="width:14px;height:14px;"></div>
          </button>
        </div>
      </div>

      <div id="addressesContainer">
        <div class="dash-loading"><div class="dash-loading-spinner"></div><span>Loading addresses…</span></div>
      </div>
    </div>

    <!-- ══ CUSTOMER SUPPORT PAGE ══════════════════ -->
    <div class="acc-page" id="accSupport">
      <div class="acc-page-header">
        <button class="acc-back-btn" onclick="accNav('hub')">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="15 18 9 12 15 6"/>
          </svg>
        </button>
        <div class="acc-page-title">Customer Support</div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:16px;">
        <a href="tel:+<?= fs_phone_e164(SUPPLIER_PHONE) ?>" style="background:var(--card-bg);border-radius:var(--radius-card);padding:18px;box-shadow:var(--shadow-card);text-align:center;text-decoration:none;">
          <div style="font-size:32px;margin-bottom:6px;">📞</div>
          <div style="font-size:13px;font-weight:600;color:var(--text-primary);">Call Us</div>
          <div style="font-size:12px;color:var(--text-muted);"><?= SUPPLIER_PHONE ?></div>
        </a>
        <a href="https://wa.me/<?= fs_phone_e164(SUPPLIER_WHATSAPP) ?>" style="background:var(--card-bg);border-radius:var(--radius-card);padding:18px;box-shadow:var(--shadow-card);text-align:center;text-decoration:none;">
          <div style="font-size:32px;margin-bottom:6px;">💬</div>
          <div style="font-size:13px;font-weight:600;color:var(--text-primary);">WhatsApp</div>
          <div style="font-size:12px;color:var(--text-muted);">Chat with us</div>
        </a>
      </div>
      <div style="background:var(--card-bg);border-radius:var(--radius-card);padding:18px;box-shadow:var(--shadow-card);">
        <h3 style="font-size:14px;font-weight:700;color:var(--text-primary);margin-bottom:12px;">✉️ Send Feedback</h3>
        <form action="customer-support.php" method="POST" target="_blank">
          <input type="hidden" name="submit_feedback" value="1">
          <div class="form-group">
            <label class="form-label" for="accFbName">Name</label>
            <input type="text" class="form-control" name="fb_name" id="accFbName" required placeholder="Your name">
          </div>
          <div class="form-group">
            <label class="form-label" for="accFbEmail">Email</label>
            <input type="email" class="form-control" name="fb_email" id="accFbEmail" required placeholder="your@email.com">
          </div>
          <div class="form-group">
            <label class="form-label" for="accFbMsg">Message</label>
            <textarea class="form-control" name="fb_message" id="accFbMsg" required style="height:80px;" placeholder="How can we help?"></textarea>
          </div>
          <button type="submit" class="submit-btn" style="height:44px;font-size:13px;">Send Feedback</button>
        </form>
      </div>
    </div>

    <!-- ══ ABOUT & HELP PAGE ══════════════════════ -->
    <div class="acc-page" id="accAbout">
      <div class="acc-page-header">
        <button class="acc-back-btn" onclick="accNav('hub')">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="15 18 9 12 15 6"/>
          </svg>
        </button>
        <div class="acc-page-title">About &amp; Help</div>
      </div>
      <div class="acc-hub-grid">
        <a href="about.php" class="acc-hub-card">
          <div class="acc-hub-icon" style="background:#E8F5E9;color:#2E7D32;">🌿</div>
          <div class="acc-hub-info">
            <div class="acc-hub-title">About FreshSupply</div>
            <div class="acc-hub-desc">Our story, mission, and values</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
        </a>
        <a href="faq.php" class="acc-hub-card">
          <div class="acc-hub-icon" style="background:#FFFBEB;color:#F59E0B;">❓</div>
          <div class="acc-hub-info">
            <div class="acc-hub-title">FAQ</div>
            <div class="acc-hub-desc">Frequently asked questions</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
        </a>
        <a href="privacy-policy.php" class="acc-hub-card">
          <div class="acc-hub-icon" style="background:#F3E5F5;color:#7B1FA2;">🔒</div>
          <div class="acc-hub-info">
            <div class="acc-hub-title">Privacy Policy</div>
            <div class="acc-hub-desc">How we protect your data</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
        </a>
        <a href="customer-support.php" class="acc-hub-card">
          <div class="acc-hub-icon" style="background:#E8F5E9;color:#2E7D32;">💬</div>
          <div class="acc-hub-info">
            <div class="acc-hub-title">Contact Us</div>
            <div class="acc-hub-desc">Full feedback form &amp; support</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
        </a>
      </div>
    </div>

  </div>
</main>

<!-- ══ CANCEL ORDER DIALOG ════════════════════════════════════ -->
<div class="fs-dialog-backdrop" id="cancelOrderBackdrop" onclick="closeCancelDialog()"></div>
<div class="fs-dialog" id="cancelOrderDialog">
  <div class="fs-dialog-icon" style="background:#FEF2F2;">
    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>
    </svg>
  </div>
  <h3 class="fs-dialog-title">Cancel this order?</h3>
  <p class="fs-dialog-msg">This order will be marked as cancelled and the supplier will be notified. This cannot be undone.</p>
  <div class="fs-dialog-actions">
    <button class="fs-dialog-btn fs-dialog-cancel" onclick="closeCancelDialog()">Keep Order</button>
    <button class="fs-dialog-btn fs-dialog-confirm" id="cancelConfirmBtn" onclick="doCancelOrder()">Yes, Cancel It</button>
  </div>
</div>

<!-- ══ RATE ORDER DIALOG ═════════════════════════════════════ -->
<div class="fs-dialog-backdrop" id="rateDialogBackdrop" onclick="closeRateDialog()"></div>
<div class="fs-dialog" id="rateDialog" style="max-width:400px;">
  <div class="fs-dialog-icon" style="background:#FFFBEB;">
    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#F59E0B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
    </svg>
  </div>
  <h3 class="fs-dialog-title">Rate Your Delivery</h3>
  <p class="fs-dialog-msg" id="rateDialogOrderId" style="font-size:12px;color:var(--text-muted);margin-bottom:12px;"></p>
  
  <!-- Star Rating -->
  <div style="text-align:center;margin-bottom:16px;">
    <div style="display:flex;justify-content:center;gap:6px;" id="rateStars">
      <span class="rate-star" data-star="1" onclick="setRating(1)" onmouseenter="hoverStar(1)" onmouseleave="unhoverStar()" style="font-size:36px;cursor:pointer;transition:0.15s;color:#D1D5DB;line-height:1;">★</span>
      <span class="rate-star" data-star="2" onclick="setRating(2)" onmouseenter="hoverStar(2)" onmouseleave="unhoverStar()" style="font-size:36px;cursor:pointer;transition:0.15s;color:#D1D5DB;line-height:1;">★</span>
      <span class="rate-star" data-star="3" onclick="setRating(3)" onmouseenter="hoverStar(3)" onmouseleave="unhoverStar()" style="font-size:36px;cursor:pointer;transition:0.15s;color:#D1D5DB;line-height:1;">★</span>
      <span class="rate-star" data-star="4" onclick="setRating(4)" onmouseenter="hoverStar(4)" onmouseleave="unhoverStar()" style="font-size:36px;cursor:pointer;transition:0.15s;color:#D1D5DB;line-height:1;">★</span>
      <span class="rate-star" data-star="5" onclick="setRating(5)" onmouseenter="hoverStar(5)" onmouseleave="unhoverStar()" style="font-size:36px;cursor:pointer;transition:0.15s;color:#D1D5DB;line-height:1;">★</span>
    </div>
    <div style="font-size:12px;color:var(--text-muted);margin-top:4px;" id="rateLabel">Tap a star to rate</div>
  </div>
  
  <!-- Review Textarea -->
  <div class="form-group">
    <label class="form-label" for="rateReview" style="font-size:12px;">Your Review (optional)</label>
    <textarea class="form-control" id="rateReview" placeholder="How was the quality? Any feedback for us?" style="height:70px;resize:none;"></textarea>
  </div>
  
  <input type="hidden" id="rateOrderId" value="">
  
  <div class="fs-dialog-actions">
    <button class="fs-dialog-btn fs-dialog-cancel" onclick="closeRateDialog()">Cancel</button>
    <button class="fs-dialog-btn fs-dialog-confirm" id="rateSubmitBtn" onclick="submitRating()" style="background:#F59E0B;">
      <span id="rateSubmitText">Submit Rating</span>
      <div class="spinner" id="rateSubmitSpinner" style="width:14px;height:14px;display:none;"></div>
    </button>
  </div>
</div>

<!-- ══ DELETE ADDRESS DIALOG ══════════════════════════════════ -->
<div class="fs-dialog-backdrop" id="deleteAddrBackdrop" onclick="closeDeleteAddrDialog()"></div>
<div class="fs-dialog" id="deleteAddrDialog">
  <div class="fs-dialog-icon" style="background:#FEF2F2;">
    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
    </svg>
  </div>
  <h3 class="fs-dialog-title">Delete Address?</h3>
  <p class="fs-dialog-msg">This address will be permanently removed. This action cannot be undone.</p>
  <div class="fs-dialog-actions">
    <button class="fs-dialog-btn fs-dialog-cancel" onclick="closeDeleteAddrDialog()">Keep Address</button>
    <button class="fs-dialog-btn fs-dialog-confirm" id="deleteAddrConfirmBtn" onclick="doDeleteAddress()" style="background:#DC2626;">Yes, Delete</button>
  </div>
</div>

<script>
window.FRESH_CONFIG = <?= $freshConfig ?>;

// ── Page Navigation System ─────────────────────────────────
function accNav(page) {
  // Hide all pages
  document.querySelectorAll('.acc-page').forEach(p => p.classList.remove('active'));
  // Show target page
  const target = document.getElementById('acc' + page.charAt(0).toUpperCase() + page.slice(1));
  if (target) target.classList.add('active');
  // Update URL hash
  if (page === 'hub') {
    history.replaceState(null, '', window.location.pathname);
  } else {
    history.replaceState(null, '', '#acc-' + page);
  }
  // Scroll to top
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

// ── Check URL hash on load ─────────────────────────────────
(function() {
  const hash = window.location.hash;
  if (hash && hash.startsWith('#acc-')) {
    const page = hash.replace('#acc-', '');
    accNav(page);
  }
})();

// ── Track Order within Account (inline results) ─────────────
async function doAccTrack() {
  const orderId = document.getElementById('accTrackId').value.trim();
  const phone = document.getElementById('accTrackPhone').value.trim();
  const result = document.getElementById('accTrackResult');

  if (!orderId || !phone) {
    result.innerHTML = '<div style="background:#FEF2F2;color:#E53935;padding:10px 14px;border-radius:10px;font-size:13px;">Please enter both Order ID and Phone number.</div>';
    return;
  }

  result.innerHTML = '<div style="text-align:center;padding:20px;color:var(--text-muted);font-size:13px;"><div class="dash-loading-spinner"></div><br>Looking up order…</div>';

  try {
    const res = await fetch(fsUrl('api/orders.php?action=history'));
    const data = await res.json();
    if (!data.success || !data.orders) {
      result.innerHTML = '<div style="background:#FEF2F2;color:#E53935;padding:10px 14px;border-radius:10px;font-size:13px;">Could not retrieve order data. Please try again.</div>';
      return;
    }
    const order = data.orders.find(o => o.order_id === orderId);
    if (!order) {
      result.innerHTML = '<div style="background:#FEF2F2;color:#E53935;padding:10px 14px;border-radius:10px;font-size:13px;">Order not found with this Order ID and Phone number.</div>';
      return;
    }

    // ── Build inline order tracking card ──
    const STATUS_ORDER = ['pending', 'confirmed', 'processing', 'out_for_delivery', 'delivered'];
    const STATUS_META = {
      pending:          { label: 'Pending',          color: '#F59E0B', bg: '#FFFBEB', icon: '\u23F3' },
      confirmed:        { label: 'Confirmed',        color: '#2E7D32', bg: '#E8F5E9', icon: '\u2705' },
      processing:       { label: 'Processing',       color: '#1565C0', bg: '#E3F2FD', icon: '\uD83D\uDD04' },
      out_for_delivery: { label: 'Out for Delivery', color: '#7B1FA2', bg: '#F3E5F5', icon: '\uD83D\uDE9A' },
      delivered:        { label: 'Delivered',        color: '#6B7280', bg: '#F3F4F6', icon: '\uD83D\uDCE6' },
      failed:           { label: 'Failed',           color: '#E53935', bg: '#FEF2F2', icon: '\u274C' },
      cancelled:        { label: 'Cancelled',        color: '#E53935', bg: '#FEF2F2', icon: '\u2715' },
    };

    const s = order.status || 'pending';
    const sc = STATUS_META[s] || STATUS_META.pending;
    const items = Array.isArray(order.items) ? order.items : [];
    const currentIdx = STATUS_ORDER.indexOf(s);
    const isFailed = s === 'failed' || s === 'cancelled';
    const isCancelled = s === 'cancelled';

    // Status pipeline steps
    const steps = [
      ['confirmed', 'Confirmed'],
      ['processing', 'Processing'],
      ['out_for_delivery', 'Out for Delivery'],
      ['delivered', 'Delivered'],
    ];

    let pipelineHtml = !isFailed && currentIdx >= 0
      ? `<div style="display:flex;align-items:center;gap:0;margin-bottom:16px;padding:8px 0;">
          ${steps.map((step, i) => {
            const stepIdx = STATUS_ORDER.indexOf(step[0]);
            const done = stepIdx <= currentIdx;
            return `<div style="flex:1;text-align:center;">
              <div style="width:30px;height:30px;border-radius:50%;margin:0 auto 3px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;${done ? 'background:#2E7D32;color:#fff;' : 'background:#F3F4F6;color:#9CA3AF;'}">${done ? '\u2713' : (i+1)}</div>
              <div style="font-size:9px;color:${done ? '#2E7D32' : '#9CA3AF'};font-weight:500;">${step[1]}</div>
            </div>${i < steps.length - 1 ? `<div style="flex:0.4;height:2px;background:${done ? '#2E7D32' : '#E5E7EB'};margin-bottom:17px;"></div>` : ''}`;
          }).join('')}</div>`
      : (isCancelled
        ? '<div style="background:#FEF2F2;color:#E53935;padding:8px 14px;border-radius:8px;font-size:12px;font-weight:600;margin-bottom:14px;text-align:center;">\u2715 Order Cancelled</div>'
        : '<div style="background:#FEF2F2;color:#E53935;padding:8px 14px;border-radius:8px;font-size:12px;font-weight:600;margin-bottom:14px;text-align:center;">\u274C Order Failed</div>');

    // Items table
    let itemsHtml = '';
    if (items.length > 0) {
      itemsHtml = `<table style="width:100%;border-collapse:collapse;font-size:13px;margin-top:12px;">
        <thead><tr style="border-bottom:1px solid var(--border);">
          <th style="text-align:left;padding:6px 4px;color:var(--text-muted);font-weight:500;">Item</th>
          <th style="text-align:center;padding:6px 4px;color:var(--text-muted);font-weight:500;">Qty</th>
          <th style="text-align:right;padding:6px 4px;color:var(--text-muted);font-weight:500;">Price</th>
          <th style="text-align:right;padding:6px 4px;color:var(--text-muted);font-weight:500;">Total</th>
        </tr></thead>
        <tbody>${items.map(itm => {
          const name = esc(itm.name || 'Unknown');
          const qty = parseFloat(itm.qty || 0);
          const unit = esc(itm.unit || 'Kg');
          const price = parseFloat(itm.price || 0);
          const lineTotal = qty * price;
          return `<tr style="border-bottom:1px solid var(--bg);">
            <td style="padding:8px 4px;font-weight:600;">${name}</td>
            <td style="text-align:center;padding:8px 4px;color:var(--text-secondary);">${qty} ${unit}</td>
            <td style="text-align:right;padding:8px 4px;color:var(--text-secondary);">\u20B9${Number(price).toLocaleString('en-IN')}</td>
            <td style="text-align:right;padding:8px 4px;font-weight:700;">\u20B9${Number(lineTotal).toLocaleString('en-IN')}</td>
          </tr>`;
        }).join('')}</tbody></table>`;
    }

    const orderDate = order.delivery_date
      ? new Date(order.delivery_date + 'T00:00:00').toLocaleDateString('en-IN', { weekday:'short', day:'numeric', month:'short', year:'numeric' })
      : '\u2014';

    result.innerHTML = `
      <div style="margin-top:16px;background:var(--card-bg);border-radius:14px;padding:20px;box-shadow:var(--shadow-card);">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;flex-wrap:wrap;gap:8px;">
          <div>
            <div style="font-size:11px;color:var(--text-muted);">Order ID</div>
            <div style="font-size:15px;font-weight:700;">${esc(order.order_id)}</div>
          </div>
          <span style="background:${sc.bg};color:${sc.color};padding:4px 12px;border-radius:20px;font-size:12px;font-weight:600;">${sc.icon} ${sc.label}</span>
        </div>
        ${pipelineHtml}
        <div style="border-top:1px solid var(--border);padding-top:12px;">
          <div style="display:flex;justify-content:space-between;padding:4px 0;font-size:13px;">
            <span style="color:var(--text-secondary);">Delivery Date</span>
            <span style="font-weight:600;">${orderDate}</span>
          </div>
          ${order.delivery_address ? `<div style="display:flex;justify-content:space-between;padding:4px 0;font-size:13px;">
            <span style="color:var(--text-secondary);">Address</span>
            <span style="font-weight:600;text-align:right;max-width:220px;">${esc(order.delivery_address)}</span>
          </div>` : ''}
          <div style="display:flex;justify-content:space-between;padding:4px 0;font-size:13px;border-top:1px solid var(--border);margin-top:4px;padding-top:8px;">
            <span style="color:var(--text-secondary);">Total</span>
            <span style="font-weight:700;color:#2E7D32;font-size:16px;">\u20B9${Number(order.total).toLocaleString('en-IN')}</span>
          </div>
        </div>
        ${itemsHtml}
        ${order.failure_reason ? `<div style="background:#FEF2F2;color:#E53935;padding:8px 12px;border-radius:8px;font-size:12px;margin-top:12px;"><strong>Reason:</strong> ${esc(order.failure_reason)}</div>` : ''}
      </div>`;
  } catch (e) {
    result.innerHTML = '<div style="background:#FEF2F2;color:#E53935;padding:10px 14px;border-radius:10px;font-size:13px;">Network error. Please try again.</div>';
  }
}
</script>

<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
?>