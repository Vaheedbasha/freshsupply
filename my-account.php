<?php
/**
 * FreshSupply, my-account.php
 * Mobile-first Account hub with separate page navigation.
 * Members: Hub (default), My Orders, Profile, Saved Addresses, help links.
 * Guests: log in, track an order, help links.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';

$user        = currentPublicUser();   // null for a guest
$pageTitle   = $user ? 'My Account' : 'Account';
$pageScripts = $user ? ['assets/js/fs-upi.js', 'assets/js/dashboard.js'] : [];

$freshConfig = !$user ? '{}' : json_encode([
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
  background: var(--fs-surface-2);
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
  background: var(--fs-header);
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
  border: 1px solid var(--border);
}
.acc-stat-value {
  font-size: 20px;
  font-weight: 700;
  color: var(--green-primary);
}
.acc-stat-label {
  font-size: 12px;
  color: var(--text-muted);
  margin-top: 2px;
  font-weight: 500;
}

/* ── Existing dash styles kept for compatibility ── */
.dash-tabs { display: none; }
.dash-panel { display: block; }
.dash-panel.active { display: block; }
</style>

<?php if (!$user): /* ── guest: log in, track an order, help ── */ ?>
<main class="page-wrapper acc-narrow" id="main-content">
  <div class="acc-welcome">
    <div class="acc-avatar" aria-hidden="true">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
    </div>
    <div class="acc-user-info">
      <h1 class="acc-user-name">Guest</h1>
      <div class="acc-guest-note">Log in to see your orders and save addresses.</div>
    </div>
  </div>
  <a href="login.php" class="acc-login-btn">Log in or sign up</a>
  <?php $guest = true; include __DIR__ . '/components/account-links.php'; ?>
</main>
<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
exit;
endif;

