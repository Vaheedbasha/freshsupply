<?php
/**
 * FreshSupply — cart.php
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/store.php';

$publicUser  = currentPublicUser();
$pubLoggedIn = isPublicLoggedIn();
$isGuest     = !$pubLoggedIn;

$pageTitle   = "Review Order";
$pageScripts = ['assets/js/cart-page.js'];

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
  <p class="fs-dialog-msg">Your current subtotal is <strong id="minOrderCurrent">₹0</strong>. The minimum order value is <strong id="minOrderRequired">₹0</strong>.</p>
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
<main class="page-wrapper" id="main-content" tabindex="-1">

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
    <div class="cart-container">

      <!-- ── LEFT: items + bill ── -->
      <div class="cart-left-col">

        <div class="cart-section-card">
          <div class="cart-section-header">
            <h3>
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                   stroke="currentColor" stroke-width="2"
                   stroke-linecap="round" stroke-linejoin="round">
                <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
              </svg>
              Order Items
            </h3>
            <button class="clear-all-btn" onclick="clearAllCart()">Clear All</button>
          </div>
          <div id="cartItemsList"></div>
        </div>

        <div class="cart-section-card section-gap">
          <div class="cart-section-header">
            <h3>
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                   stroke="currentColor" stroke-width="2"
                   stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="5" width="20" height="14" rx="2"/>
                <path d="M2 10h20"/>
              </svg>
              Bill Summary
            </h3>
          </div>
          <!-- Min Order Progress Bar -->
          <div id="minOrderProgress" style="display:none;padding:0 20px 10px;">
            <div class="mop-bar">
              <div class="mop-bar-fill" style="width:0%;"></div>
            </div>
            <div class="mop-text"></div>
          </div>
          <div class="bill-row"><span>Subtotal</span><span id="billSubtotal">&#8377;0</span></div>
          <div class="bill-row" id="transportRow">
            <span id="billTransportLabel">Transport Charge</span>
            <span id="billTransportPrice">&#8377;<?= TRANSPORT_FEE ?></span>
          </div>
          <div class="bill-row" id="freeDeliveryRow" style="display:none;">
            <span style="color:var(--green-primary);font-weight:600;">Free Delivery</span>
            <span style="color:var(--green-primary);font-weight:700;">&#8377;0</span>
          </div>
          <div class="bill-row total"><span>Total Payable</span><span id="billTotal">&#8377;0</span></div>
        </div>

      </div>

      <!-- ── RIGHT: customer info + submit ── -->
      <div class="cart-right-col">
        
        <!-- Desktop: Back to Catalog link -->
        <a href="index.php" style="display:none;align-items:center;gap:6px;font-size:13px;font-weight:600;color:var(--green-primary);text-decoration:none;margin-bottom:0;padding:8px 4px;transition:0.2s;" class="back-to-catalog-link" id="backToCatalogLink">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M19 12H5M12 19l-7-7 7-7"/>
          </svg>
          Back to Catalog
        </a>

        <?php if ($pubLoggedIn): ?>
        <!-- Public user logged in — compact verified badge -->
        <div class="form-section">
          <div class="hotel-verified-session" style="padding:6px 0;">
            
            <div style="flex:1;">
              <div class="hotel-verified-name" style="font-size:14px;"><?= htmlspecialchars($publicUser['name']) ?></div>
              <div class="hotel-verified-id" style="font-size:12px;color:var(--text-muted);"><?= htmlspecialchars($publicUser['email']) ?></div>
            </div>
            <span style="font-size:12px;background:var(--fs-leaf-tint);color:var(--fs-leaf);padding:3px 10px;border-radius:20px;font-weight:600;">Verified</span>
          </div>
          <input type="hidden" id="sessionVerified" value="1">
          <input type="hidden" id="customerType"    value="public">
          <input type="hidden" id="hotelIdInput"    value="">
          <input type="hidden" id="hotelName"       value="<?= htmlspecialchars($publicUser['name']) ?>">
          <input type="hidden" id="hotelContact"    value="<?= htmlspecialchars($publicUser['phone']) ?>">
        </div>

        <!-- Delivery address for public user → Accordion -->
        <div class="form-section section-gap">
          <div class="form-section-title">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
            Delivery Address
          </div>
          <div class="addr-accordion collapsed" id="addrAccordion">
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
                  New Address
                </div>
                <input type="hidden" id="cartAddrId" value="">
                <div class="addr-form-grid">
                  <div class="addr-fg">
                    <label class="addr-fl">Label</label>
                    <select class="addr-fi" id="cartAddrLabel">
                      <option value="Home">Home</option>
                      <option value="Office">Office</option>
                      <option value="Other">Other</option>
                    </select>
                  </div>
                  <div class="addr-fg">
                    <label class="addr-fl">Full Name *</label>
                    <input class="addr-fi" type="text" id="cartAddrName" placeholder="Recipient name" maxlength="100">
                  </div>
                </div>
                <div class="addr-fg">
                  <label class="addr-fl">Address Line 1 *</label>
                  <input class="addr-fi" type="text" id="cartAddrLine1" placeholder="House/Flat/Building" maxlength="255">
                </div>
                <div class="addr-fg">
                  <label class="addr-fl">Address Line 2</label>
                  <input class="addr-fi" type="text" id="cartAddrLine2" placeholder="Street, Area, Locality" maxlength="255">
                </div>
                <div class="addr-form-grid">
                  <div class="addr-fg">
                    <label class="addr-fl">City / Town *</label>
                    <input class="addr-fi" type="text" id="cartAddrCity" placeholder="City" maxlength="100">
                  </div>
                  <div class="addr-fg">
                    <label class="addr-fl">State *</label>
                    <select class="addr-fi" id="cartAddrState">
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
                    <label class="addr-fl">PIN Code *</label>
                    <input class="addr-fi" type="text" id="cartAddrPincode" placeholder="6-digit pincode" maxlength="6" pattern="[0-9]{6}">
                  </div>
                  <div class="addr-fg">
                    <label class="addr-fl">Phone</label>
                    <input class="addr-fi" type="tel" id="cartAddrPhone" placeholder="Optional" maxlength="15">
                  </div>
                </div>
                <div class="addr-check-row">
                  <input type="checkbox" id="cartAddrDefault" style="width:18px;height:18px;cursor:pointer;">
                  <label for="cartAddrDefault" style="font-size:13px;color:var(--text-secondary);cursor:pointer;">Set as default address</label>
                </div>
                <div class="addr-form-actions">
                  <button class="addr-btn-cancel" onclick="hideCartAddrForm()">Cancel</button>
                  <button class="addr-btn-save" id="cartAddrSaveBtn" onclick="saveCartAddress()">
                    <span id="cartAddrSaveText">Save Address</span>
                    <div class="spinner" id="cartAddrSpinner" style="width:14px;height:14px;display:none;"></div>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- Textarea always visible outside accordion body -->
          <div class="form-group" id="deliveryAddressWrap" style="margin-top:10px;">
            <textarea class="form-control" id="deliveryAddress"
                      placeholder="House / flat no., street, area, city, PIN"
                      autocomplete="street-address" rows="3"></textarea>
          </div>
          <div class="loc-row">
            <button type="button" class="loc-btn" id="locBtn" onclick="useCurrentLocation()">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="8"/></svg>
              <span id="locBtnText">Use my current location</span>
            </button>
            <div class="loc-status" id="locStatus" role="status" aria-live="polite" hidden></div>
          </div>
        </div>

        <?php else: ?>
        <!-- Guest checkout -->
        <div class="form-section">
          <div class="form-section-title">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
              <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
              <circle cx="12" cy="7" r="4"/>
            </svg>
            Your Details
          </div>
          <div class="form-group">
            <label class="form-label" for="guestName">Full Name *</label>
            <input type="text" class="form-control" id="guestName"
                   placeholder="Your full name" autocomplete="name">
          </div>
          <div class="form-group">
            <label class="form-label" for="guestPhone">Phone Number *</label>
            <input type="tel" class="form-control" id="guestPhone"
                   placeholder="10-digit mobile number" maxlength="15">
          </div>
          <div class="form-group">
            <label class="form-label" for="guestAddress">Delivery Address *</label>
            <textarea class="form-control" id="guestAddress"
                      placeholder="House / flat no., street, area, city, PIN"
                      autocomplete="street-address" rows="3"></textarea>
          </div>
          <div class="loc-row">
            <button type="button" class="loc-btn" id="locBtn" onclick="useCurrentLocation()">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="8"/></svg>
              <span id="locBtnText">Use my current location</span>
            </button>
            <div class="loc-status" id="locStatus" role="status" aria-live="polite" hidden></div>
          </div>
          <input type="hidden" id="customerType"    value="guest">
          <input type="hidden" id="sessionVerified" value="1">
          <p class="cart-account-hint">
            Want to track your orders?
            <a href="login.php?signup=1">Create a free account</a>
          </p>
        </div>
        <?php endif; ?>

        <!-- Delivery Schedule -->
        <div class="form-section section-gap">
          <div class="form-section-title">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
              <rect x="3" y="4" width="18" height="18" rx="2"/>
              <path d="M16 2v4M8 2v4M3 10h18"/>
            </svg>
            Delivery Schedule
          </div>
          <!-- Same-day / Next-day toggle -->
          <div style="display:flex;gap:10px;">
            <label class="delivery-type-option" id="dtypeSameLabel"
                   style="flex:1;padding:12px;border:1.5px solid var(--border-input);border-radius:10px;cursor:pointer;text-align:center;transition:0.2s;opacity:0.4;">
              <input type="radio" name="deliveryType" value="same_day" id="dtypeSame"
                     style="display:none;" disabled>
              <div style="font-weight:600;font-size:14px;">Same Day</div>
              <div style="font-size:12px;color:var(--text-muted);margin-top:2px;" id="dtypeSameLabelText">Order before cutoff</div>
            </label>
            <label class="delivery-type-option" id="dtypeNextLabel"
                   style="flex:1;padding:12px;border:1.5px solid var(--green-primary);border-radius:10px;cursor:pointer;text-align:center;transition:0.2s;background:var(--green-light);">
              <input type="radio" name="deliveryType" value="next_day" id="dtypeNext" checked
                     style="display:none;">
              <div style="font-weight:600;font-size:14px;color:var(--green-primary);">Next Day</div>
              <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">Tomorrow delivery</div>
            </label>
          </div>
        </div>

        <!-- Special Instructions -->
        <div class="form-section section-gap">
          <div class="form-section-title">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
              <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
              <polyline points="14 2 14 8 20 8"/>
              <line x1="16" y1="13" x2="8" y2="13"/>
              <line x1="16" y1="17" x2="8" y2="17"/>
            </svg>
            Special Instructions
          </div>
          <div class="form-group">
            <label class="form-label" for="orderInstructions" style="display:none">Special Instructions</label>
            <textarea class="form-control" id="orderInstructions"
                      placeholder="Optional, e.g. deliver before 8 AM"></textarea>
          </div>
        </div>

        <!-- Payment Method -->
        <div class="form-section section-gap" id="paymentSection">
          <div class="form-section-title">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
              <rect x="1" y="4" width="22" height="16" rx="2"/>
              <line x1="1" y1="10" x2="23" y2="10"/>
            </svg>
            Payment Method
          </div>
          <div style="display:flex;gap:10px;">
            <label class="payment-option" id="payCODLabel"
                   style="flex:1;padding:12px;border:2px solid var(--green-primary);border-radius:10px;cursor:pointer;text-align:center;transition:0.2s;background:var(--green-light);">
              <input type="radio" name="paymentMethod" value="cod" id="payCOD" checked
                     style="display:none;">
              <div style="font-weight:600;font-size:14px;color:var(--green-primary);">Cash on Delivery</div>
              <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">Pay when delivered</div>
            </label>
            <label class="payment-option" id="payRazorpayLabel"
                   style="flex:1;padding:12px;border:1.5px solid var(--border-input);border-radius:10px;cursor:pointer;text-align:center;transition:0.2s;opacity:0.5;">
              <input type="radio" name="paymentMethod" value="razorpay" id="payRazorpay"
                     style="display:none;" disabled>
              <div style="font-weight:600;font-size:14px;">Razorpay</div>
              <div style="font-size:12px;color:var(--text-muted);margin-top:2px;" id="razorpayStatusText">Pay online</div>
            </label>
          </div>
          <div id="razorpayNotice" style="display:none;background:#F1FAEA;border:1px solid #BFE3AE;border-radius:10px;padding:10px 14px;margin-top:10px;font-size:12px;color:#0B5E2D;">
            You will be redirected to Razorpay secure checkout to complete payment.
          </div>
        </div>

        <!-- Submit -->
        <div class="section-gap place-bar">
          <div class="place-sum d-md-none" aria-live="polite">
            <strong id="placeBarTotal">&#8377;0</strong>
            <span id="placeBarNote"></span>
          </div>
          <button class="submit-btn" id="submitOrderBtn" onclick="submitOrder()">
            <span id="submitBtnText">Place Order</span>
            <div class="spinner" id="submitSpinner"></div>
          </button>
        </div>

      </div>
    </div>
  </div>

  <script>
  window.TRANSPORT_FEE       = <?= TRANSPORT_FEE ?>;
  window.MIN_ORDER           = <?= getMinOrderValue() ?>;
  window.FREE_DELIVERY_MIN   = <?= (int)getStoreSetting('free_delivery_threshold', '500') ?>;
  window.STORE_OPEN          = <?= isStoreOpen() ? 'true' : 'false' ?>;
  window.CUTOFF_TIME         = '<?= getStoreSetting('same_day_cutoff_time', '11:00') ?>';
  window.CUSTOMER_TYPE       = '<?= $pubLoggedIn ? 'public' : 'guest' ?>';
  window.SUPPLIER_WHATSAPP   = '<?= SUPPLIER_WHATSAPP ?>';
  window.CUSTOMER_NAME       = <?= json_encode((string)($publicUser['name'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  window.CUSTOMER_PHONE      = <?= json_encode((string)($publicUser['phone'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  window.COD_ENABLED         = <?= (int)getStoreSetting('cod_enabled', '1') ?>;
  window.RAZORPAY_ENABLED    = <?= (int)getStoreSetting('razorpay_enabled', '0') ?>;
  window.RAZORPAY_KEY_ID     = '<?= getStoreSetting('razorpay_key_id', '') ?>';
  </script>

  <!-- Razorpay Checkout Script (loaded only if needed) -->
  <script src="https://checkout.razorpay.com/v1/checkout.js" id="razorpayScript" defer></script>


</main>

<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
?>