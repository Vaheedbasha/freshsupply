<?php
/**
 * FreshSupply — cart.php
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/areas.php';
require_once __DIR__ . '/includes/upi.php';

$publicUser  = currentPublicUser();
$pubLoggedIn = isPublicLoggedIn();
$isGuest     = !$pubLoggedIn;

$pageTitle   = "Review Order";
$pageScripts = ['assets/js/fs-upi.js', 'assets/js/cart-page.js', 'assets/js/map-pick.js'];

// A signed-in customer with saved addresses picks one; otherwise the address box starts empty and is typed
$hasSavedAddr = false;
if ($pubLoggedIn) {
    try {
        require_once BASEPATH . '/includes/db.php';
        $q = db()->prepare('SELECT COUNT(*) FROM user_addresses WHERE user_id = ?'); $q->execute([(int)$publicUser['id']]);
        $hasSavedAddr = (int)$q->fetchColumn() > 0;
    } catch (Throwable $e) { /* the box is shown either way */ }
}
// The area is asked before the address, for guests and signed-in customers alike
ob_start();
?>
          <div class="form-group c3-area">
            <label class="form-label" for="deliveryArea"><span>Area in Guntakal</span> *</label>
            <select class="form-control c3-pick" id="deliveryArea">
              <option value="">Choose your area</option>
              <?php foreach (fs_area_list() as $a): ?><option value="<?= htmlspecialchars($a['name']) ?>" data-minutes="<?= fs_eta_minutes($a['km']) ?>"><?= htmlspecialchars($a['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <p class="c3-town"><span>We deliver only in Guntakal.</span> <span>Not listed? Pick the nearest one.</span></p>
          </div>
<?php
$areaBlock = ob_get_clean();
ob_start();
?>

<!-- ── Clear All Dialog ── -->
<div class="fs-dialog-backdrop" id="clearDialogBackdrop" onclick="closeClearDialog()"></div>
<div class="fs-dialog" id="clearDialog">
  <div class="fs-dialog-icon">
    <svg width="28" height="28" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <polyline points="3 6 5 6 21 6"/>
      <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
      <path d="M10 11v6M14 11v6"/>
      <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
    </svg>
  </div>
  <h3 class="fs-dialog-title">Clear all items?</h3>
  <p class="fs-dialog-msg">All vegetables will be removed from your cart.</p>
  <div class="fs-dialog-actions">
    <button class="fs-dialog-btn fs-dialog-cancel" onclick="closeClearDialog()">Cancel</button>
    <button class="fs-dialog-btn fs-dialog-confirm" onclick="confirmClearAll()">Yes, Clear All</button>
  </div>
</div>

<!-- ── Submit Confirmation Dialog ── -->
<div class="fs-dialog-backdrop" id="submitConfirmBackdrop" onclick="closeSubmitConfirm()"></div>
<div class="fs-dialog" id="submitConfirmDialog">
  <div class="fs-dialog-icon" style="background:var(--fs-leaf-tint);">
    <svg width="28" height="28" viewBox="0 0 24 24" fill="none"
         stroke="var(--fs-leaf)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
      <polyline points="22 4 12 14.01 9 11.01"/>
    </svg>
  </div>
  <h3 class="fs-dialog-title">Place this order?</h3>
  <p class="fs-dialog-msg" id="submitConfirmMsg">Review your order before submitting. This action cannot be undone.</p>
  <div class="fs-dialog-summary" id="submitConfirmSummary"
       style="background:var(--fs-surface-2);border-radius:12px;padding:14px;margin:0 0 16px;font-size:13px;">
    <div style="display:flex;justify-content:space-between;padding:4px 0;">
      <span style="color:var(--fs-ink-2);">Items</span>
      <span style="font-weight:600;" id="confirmItemCount">0</span>
    </div>
    <div style="display:flex;justify-content:space-between;padding:4px 0;">
      <span style="color:var(--fs-ink-2);">Delivery</span>
      <span style="font-weight:600;" id="confirmDeliveryDate">-</span>
    </div>
    <div style="display:flex;justify-content:space-between;padding:4px 0;border-top:1px solid var(--fs-line);padding-top:8px;margin-top:4px;">
      <span style="color:var(--fs-ink-2);">Payment</span>
      <span style="font-weight:600;">Cash on Delivery</span>
    </div>
    <div style="display:flex;justify-content:space-between;padding:6px 0;border-top:2px solid var(--fs-line);margin-top:4px;">
      <span style="font-weight:700;color:var(--fs-ink);">Total Payable</span>
      <span style="font-weight:700;color:var(--fs-leaf);font-size:16px;" id="confirmTotal">₹0</span>
    </div>
  </div>
  <div class="fs-dialog-actions">
    <button class="fs-dialog-btn fs-dialog-cancel" onclick="closeSubmitConfirm()">Review Again</button>
    <button class="fs-dialog-btn fs-dialog-confirm" onclick="confirmSubmitOrder()"
            style="background:var(--fs-leaf);">
      <span id="confirmSubmitText">Confirm &amp; Place Order</span>
      <div class="spinner" id="confirmSubmitSpinner" style="width:16px;height:16px;border-width:2px;display:none;"></div>
    </button>
  </div>
</div>

<!-- ── Min Order Dialog ── -->
<div class="fs-dialog-backdrop" id="minOrderBackdrop" onclick="closeMinOrderDialog()"></div>
<div class="fs-dialog" id="minOrderDialog">
  <div class="fs-dialog-icon" style="background:#FBEAE7;">
    <svg width="28" height="28" viewBox="0 0 24 24" fill="none"
         stroke="#A5281B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="12" r="10"/>
      <line x1="12" y1="8" x2="12" y2="12"/>
      <line x1="12" y1="16" x2="12.01" y2="16"/>
    </svg>
  </div>
  <h3 class="fs-dialog-title">Minimum Order Not Met</h3>
  <p class="fs-dialog-msg"><span>Current subtotal:</span> <strong id="minOrderCurrent">₹0</strong><br><span>Minimum order value:</span> <strong id="minOrderRequired">₹0</strong></p>
  <div style="background:var(--fs-surface-2);border-radius:12px;padding:12px;margin:0 0 18px;font-size:13px;">
    <div style="display:flex;justify-content:space-between;padding:4px 0;">
      <span style="color:var(--fs-ink-2);">Shortfall</span>
      <span style="font-weight:700;color:#A5281B;" id="minOrderShortfall">₹0</span>
    </div>
  </div>
  <div class="fs-dialog-actions">
    <button class="fs-dialog-btn fs-dialog-confirm" onclick="closeMinOrderDialog()"
            style="background:var(--fs-leaf);">Add More Items</button>
  </div>
</div>

<!-- ── Success Screen ── -->
<div class="success-screen page-wrapper" id="successScreen">
  <div class="success-icon-wrap">
    <svg width="38" height="38" viewBox="0 0 24 24" fill="none"
         stroke="var(--green-primary)" stroke-width="2.5"
         stroke-linecap="round" stroke-linejoin="round">
      <path d="M20 6L9 17l-5-5"/>
    </svg>
  </div>
  <h2 class="success-title" id="successTitle">Order placed</h2>
  <p class="success-sub" id="successSub">Your order has been sent to the supplier.</p>
  <div class="success-details" id="successDetails"></div>
  <div id="successActions" style="display:flex;flex-direction:column;align-items:center;gap:8px;width:100%;max-width:400px;">
    <a href="index.php" class="new-order-btn">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
           stroke="currentColor" stroke-width="2.2"
           stroke-linecap="round" stroke-linejoin="round">
        <path d="M12 5v14M5 12h14"/>
      </svg>
      Place New Order
    </a>
  </div>
</div>

<!-- ── Cart Content ── -->
<main class="page-wrapper c3" id="main-content" tabindex="-1">
<?php include __DIR__ . '/components/store-closed.php'; ?>
<?php include __DIR__ . '/components/announcement.php'; ?>

  <!-- Empty state -->
  <div class="empty-state" id="emptyCartState" style="display:none;">
    <div class="empty-state-icon">
      <svg width="52" height="52" viewBox="0 0 24 24" fill="none"
           stroke="var(--text-muted)" stroke-width="1.4"
           stroke-linecap="round" stroke-linejoin="round">
        <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
      </svg>
    </div>
    <h3>Your cart is empty</h3>
    <p>Add vegetables from the order page.</p>
    <a href="index.php" class="go-order-btn">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
           stroke="currentColor" stroke-width="2.2"
           stroke-linecap="round" stroke-linejoin="round">
        <path d="M15 18l-6-6 6-6"/>
      </svg>
      Start Ordering
    </a>
  </div>

  <div id="cartFilledContent">

    <header class="c3-head">
      <a class="c3-back" href="index.php" aria-label="Back to vegetables">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
      </a>
      <h1 class="c3-title">Your cart <span class="c3-count" id="cartCountLabel"></span></h1>
      <button type="button" class="clear-all-btn c3-clear" onclick="clearAllCart()">Clear all</button>
    </header>

    <div class="c3-grid">

      <!-- ── LEFT: what you are buying ── -->
      <div class="c3-col">

        <!-- Free delivery / minimum order progress (filled by JS) -->
        <div class="c3-prog" id="minOrderProgress" style="display:none;">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 3h15v13H1z"/><path d="M16 8h4l3 3v5h-7z"/><circle cx="5.5" cy="18.5" r="2.2"/><circle cx="18.5" cy="18.5" r="2.2"/></svg>
          <div class="c3-prog-body">
            <div class="mop-text"></div>
            <div class="mop-bar"><div class="mop-bar-fill" style="width:0%;"></div></div>
          </div>
        </div>

        <section class="c3-card c3-items-card" aria-label="Items in your cart">
          <div id="cartItemsList"></div>
          <a class="c3-more" href="index.php">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            Add more vegetables
          </a>
        </section>

        <section class="c3-card c3-bill" aria-label="Bill details">
          <h2 class="c3-h">Bill details</h2>
          <div class="bill-row"><span>Item total</span><span id="billSubtotal">&#8377;0</span></div>
          <div class="bill-row" id="transportRow">
            <span id="billTransportLabel">Delivery</span>
            <span id="billTransportPrice">&#8377;<?= TRANSPORT_FEE ?></span>
          </div>
          <div class="bill-row" id="freeDeliveryRow" style="display:none;">
            <span>Delivery</span>
            <span class="c3-free">Free</span>
          </div>
          <div class="bill-row total"><span>Total payable</span><span id="billTotal">&#8377;0</span></div>
        </section>

      </div>

      <!-- ── RIGHT: where, when, how ── -->
      <div class="c3-col">

        <!-- 1. Delivery address -->
        <section class="c3-card" aria-label="Delivery address">
          <h2 class="c3-h"><span class="c3-no">1</span> Delivery address</h2>

          <?php if ($pubLoggedIn): ?>
          <div class="c3-who">
            <span class="c3-av" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr(trim((string)$publicUser['name']) ?: '?', 0, 1))) ?></span>
            <div class="c3-who-text">
              <strong><?= htmlspecialchars($publicUser['name']) ?></strong>
              <?php if (!empty($publicUser['phone'])): ?><span><?= htmlspecialchars($publicUser['phone']) ?></span><?php endif; ?>
            </div>
          </div>
          <input type="hidden" id="sessionVerified" value="1">
          <input type="hidden" id="customerType"    value="public">
          <input type="hidden" id="hotelIdInput"    value="">
          <input type="hidden" id="hotelName"       value="<?= htmlspecialchars($publicUser['name']) ?>">
          <input type="hidden" id="hotelContact"    value="<?= htmlspecialchars($publicUser['phone']) ?>">

          <div class="addr-accordion collapsed" id="addrAccordion"<?= $hasSavedAddr ? '' : ' style="display:none"' ?>>
            <div class="addr-accordion-header" onclick="toggleAddrAccordion()" role="button" tabindex="0" aria-expanded="false">
              <div class="addr-accordion-title-left">
                <span>Saved addresses</span>
              </div>
              <div class="addr-accordion-title-right">
                <span class="addr-accordion-preview" id="addrAccordionPreview"></span>
                <svg class="addr-accordion-chevron" id="addrAccordionChevron" width="16" height="16"
                     viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                  <polyline points="6 9 12 15 18 9"/>
                </svg>
              </div>
            </div>
            <div class="addr-accordion-body" id="addrAccordionBody" style="max-height:0px;">
              <!-- Saved addresses selector (populated by JS) -->
              <div id="savedAddressesSelector" class="addr-selector" style="display:none;"></div>

              <!-- Inline address form (hidden by default, shown via JS) -->
              <div class="cart-addr-form" id="cartAddrForm" style="display:none;">
                <div class="addr-form-title">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                       stroke="currentColor" stroke-width="2"
                       stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 5v14M5 12h14"/>
                  </svg>
                  <span id="cartAddrTitle">New Address</span>
                </div>
                <input type="hidden" id="cartAddrId" value="">
                <div class="addr-form-grid">
                  <div class="addr-fg">
                    <label class="addr-fl" for="cartAddrLabel">Label</label>
                    <select class="addr-fi" id="cartAddrLabel">
                      <option value="Home">Home</option>
                      <option value="Office">Office</option>
                      <option value="Other">Other</option>
                    </select>
                  </div>
                  <div class="addr-fg">
                    <label class="addr-fl" for="cartAddrName">Full Name *</label>
                    <input class="addr-fi" type="text" id="cartAddrName" placeholder="Recipient name" maxlength="100" autocomplete="name">
                  </div>
                </div>
                <div class="addr-fg">
                  <label class="addr-fl" for="cartAddrLine1">Address Line 1 *</label>
                  <input class="addr-fi" type="text" id="cartAddrLine1" placeholder="House/Flat/Building" maxlength="255">
                </div>
                <div class="addr-fg">
                  <label class="addr-fl" for="cartAddrLine2">Address Line 2</label>
                  <input class="addr-fi" type="text" id="cartAddrLine2" placeholder="Street, Area, Locality" maxlength="255">
                </div>
                <div class="addr-form-grid">
                  <div class="addr-fg">
                    <label class="addr-fl" for="cartAddrCity">City / Town *</label>
                    <input class="addr-fi" type="text" id="cartAddrCity" placeholder="City" maxlength="100">
                  </div>
                  <div class="addr-fg">
                    <label class="addr-fl" for="cartAddrState">State *</label>
                    <select class="addr-fi" id="cartAddrState" autocomplete="address-level1">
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
                <div class="addr-form-grid">
                  <div class="addr-fg">
                    <label class="addr-fl" for="cartAddrPincode">PIN Code *</label>
                    <input class="addr-fi" type="text" id="cartAddrPincode" placeholder="6-digit pincode" maxlength="6" pattern="[0-9]{6}" inputmode="numeric">
                  </div>
                  <div class="addr-fg">
                    <label class="addr-fl" for="cartAddrPhone">Phone</label>
                    <input class="addr-fi" type="tel" id="cartAddrPhone" placeholder="Optional" maxlength="15" autocomplete="tel">
                  </div>
                </div>
                <div class="addr-check-row">
                  <input type="checkbox" id="cartAddrDefault">
                  <label for="cartAddrDefault">Set as default address</label>
                </div>
                <div class="addr-form-actions">
                  <button type="button" class="addr-btn-cancel" onclick="cancelCartAddrForm()">Cancel</button>
                  <button type="button" class="addr-btn-save" id="cartAddrSaveBtn" onclick="saveCartAddress()">
                    <span id="cartAddrSaveText">Save Address</span>
                    <div class="spinner" id="cartAddrSpinner" style="width:14px;height:14px;display:none;"></div>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- The address that will be used. Always visible outside the accordion. -->
          <?= $areaBlock ?>
          <div class="form-group" id="deliveryAddressWrap">
            <label class="form-label<?= $hasSavedAddr ? ' c3-sr' : '' ?>" for="deliveryAddress">Delivery address<?= $hasSavedAddr ? '' : ' *' ?></label>
            <textarea class="form-control" id="deliveryAddress"
                      placeholder="House / flat no., street, near landmark"
                      autocomplete="street-address" rows="3"></textarea>
          </div>

          <?php else: ?>
          <div class="form-group">
            <label class="form-label" for="guestName">Full name *</label>
            <input type="text" class="form-control" id="guestName"
                   placeholder="Your full name" autocomplete="name">
          </div>
          <div class="form-group">
            <label class="form-label" for="guestPhone">Phone number *</label>
            <input type="tel" class="form-control" id="guestPhone"
                   placeholder="10-digit mobile number" maxlength="15" autocomplete="tel" inputmode="tel">
          </div>
          <?= $areaBlock ?>
          <div class="form-group">
            <label class="form-label" for="guestAddress">Delivery address *</label>
            <textarea class="form-control" id="guestAddress"
                      placeholder="House / flat no., street, near landmark"
                      autocomplete="street-address" rows="3"></textarea>
          </div>
          <input type="hidden" id="customerType"    value="guest">
          <input type="hidden" id="sessionVerified" value="1">
          <?php endif; ?>

          <div class="loc-row">
            <div class="loc-actions">
              <button type="button" class="loc-btn" id="locBtn" onclick="useCurrentLocation()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="3.3" fill="currentColor"/><circle cx="12" cy="12" r="7.2" stroke="currentColor" stroke-width="2.2"/><path d="M12 2.4v3.2M12 18.4v3.2M2.4 12h3.2M18.4 12h3.2" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
                <span id="locBtnText">Fetch location</span>
              </button>
              <button type="button" class="loc-btn" id="mapBtn" onclick="openMapPicker()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4 3 6.5v13.5l6-2.5 6 2.5 6-2.5V4l-6 2.500z"/><path d="M9 4v13.500M15 6.5V20"/></svg>
                <span>Pick on map</span>
              </button>
            </div>
            <div class="loc-status" id="locStatus" role="status" aria-live="polite" hidden></div>
          </div>

          <?php if (!$pubLoggedIn): ?>
          <p class="cart-account-hint">
            Want to track your orders?
            <a href="login.php?signup=1">Create a free account</a>
          </p>
          <?php endif; ?>
        </section>

        <!-- 2. Delivery time -->
        <section class="c3-card" aria-label="Delivery time">
          <h2 class="c3-h"><span class="c3-no">2</span> Delivery time</h2>
          <div class="c3-opts">
            <label class="c3-opt delivery-type-option" id="dtypeSameLabel">
              <input type="radio" name="deliveryType" value="same_day" id="dtypeSame" disabled>
              <span class="c3-opt-t">Same day</span>
              <span class="c3-opt-s" id="dtypeSameLabelText">Order before cutoff</span>
            </label>
            <label class="c3-opt delivery-type-option" id="dtypeNextLabel">
              <input type="radio" name="deliveryType" value="next_day" id="dtypeNext" checked>
              <span class="c3-opt-t">Next day</span>
              <span class="c3-opt-s" id="dtypeNextLabelText">Tomorrow delivery</span>
            </label>
          </div>
          <label class="c3-sub" for="deliverySlot">Time slot</label>
          <select class="form-control c3-pick" id="deliverySlot">
            <option value="">As soon as possible</option>
            <?php foreach (fs_slot_list() as $slot): ?><option value="<?= htmlspecialchars($slot['id']) ?>" data-start="<?= htmlspecialchars($slot['start']) ?>"><?= htmlspecialchars($slot['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <p class="c3-area-note" id="areaNote" role="status" hidden></p>
        </section>

        <!-- 3. Payment -->
        <section class="c3-card" id="paymentSection" aria-label="Payment method">
          <h2 class="c3-h"><span class="c3-no">3</span> Payment</h2>
          <div class="c3-opts">
            <label class="c3-opt payment-option" id="payCODLabel">
              <input type="radio" name="paymentMethod" value="cod" id="payCOD" checked>
              <span class="c3-opt-t">Cash or UPI on delivery</span>
              <span class="c3-opt-s">Pay the delivery person when your order arrives</span>
            </label>
            <?php if (fs_upi_account()): ?>
            <label class="c3-opt payment-option" id="payUPILabel">
              <input type="radio" name="paymentMethod" value="upi" id="payUPI">
              <span class="c3-opt-t">Pay by any UPI app</span>
              <span class="c3-opt-s">GPay, PhonePe, Paytm and others</span>
            </label>
            <?php endif; ?>
          </div>
        </section>

        <!-- Note for the delivery person (optional) -->
        <details class="c3-card c3-note" id="c3Note">
          <summary>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
            <span>Add a note for delivery</span><em>Optional</em>
          </summary>
          <label class="form-label c3-sr" for="orderInstructions">Special instructions</label>
          <textarea class="form-control" id="orderInstructions" rows="2"
                    placeholder="e.g. deliver before 8 AM, call at the gate"></textarea>
        </details>

        <p class="c3-help">
          Need help with your order?
          <a href="https://wa.me/<?= htmlspecialchars(preg_replace('/\D+/', '', (string)SUPPLIER_WHATSAPP)) ?>" target="_blank" rel="noopener">WhatsApp us</a>
        </p>

        <!-- Place order: stays on screen while scrolling and typing -->
        <div class="c3-bar" id="placeBar">
          <div class="place-sum" aria-live="polite">
            <span class="place-lbl">Total</span>
            <strong id="placeBarTotal">&#8377;0</strong>
            <span id="placeBarNote"></span>
          </div>
          <button type="button" class="submit-btn" id="submitOrderBtn" onclick="submitOrder()">
            <span id="submitBtnText">Place Order</span>
            <div class="spinner" id="submitSpinner"></div>
          </button>
        </div>

      </div>
    </div>
  </div>

  <!-- ── Map: see and move the delivery pin ── -->
  <div class="map-sheet" id="mapSheet" hidden role="dialog" aria-modal="true" aria-labelledby="mapTitle">
    <div class="map-head">
      <h2 id="mapTitle">Pin your location</h2>
      <button type="button" class="map-close" onclick="closeMapPicker()" aria-label="Close">&times;</button>
    </div>
    <div class="map-box">
      <div id="mapCanvas"></div>
      <svg class="map-pin" width="44" height="44" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 23C12 23 4 15.4 4 9.6a8 8 0 0 1 16 0C20 15.4 12 23 12 23z" fill="#D93025" stroke="#fff" stroke-width="1.2"/><circle cx="12" cy="9.5" r="3" fill="#fff"/></svg>
      <button type="button" class="map-gps" id="mapGpsBtn" onclick="mapGps()" aria-label="Use my current location">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="3.3" fill="currentColor"/><circle cx="12" cy="12" r="7.2" stroke="currentColor" stroke-width="2.2"/><path d="M12 2.4v3.2M12 18.4v3.2M2.4 12h3.2M18.4 12h3.2" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
      </button>
    </div>
    <div class="map-foot">
      <p class="map-hint" id="mapHint" role="status"></p>
      <button type="button" class="map-save" id="mapSaveBtn" onclick="mapUseSpot()" disabled>Use this spot</button>
    </div>
  </div>

  <script>
  window.TRANSPORT_FEE       = <?= TRANSPORT_FEE ?>;
  window.MIN_ORDER           = <?= getMinOrderValue() ?>;
  window.FREE_DELIVERY_MIN   = <?= (int)getStoreSetting('free_delivery_threshold', '500') ?>;
  window.STORE_OPEN          = <?= isStoreOpen() ? 'true' : 'false' ?>;
  window.CUTOFF_TIME         = '<?= fs_last_order_time() ?>';
  window.DAY_START           = '<?= FS_DAY_START ?>';
  window.CUSTOMER_TYPE       = '<?= $pubLoggedIn ? 'public' : 'guest' ?>';
  window.SUPPLIER_WHATSAPP   = '<?= SUPPLIER_WHATSAPP ?>';
  window.CUSTOMER_NAME       = <?= json_encode((string)($publicUser['name'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  window.CUSTOMER_PHONE      = <?= json_encode((string)($publicUser['phone'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  window.COD_ENABLED         = <?= (int)getStoreSetting('cod_enabled', '1') ?>;
  window.FS_TOWN             = <?= json_encode(['lat' => FS_TOWN_LAT, 'lng' => FS_TOWN_LNG, 'km' => FS_TOWN_RADIUS_KM]) ?>;
  </script>

</main>

<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
?>