// Fetch stats for hub display
try {
    require_once BASEPATH . '/includes/db.php';
    $cnt = function (string $extra = '') use ($user): int {
        $q = db()->prepare('SELECT COUNT(*) FROM orders WHERE hotel_id = ?' . $extra);
        $q->execute([publicOrderKey((int)$user['id'])]);
        return (int)$q->fetchColumn();
    };
    $stats['total']     = $cnt();
    $stats['delivered'] = $cnt(" AND status='delivered'");
    $stats['pending']   = $cnt(" AND status IN ('pending','confirmed','processing','out_for_delivery')");
} catch (Exception $e) {
    $stats = ['total'=>0, 'delivered'=>0, 'pending'=>0];
}
?>
<main class="page-wrapper" id="main-content">

  <!-- ══════════════════════════════════════════════ -->
  <!-- PAGES CONTAINER -->
  <!-- ══════════════════════════════════════════════ -->
  <div class="acc-pages">

    <!-- ══ HUB (Default Page) ════════════════════ -->
    <div class="acc-page active" id="accHub">

      <h1 class="acc-hello">Hi, <?= htmlspecialchars($user['name']) ?></h1>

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
          <div class="acc-stat-label">In progress</div>
        </div>
      </div>

      <div class="acc-hub-grid">

        <div class="acc-hub-card" onclick="accNav('orders')">
          <div class="acc-hub-info">
            <div class="acc-hub-title">My Orders</div>
            <div class="acc-hub-desc">View order history &amp; track deliveries</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </div>

        <div class="acc-hub-card" onclick="accNav('profile')">
          <div class="acc-hub-info">
            <div class="acc-hub-title">My Profile</div>
            <div class="acc-hub-desc">Manage personal information</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </div>

        <div class="acc-hub-card" onclick="accNav('addresses')">
          <div class="acc-hub-info">
            <div class="acc-hub-title">Saved Addresses</div>
            <div class="acc-hub-desc">Manage delivery addresses</div>
          </div>
          <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </div>

      </div>

      <?php $guest = false; include __DIR__ . '/components/account-links.php'; ?>

      <button type="button" class="acc-logout d-md-none" onclick="openLogoutModal()">Log out</button>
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
        <span><span>You can cancel an order for 30 minutes after placing it.</span> <span>Later, message us:</span> <a href="https://wa.me/<?= fs_phone_e164(SUPPLIER_WHATSAPP) ?>" style="color:var(--green-primary);font-weight:600;">Contact us</a></span>
      </div>
      <div id="ordersContainer">
        <div class="dash-loading"><div class="dash-loading-spinner"></div><span>Loading your orders…</span></div>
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
            <input type="email" class="pf-input" id="pfEmail" value="<?= htmlspecialchars($user['email']) ?>" data-orig="<?= htmlspecialchars($user['email']) ?>" placeholder="your@email.com" maxlength="150" autocomplete="email" oninput="pfEmailChanged()">
          </div>
          <div class="pf-group" id="pfEmailPwGroup" style="display:none;">
            <label class="pf-label" for="pfEmailPw">Current password <span class="pf-hint">(needed to change your email)</span></label>
            <input type="password" class="pf-input" id="pfEmailPw" autocomplete="current-password" maxlength="72">
          </div>
          <div class="pf-group">
            <label class="pf-label" for="pfPhone">Phone Number</label>
            <input type="tel" class="pf-input" id="pfPhone" value="<?= htmlspecialchars($user['phone']) ?>" placeholder="10-digit mobile number" maxlength="15">
          </div>
        </div>
        <div class="pf-actions">
          <button class="pf-save-btn" id="pfSaveBtn" onclick="saveProfile()">
            <span id="pfSaveText">Save Changes</span>
            <div class="spinner" id="pfSpinner"></div>
          </button>
        </div>
      </div>
      <button type="button" class="pf-link-row" onclick="accNav('security')">
        <span><strong>Password &amp; account</strong><small>Change your password or delete your account</small></span>
        <svg class="acc-hub-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
      </button>
    </div>

    <!-- ══ PASSWORD AND ACCOUNT (also on the Profile page) ═══ -->
    <div class="acc-page" id="accSecurity">
      <div class="acc-page-header">
        <button class="acc-back-btn" onclick="accNav('profile')" aria-label="Back">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="15 18 9 12 15 6"/>
          </svg>
        </button>
        <div class="acc-page-title">Password &amp; account</div>
      </div>

      <div class="profile-card" id="pwCard">
        <div class="profile-card-header">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
          Change password
        </div>
        <div id="pwMsg" class="profile-msg" role="status"></div>
        <div class="profile-form-grid">
          <div class="pf-group">
            <label class="pf-label" for="pwCurrent">Current password</label>
            <input type="password" class="pf-input" id="pwCurrent" autocomplete="current-password" maxlength="72">
          </div>
          <div class="pf-group">
            <label class="pf-label" for="pwNew">New password <span class="pf-hint">(at least 8 characters)</span></label>
            <input type="password" class="pf-input" id="pwNew" autocomplete="new-password" minlength="8" maxlength="72">
          </div>
        </div>
        <p class="pf-note">Changing your password signs you out on your other phones and computers.</p>
        <div class="pf-actions">
          <button class="pf-save-btn" id="pwBtn" onclick="changePassword()">
            <span id="pwBtnText">Update password</span>
            <div class="spinner" id="pwSpinner"></div>
          </button>
        </div>
      </div>

      <div class="profile-card pf-danger" id="delCard">
        <div class="profile-card-header">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/></svg>
          Delete account
        </div>
        <p class="pf-note" style="margin-top:0;">Permanently remove your account. This cannot be undone.</p>
        <button type="button" class="pf-danger-btn" id="delOpenBtn" onclick="toggleDelete(true)">Delete my account</button>
        <div id="delPanel" style="display:none;">
          <ul class="pf-list">
            <li><strong>Removed:</strong> your profile, saved addresses and reviews.</li>
            <li><strong>Kept:</strong> past orders, as shop records for delivery and tax. They are no longer linked to you.</li>
            <li>You can sign up again later with the same email.</li>
          </ul>
          <div id="delMsg" class="profile-msg" role="alert"></div>
          <div class="pf-group">
            <label class="pf-label" for="delPassword">Enter your password to confirm</label>
            <input type="password" class="pf-input" id="delPassword" autocomplete="current-password" maxlength="72">
          </div>
          <div class="pf-actions pf-actions-split">
            <button type="button" class="pf-cancel-btn" onclick="toggleDelete(false)">Cancel</button>
            <button type="button" class="pf-danger-btn pf-danger-solid" id="delBtn" onclick="deleteAccount()">
              <span id="delBtnText">Delete forever</span>
              <div class="spinner" id="delSpinner"></div>
            </button>
          </div>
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
        <button class="dash-new-order-btn" style="border:none;font-family:inherit;padding:6px 14px;font-size:12px;height:34px;" onclick="showAddressForm()">+ Add</button>
      </div>

      <div class="inline-addr-form" id="addrForm">
        <div class="addr-form-title" id="addrFormTitle">Add Address</div>
        <input type="hidden" id="addrId" value="">
        <div class="edit-field-group">
          <label class="edit-label">Label</label>
          <select class="edit-select" id="addrLabel">
            <option value="Home">Home</option>
            <option value="Office">Office</option>
            <option value="Other">Other</option>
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

  </div>
</main>

<!-- ══ CANCEL ORDER DIALOG ════════════════════════════════════ -->
<div class="fs-dialog-backdrop" id="cancelOrderBackdrop" onclick="closeCancelDialog()"></div>
<div class="fs-dialog" id="cancelOrderDialog">
  <div class="fs-dialog-icon" style="background:var(--fs-danger-bg);">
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
  <div class="fs-dialog-icon" style="background:#F6E7D0;">
    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#B85C0A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
    </svg>
  </div>
  <h3 class="fs-dialog-title">Rate Your Delivery</h3>
  <p class="fs-dialog-msg" id="rateDialogOrderId" style="font-size:12px;color:var(--text-muted);margin-bottom:12px;"></p>
  
  <!-- Star Rating -->
  <div style="text-align:center;margin-bottom:16px;">
    <div style="display:flex;justify-content:center;gap:6px;" id="rateStars">
      <span class="rate-star" data-star="1" onclick="setRating(1)" onmouseenter="hoverStar(1)" onmouseleave="unhoverStar()" style="font-size:36px;cursor:pointer;transition:0.15s;color:var(--fs-ink-3);line-height:1;">★</span>
      <span class="rate-star" data-star="2" onclick="setRating(2)" onmouseenter="hoverStar(2)" onmouseleave="unhoverStar()" style="font-size:36px;cursor:pointer;transition:0.15s;color:var(--fs-ink-3);line-height:1;">★</span>
      <span class="rate-star" data-star="3" onclick="setRating(3)" onmouseenter="hoverStar(3)" onmouseleave="unhoverStar()" style="font-size:36px;cursor:pointer;transition:0.15s;color:var(--fs-ink-3);line-height:1;">★</span>
      <span class="rate-star" data-star="4" onclick="setRating(4)" onmouseenter="hoverStar(4)" onmouseleave="unhoverStar()" style="font-size:36px;cursor:pointer;transition:0.15s;color:var(--fs-ink-3);line-height:1;">★</span>
      <span class="rate-star" data-star="5" onclick="setRating(5)" onmouseenter="hoverStar(5)" onmouseleave="unhoverStar()" style="font-size:36px;cursor:pointer;transition:0.15s;color:var(--fs-ink-3);line-height:1;">★</span>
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
    <button class="fs-dialog-btn fs-dialog-confirm" id="rateSubmitBtn" onclick="submitRating()" style="background:#B85C0A;">
      <span id="rateSubmitText">Submit Rating</span>
      <div class="spinner" id="rateSubmitSpinner" style="width:14px;height:14px;display:none;"></div>
    </button>
  </div>
</div>

<!-- ══ DELETE ADDRESS DIALOG ══════════════════════════════════ -->
<div class="fs-dialog-backdrop" id="deleteAddrBackdrop" onclick="closeDeleteAddrDialog()"></div>
<div class="fs-dialog" id="deleteAddrDialog">
  <div class="fs-dialog-icon" style="background:var(--fs-danger-bg);">
    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
    </svg>
  </div>
  <h3 class="fs-dialog-title">Delete Address?</h3>
  <p class="fs-dialog-msg">This address will be permanently removed. This action cannot be undone.</p>
  <div class="fs-dialog-actions">
    <button class="fs-dialog-btn fs-dialog-cancel" onclick="closeDeleteAddrDialog()">Keep Address</button>
    <button class="fs-dialog-btn fs-dialog-confirm" id="deleteAddrConfirmBtn" onclick="doDeleteAddress()" style="background:var(--fs-danger);">Yes, Delete</button>
  </div>
</div>

<script>
window.FRESH_CONFIG = <?= $freshConfig ?>;

// ── Page Navigation System ─────────────────────────────────
function accNav(page) {
  // Hide all pages
  document.querySelectorAll('.acc-page').forEach(p => p.classList.remove('active'));
  // Show target page (an old or unknown link lands on the hub)
  let target = document.getElementById('acc' + page.charAt(0).toUpperCase() + page.slice(1));
  if (!target) { page = 'hub'; target = document.getElementById('accHub'); }
  target.classList.add('active');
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

</script>

<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
?>