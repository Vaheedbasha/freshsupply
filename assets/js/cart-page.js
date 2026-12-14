/**
 * FreshSupply — cart-page.js
 * Cart review page: render items, bill, submit order.
 * Supports hotel / public / guest customer types.
 */

const TRANSPORT = window.TRANSPORT_FEE !== undefined ? window.TRANSPORT_FEE : 39;
const MIN_ORDER = window.MIN_ORDER     !== undefined ? window.MIN_ORDER     : 100;

// ── Weight presets for Kg-based items ───────────────────────────
// Allow up to 100kg. Below 1kg use 250g increments. At/above 1kg use 1kg increments.
const WEIGHT_VALUES  = (function() {
  const vals = [0, 0.25, 0.5, 0.75];
  for (let i = 1; i <= 100; i++) vals.push(i);
  return vals;
})();
const WEIGHT_LABELS  = {};
WEIGHT_VALUES.forEach(v => {
  if (v === 0) WEIGHT_LABELS[0] = '0';
  else if (v < 1) WEIGHT_LABELS[v] = Math.round(v * 1000) + 'g';
  else WEIGHT_LABELS[v] = v + 'kg';
});

function isWeightBased(unit) { return unit === 'Kg'; }

function weightLabel(qty) {
  return WEIGHT_LABELS[qty] || (qty >= 1 ? qty + 'kg' : Math.round(qty * 1000) + 'g');
}

function displayQty(qty, unit) {
  if (unit !== 'Kg') return qty + ' ' + unit;
  return weightLabel(qty);
}

function nextWeight(currentQty, delta) {
  const idx = WEIGHT_VALUES.indexOf(currentQty);
  if (idx === -1) return delta > 0 ? WEIGHT_VALUES[1] : 0;
  return WEIGHT_VALUES[Math.max(0, Math.min(WEIGHT_VALUES.length - 1, idx + delta))];
}

document.addEventListener('DOMContentLoaded', () => {
  try {
    initDeliveryType();
    renderCart();
    updateBadges();
    updateStickyBar();
    loadSavedAddresses();
  } catch(e) {
    console.error('Cart page error:', e);
    const empty = document.getElementById('emptyCartState');
    const filled = document.getElementById('cartFilledContent');
    if (empty && filled) {
      empty.style.display = 'flex';
      filled.style.display = 'none';
    }
  }

  const sessionVerified = document.getElementById('sessionVerified');
  if (sessionVerified && sessionVerified.value === '1') {
    const btn = document.getElementById('submitOrderBtn');
    if (btn) btn.disabled = false;
    const hint = document.querySelector('.submit-hint');
    if (hint) hint.style.display = 'none';
  }

  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    closeClearDialog();
    closeSubmitConfirm();
    closeMinOrderDialog();
  });

  document.querySelectorAll('input[name="deliveryType"]').forEach(r => {
    r.addEventListener('change', onDeliveryTypeChange);
  });

  // ── Init payment method ───────────────────────────────────
  initPaymentMethod();

  document.querySelectorAll('input[name="paymentMethod"]').forEach(r => {
    r.addEventListener('change', onPaymentMethodChange);
  });
});

// ══════════════════════════════════════════════════════════════
// PAYMENT METHOD (COD / Razorpay)
// ══════════════════════════════════════════════════════════════

function initPaymentMethod() {
  const codEnabled = window.COD_ENABLED === 1;
  const razorpayEnabled = window.RAZORPAY_ENABLED === 1 && window.RAZORPAY_KEY_ID;
  
  const codRadio = document.getElementById('payCOD');
  const codLabel = document.getElementById('payCODLabel');
  const razorpayRadio = document.getElementById('payRazorpay');
  const razorpayLabel = document.getElementById('payRazorpayLabel');
  const statusText = document.getElementById('razorpayStatusText');

  // COD toggle
  if (codRadio && codLabel) {
    if (codEnabled) {
      codRadio.disabled = false;
      codLabel.style.opacity = '1';
      codLabel.style.cursor = 'pointer';
      codLabel.style.pointerEvents = 'auto';
    } else {
      codRadio.disabled = true;
      codLabel.style.opacity = '0.4';
      codLabel.style.cursor = 'not-allowed';
      codLabel.style.pointerEvents = 'none';
      // If COD was selected, switch to Razorpay if available
      if (codRadio.checked) {
        if (razorpayEnabled && razorpayRadio) {
          razorpayRadio.checked = true;
          razorpayRadio.disabled = false;
          razorpayLabel.style.opacity = '1';
          razorpayLabel.style.cursor = 'pointer';
        }
      }
    }
  }

  if (!razorpayRadio || !razorpayLabel) return;

  if (razorpayEnabled) {
    razorpayRadio.disabled = false;
    razorpayLabel.style.opacity = '1';
    razorpayLabel.style.cursor = 'pointer';
    if (statusText) statusText.textContent = 'Pay with card / UPI / Net Banking';
  } else {
    razorpayRadio.disabled = true;
    razorpayLabel.style.opacity = '0.4';
    razorpayLabel.style.cursor = 'not-allowed';
    if (statusText) statusText.textContent = 'Coming soon';
  }
}

function onPaymentMethodChange(e) {
  const value = e.target.value;
  const codLabel = document.getElementById('payCODLabel');
  const rpLabel = document.getElementById('payRazorpayLabel');
  const rpNotice = document.getElementById('razorpayNotice');

  if (value === 'cod') {
    if (codLabel) { codLabel.style.borderColor = 'var(--green-primary)'; codLabel.style.background = 'var(--green-light)'; const d = codLabel.querySelector('div'); if (d) d.style.color = 'var(--green-primary)'; }
    if (rpLabel) { rpLabel.style.borderColor = 'var(--border-input)'; rpLabel.style.background = 'transparent'; const d = rpLabel.querySelector('div'); if (d) d.style.color = ''; }
    if (rpNotice) rpNotice.style.display = 'none';
  } else if (value === 'razorpay') {
    if (rpLabel) { rpLabel.style.borderColor = 'var(--green-primary)'; rpLabel.style.background = 'var(--green-light)'; const d = rpLabel.querySelector('div'); if (d) d.style.color = 'var(--green-primary)'; }
    if (codLabel) { codLabel.style.borderColor = 'var(--border-input)'; codLabel.style.background = 'transparent'; const d = codLabel.querySelector('div'); if (d) d.style.color = ''; }
    if (rpNotice) rpNotice.style.display = 'block';
  }
}

// ══════════════════════════════════════════════════════════════
// DELIVERY TYPE (Same-day / Next-day)
// ══════════════════════════════════════════════════════════════

function initDeliveryType() {
  const now = new Date();
  const cutoffStr = window.CUTOFF_TIME || '11:00';
  const [cutH, cutM] = cutoffStr.split(':').map(Number);
  const cutoff = new Date(now.getFullYear(), now.getMonth(), now.getDate(), cutH, cutM);
  const isBeforeCutoff = now < cutoff;

  const sameLabel = document.getElementById('dtypeSameLabel');
  const sameInput = document.getElementById('dtypeSame');
  const sameText = document.getElementById('dtypeSameLabelText');

  if (isBeforeCutoff) {
    sameInput.disabled = false;
    sameLabel.style.opacity = '1';
    sameLabel.style.cursor = 'pointer';
    sameText.textContent = 'Order before ' + cutoffStr;
    sameInput.checked = true;
    activateTypeOption(sameLabel, 'same_day');
    deactivateTypeOption(document.getElementById('dtypeNextLabel'));
  } else {
    sameInput.disabled = true;
    sameLabel.style.opacity = '0.4';
    sameLabel.style.cursor = 'not-allowed';
    sameText.textContent = 'Cutoff at ' + cutoffStr + ' passed';
    document.getElementById('dtypeNext').checked = true;
    activateTypeOption(document.getElementById('dtypeNextLabel'), 'next_day');
  }
}

function onDeliveryTypeChange(e) {
  const value = e.target.value;
  document.querySelectorAll('.delivery-type-option').forEach(l => {
    const radio = l.querySelector('input[type="radio"]');
    if (radio && radio.value === value) {
      activateTypeOption(l, value);
    } else {
      deactivateTypeOption(l);
    }
  });
}

function activateTypeOption(el, type) {
  if (!el) return;
  el.style.borderColor = 'var(--green-primary)';
  el.style.background = 'var(--green-light)';
  const firstDiv = el.querySelector('div');
  if (firstDiv) firstDiv.style.color = 'var(--green-primary)';
}

function deactivateTypeOption(el) {
  if (!el) return;
  el.style.borderColor = 'var(--border-input)';
  el.style.background = 'transparent';
  const firstDiv = el.querySelector('div');
  if (firstDiv) firstDiv.style.color = '';
}

function getDeliveryDate() {
  const pad = n => String(n).padStart(2, '0');
  const fmt = d => `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
  const selected = document.querySelector('input[name="deliveryType"]:checked');
  const type = selected ? selected.value : 'next_day';
  const today = new Date();
  if (type === 'same_day') {
    return fmt(today);
  } else {
    const tomorrow = new Date(today);
    tomorrow.setDate(tomorrow.getDate() + 1);
    return fmt(tomorrow);
  }
}

// ══════════════════════════════════════════════════════════════
// SAVED ADDRESSES
// ══════════════════════════════════════════════════════════════

// Store addresses data for edit lookup
let _savedAddresses = [];

async function loadSavedAddresses() {
  const container = document.getElementById('savedAddressesSelector');
  if (!container || window.CUSTOMER_TYPE !== 'public') return;

  try {
    const res  = await fetch(fsUrl('api/user-features.php?action=list_addresses'));
    const data = await res.json();
    if (!data.success || !data.addresses || !data.addresses.length) {
      container.style.display = 'none';
      // No saved addresses — auto-show inline address form for new users
      const wrap = document.getElementById('deliveryAddressWrap');
      if (wrap) wrap.style.display = 'none';
      expandAddrAccordion();
      showCartAddrForm();
      return;
    }

    _savedAddresses = data.addresses;
    container.style.display = 'block';
    container.innerHTML = `
      ${data.addresses.map(a => {
        const addrParts = [
          a.full_name,
          a.address_line1,
          a.address_line2,
          a.city ? (a.city + (a.state ? ', ' + a.state : '') + (a.pincode ? ' - ' + a.pincode : '')) : '',
        ].filter(Boolean);
        const addrShort = addrParts.join(', ');
        return `
        <div class="addr-select-option ${a.is_default ? 'selected' : ''}"
             onclick="selectSavedAddress(this, '${esc(a.address || addrShort)}')"
             role="radio" aria-checked="${a.is_default ? 'true' : 'false'}">
          <input type="radio" name="saved_addr" value="${a.id}"
                 id="addr-${a.id}"
                 ${a.is_default ? 'checked' : ''}
                 onchange="selectSavedAddress(this.parentElement, '${esc(a.address || addrShort)}')">
          <label for="addr-${a.id}" style="display:contents;cursor:pointer;">
          <div style="flex:1;min-width:0;">
            <div class="addr-select-label">${esc(a.label)}${a.is_default ? ' \u00b7 Default' : ''}</div>
            <div class="addr-select-text">${esc(addrShort.substring(0, 60))}${addrShort.length > 60 ? '\u2026' : ''}</div>
          </div>
          <button class="addr-edit-btn" type="button" onclick="event.stopPropagation(); editSavedAddress('${a.id}')" title="Edit address" aria-label="Edit ${esc(a.label)} address">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
              <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
            </svg>
          </button>
        </div>`;
      }).join('')}
      <div class="addr-select-option" onclick="selectSavedAddress(this, '')" role="radio" aria-checked="false">
        <input type="radio" name="saved_addr" value="" id="addr-new">
        <label for="addr-new" style="display:contents;cursor:pointer;">
          <div>
            <div class="addr-select-label">Enter new address</div>
            <div class="addr-select-text">Type a different delivery address below</div>
          </div>
        </label>
      </div>`;

    const def = data.addresses.find(a => a.is_default);
    if (def) {
      const addrVal = def.address || '';
      document.getElementById('deliveryAddress').value = addrVal;
      updateAddrPreview(addrVal);
      setAddressDisplay(true);
    }
  } catch (e) { /* ignore */
    // If load fails, no preview update
  }
}

function updateAddrPreview(address) {
  const preview = document.getElementById('addrAccordionPreview');
  if (!preview) return;
  if (address && address.trim()) {
    preview.textContent = address.length > 35 ? address.substring(0, 35) + '…' : address;
    preview.style.display = 'inline';
  } else {
    preview.textContent = '';
    preview.style.display = 'none';
  }
}

function setAddressDisplay(readonly) {
  const ta = document.getElementById('deliveryAddress');
  if (!ta) return;
  ta.readOnly = !!readonly;
  ta.classList.toggle('addr-display', !!readonly);
}

function toggleAddrAccordion() {
  const body = document.getElementById('addrAccordionBody');
  const chevron = document.getElementById('addrAccordionChevron');
  if (!body || !chevron) return;
  const isOpen = body.style.maxHeight !== '0px';
  body.style.maxHeight = isOpen ? '0px' : '2000px';
  chevron.style.transform = isOpen ? 'rotate(0deg)' : 'rotate(180deg)';
  document.getElementById('addrAccordion').classList.toggle('collapsed', isOpen);
}

function collapseAddrAccordion() {
  const body = document.getElementById('addrAccordionBody');
  if (!body || body.style.maxHeight === '0px') return;
  toggleAddrAccordion();
}

function expandAddrAccordion() {
  const body = document.getElementById('addrAccordionBody');
  if (!body || body.style.maxHeight !== '0px') return;
  toggleAddrAccordion();
}

function selectSavedAddress(el, address) {
  document.querySelectorAll('.addr-select-option').forEach(o => o.classList.remove('selected'));
  el.classList.add('selected');
  el.querySelector('input[type="radio"]').checked = true;

  if (!address) {
    // 'Enter new address' clicked → hide textarea, expand accordion + show form
    const wrap = document.getElementById('deliveryAddressWrap');
    if (wrap) wrap.style.display = 'none';
    document.getElementById('deliveryAddress').value = '';
    expandAddrAccordion();
    showCartAddrForm();
  } else {
    // Saved address selected → show textarea, fill it, hide form, collapse accordion
    const wrap = document.getElementById('deliveryAddressWrap');
    if (wrap) wrap.style.display = 'block';
    document.getElementById('deliveryAddress').value = address;
    hideCartAddrForm();
    updateAddrPreview(address);
    setAddressDisplay(true);
    collapseAddrAccordion();
  }
}

function showCartAddrForm() {
  // Clear any saved address radio selection
  document.querySelectorAll('.addr-select-option').forEach(o => {
    o.classList.remove('selected');
    const r = o.querySelector('input[type="radio"]');
    if (r) r.checked = false;
  });
  // Reset form fields
  document.getElementById('cartAddrLabel').value = 'Home';
  document.getElementById('cartAddrName').value = '';
  document.getElementById('cartAddrLine1').value = '';
  document.getElementById('cartAddrLine2').value = '';
  document.getElementById('cartAddrCity').value = '';
  document.getElementById('cartAddrState').value = '';
  document.getElementById('cartAddrPincode').value = '';
  document.getElementById('cartAddrPhone').value = '';
  document.getElementById('cartAddrDefault').checked = false;
  document.getElementById('cartAddrId').value = '';
  document.getElementById('cartAddrSaveText').textContent = 'Save Address';
  // Show the form
  document.getElementById('cartAddrForm').style.display = 'block';
  // Scroll into view
  const formEl = document.getElementById('cartAddrForm');
  if (formEl) formEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function editSavedAddress(id) {
  const addr = _savedAddresses.find(a => String(a.id) === String(id));
  if (!addr) return;

  // Pre-fill the form with this address's data
  document.getElementById('cartAddrId').value = addr.id;
  document.getElementById('cartAddrLabel').value = addr.label || 'Home';
  document.getElementById('cartAddrName').value = addr.full_name || '';
  document.getElementById('cartAddrLine1').value = addr.address_line1 || '';
  document.getElementById('cartAddrLine2').value = addr.address_line2 || '';
  document.getElementById('cartAddrCity').value = addr.city || '';
  document.getElementById('cartAddrState').value = addr.state || '';
  document.getElementById('cartAddrPincode').value = addr.pincode || '';
  document.getElementById('cartAddrPhone').value = addr.phone || '';
  document.getElementById('cartAddrDefault').checked = !!addr.is_default;
  document.getElementById('cartAddrSaveText').textContent = 'Update Address';

  // Expand accordion if collapsed and show the form
  expandAddrAccordion();
  document.getElementById('cartAddrForm').style.display = 'block';

  // Scroll form into view
  const formEl = document.getElementById('cartAddrForm');
  if (formEl) formEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function hideCartAddrForm() {
  const form = document.getElementById('cartAddrForm');
  if (form) form.style.display = 'none';
  // Show the textarea when canceling form
  const wrap = document.getElementById('deliveryAddressWrap');
  if (wrap) wrap.style.display = 'block';
}

async function saveCartAddress() {
  const label        = document.getElementById('cartAddrLabel').value;
  const full_name    = document.getElementById('cartAddrName').value.trim();
  const address_line1 = document.getElementById('cartAddrLine1').value.trim();
  const address_line2 = document.getElementById('cartAddrLine2').value.trim();
  const city         = document.getElementById('cartAddrCity').value.trim();
  const state        = document.getElementById('cartAddrState').value;
  const pincode      = document.getElementById('cartAddrPincode').value.trim();
  const phone        = document.getElementById('cartAddrPhone').value.trim();
  const isDefault    = document.getElementById('cartAddrDefault').checked;

  // Validation
  if (!full_name) { showFsDialog('Missing Name', 'Please enter the recipient full name.'); return; }
  if (!address_line1) { showFsDialog('Missing Address', 'Please enter address line 1.'); return; }
  if (!city) { showFsDialog('Missing City', 'Please enter the city.'); return; }
  if (!state) { showFsDialog('Missing State', 'Please select a state.'); return; }
  if (!/^\d{6}$/.test(pincode)) { showFsDialog('Invalid Pincode', 'Please enter a valid 6-digit pincode.'); return; }

  const btn     = document.getElementById('cartAddrSaveBtn');
  const btnText = document.getElementById('cartAddrSaveText');
  const spinner = document.getElementById('cartAddrSpinner');
  btn.disabled = true; btnText.textContent = 'Saving…'; spinner.style.display = 'inline-block'; spinner.classList.add('active');

  try {
    const addrId = document.getElementById('cartAddrId').value;
    const isEditing = addrId && addrId !== '';
    const action = isEditing ? 'update_address' : 'save_address';
    const body = { label, full_name, address_line1, address_line2, city, state, pincode, phone, is_default: isDefault };
    if (isEditing) body.id = addrId;

    const res = await fetch(fsUrl('api/user-features.php?action=' + action), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    const data = await res.json();
    if (data.success) {
      // Build the full address string and fill the textarea
      const parts = [
        full_name,
        address_line1,
        address_line2,
        city + (state ? ', ' + state : '') + (pincode ? ' - ' + pincode : ''),
      ].filter(Boolean);
      const filledAddress = parts.join(', ');
      document.getElementById('deliveryAddress').value = filledAddress;
      hideCartAddrForm();
      // Show the textarea with the filled address
      const wrap = document.getElementById('deliveryAddressWrap');
      if (wrap) wrap.style.display = 'block';
      updateAddrPreview(filledAddress);
      setAddressDisplay(true);
      collapseAddrAccordion();
      // Reload saved addresses to show updated list
      // Note: loadSavedAddresses may overwrite the textarea with default,
      // so we re-apply our address after it completes
      await loadSavedAddresses();
      document.getElementById('deliveryAddress').value = filledAddress;
    } else {
      showFsDialog('Save Failed', data.message || 'Failed to save address.');
    }
  } catch (e) {
    showFsDialog('Network Error', 'Network error. Please try again.');
  } finally {
    btn.disabled = false;
    btnText.textContent = 'Save Address';
    spinner.style.display = 'none';
    spinner.classList.remove('active');
  }
}

function esc(str) {
  return (str || '').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

const SVG_TRASH = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none"
  stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
  <polyline points="3 6 5 6 21 6"/>
  <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
  <path d="M10 11v6M14 11v6"/>
  <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
</svg>`;

function renderCart() {
  const items         = Cart.get();
  const emptyState    = document.getElementById('emptyCartState');
  const filledContent = document.getElementById('cartFilledContent');
  
  if (!emptyState || !filledContent) {
    console.warn('Cart container elements not found in DOM');
    return;
  }

  if (items.length === 0) {
    emptyState.style.display    = 'flex';
    filledContent.style.display = 'none';
    updateStickyBar();
    return;
  }

  emptyState.style.display    = 'none';
  filledContent.style.display = 'block';
  const list = document.getElementById('cartItemsList');
  if (list) {
    list.innerHTML = items.map(function(item) { return buildRow(item); }).join('');
  }
  refreshBill();
}

var BUNDLED_PHOTOS = ['cabbage', 'capsicum', 'carrot', 'cauliflower', 'onion', 'potato', 'spinach', 'tomato'];

/** Small photo for a cart row: the saved image, else a bundled one, else a letter tile. */
function cartPhotoHtml(item) {
  var src = (item.img && !/placeholder/i.test(item.img)) ? item.img : '';
  if (!src) {
    var first = String(item.name || '').toLowerCase().split(/[^a-z]+/)[0];
    if (BUNDLED_PHOTOS.indexOf(first) !== -1) {
      var rel = 'assets/images/vegetables/' + first + '.jpg';
      src = (typeof fsUrl === 'function') ? fsUrl(rel) : '/' + rel;
    }
  }
  var initial = esc(String(item.name || '?').trim().charAt(0).toUpperCase());
  return '    <div class="ci-img' + (src ? '' : ' no-photo') + '">'
    + (src ? '<img src="' + esc(src) + '" alt="" loading="lazy" onerror="this.parentElement.classList.add(\x27no-photo\x27);this.remove()">' : '')
    + '<span class="ci-initial" aria-hidden="true">' + initial + '</span></div>';
}

function buildRow(item) {
  const weight = isWeightBased(item.unit);
  // For weight items, trash only at minimum preset (250g = 0.25)
  // For non-weight, trash at qty <= 1
  const isOne  = weight ? item.qty <= WEIGHT_VALUES[1] : item.qty <= 1;

  var minusOrTrash = function(btnId) {
    if (isOne) {
      return '<button class="cqty-btn cqty-del" id="' + btnId + '" onclick="' + (weight ? 'cartCycleQty' : 'cartQtyChange') + '(\'' + item.id + '\',-1)" title="Remove" aria-label="Remove ' + item.name + ' from cart">' + SVG_TRASH + '</button>';
    } else {
      return '<button class="cqty-btn cqty-minus" id="' + btnId + '" onclick="' + (weight ? 'cartCycleQty' : 'cartQtyChange') + '(\'' + item.id + '\',-1)" aria-label="Decrease quantity of ' + item.name + '">\u2212</button>';
    }
  };

  return [
    '<div class="ci-row" id="row-' + item.id + '">',
    '  <div class="ci-top">',
        cartPhotoHtml(item),
    '    <div class="ci-meta">',
    '      <div class="ci-name">' + esc(item.name) + '</div>',
    '      <div class="ci-price-unit">\u20B9' + Number(item.price) + ' / ' + esc(item.unit) + '</div>',
    '      <div class="ci-qty-desktop" id="cqty-wrap-' + item.id + '">',
    '        ' + minusOrTrash('cbtn-minus-' + item.id) + '',
    (weight
      ? '        <input class="cqty-input cqty-weight-input" type="text" readonly value="' + weightLabel(item.qty) + '" id="cqty-' + item.id + '">'
      : '        <input class="cqty-input" type="number" min="1" max="999" value="' + item.qty + '" id="cqty-' + item.id + '" onchange="cartQtyInputChange(\'' + item.id + '\',this.value)">'
    ) + '',
    '        <button class="cqty-btn cqty-plus" onclick="' + (weight ? 'cartCycleQty' : 'cartQtyChange') + '(\'' + item.id + '\',1)" aria-label="Increase quantity of ' + item.name + '">+</button>',
    '      </div>',
    '    </div>',
    '    <div class="ci-line-price" id="cprice-' + item.id + '">\u20B9' + (item.qty * item.price).toLocaleString('en-IN') + '</div>',
    '  </div>',
    '  <div class="ci-bottom" id="cqty-wrap-m-' + item.id + '">',
    '    ' + minusOrTrash('cbtn-minus-m-' + item.id) + '',
    (weight
      ? '    <input class="cqty-input cqty-weight-input" type="text" readonly value="' + weightLabel(item.qty) + '" id="cqty-m-' + item.id + '">'
      : '    <input class="cqty-input" type="number" min="1" max="999" value="' + item.qty + '" id="cqty-m-' + item.id + '" onchange="cartQtyInputChange(\'' + item.id + '\',this.value)">'
    ) + '',
    '    <button class="cqty-btn cqty-plus" onclick="' + (weight ? 'cartCycleQty' : 'cartQtyChange') + '(\'' + item.id + '\',1)">+</button>',
    '  </div>',
    '</div>'
  ].join('\n');
}

/** Cycle weight-based qty through presets (used for Kg items in cart) */
function cartCycleQty(id, delta) {
  const items = Cart.get();
  const item  = items.find(i => i.id === id);
  if (!item) return;
  const newQty = nextWeight(item.qty, delta);
  if (newQty === item.qty) return;
  if (newQty <= 0) {
    Cart.remove(id);
    renderCart();
    updateBadges();
    updateStickyBar();
    return;
  }
  Cart.set(id, item.name, item.img, newQty, item.price, item.unit);
  patchRow(id, newQty, item.price);
  refreshBill();
  updateBadges();
  updateStickyBar();
}

function cartQtyChange(id, delta) {
  const items = Cart.get();
  const item  = items.find(i => i.id === id);
  if (!item) return;
  const newQty = item.qty + delta;
  if (newQty <= 0) {
    Cart.remove(id);
    renderCart();
    updateBadges();
    updateStickyBar();
    return;
  }
  if (newQty > 100) {
    showFsDialog('Maximum Quantity', 'Maximum quantity is 100 per item.', null, 'ok');
    return;
  }
  Cart.set(id, item.name, item.img, newQty, item.price, item.unit);
  patchRow(id, newQty, item.price);
  refreshBill();
  updateBadges();
  updateStickyBar();
}

function cartQtyInputChange(id, rawVal) {
  let qty = parseInt(rawVal);
  if (isNaN(qty) || qty < 1) qty = 1;
  if (qty > 100) qty = 100;
  const items = Cart.get();
  const item  = items.find(i => i.id === id);
  if (!item) return;
  Cart.set(id, item.name, item.img, qty, item.price, item.unit);
  patchRow(id, qty, item.price);
  refreshBill();
  updateBadges();
  updateStickyBar();
}

function patchRow(id, qty, price) {
  const items = Cart.get();
  const item  = items.find(i => i.id === id);
  const weight = item && isWeightBased(item.unit);

  // Update input values
  ['cqty-' + id, 'cqty-m-' + id].forEach(function(elId) {
    const el = document.getElementById(elId);
    if (el) el.value = weight ? weightLabel(qty) : qty;
  });

  // Update minus/trash buttons
  const showTrash = weight ? qty <= WEIGHT_VALUES[1] : qty <= 1;
  ['cbtn-minus-' + id, 'cbtn-minus-m-' + id].forEach(function(btnId) {
    const btn = document.getElementById(btnId);
    if (!btn) return;
    if (showTrash) {
      btn.className = 'cqty-btn cqty-del';
      btn.title     = 'Remove';
      btn.innerHTML = SVG_TRASH;
    } else {
      btn.className = 'cqty-btn cqty-minus';
      btn.title     = '';
      btn.innerHTML = '\u2212';
    }
  });

  const priceEl = document.getElementById('cprice-' + id);
  if (priceEl) priceEl.textContent = '\u20B9' + (qty * price).toLocaleString('en-IN');
}

function refreshBill() {
  const subtotal        = Cart.subtotal();
  const freeDeliveryMin = window.FREE_DELIVERY_MIN || 500;
  const freeDelivery    = subtotal >= freeDeliveryMin;
  const transport       = freeDelivery ? 0 : TRANSPORT;
  const total           = subtotal + transport;
  const subEl = document.getElementById('billSubtotal');
  if (subEl) subEl.textContent = '\u20B9' + subtotal.toLocaleString('en-IN');
  const transportRow = document.getElementById('transportRow');
  const transportPrice = document.getElementById('billTransportPrice');
  const freeRow = document.getElementById('freeDeliveryRow');
  if (freeDelivery) {
    if (transportRow) transportRow.style.display = 'none';
    if (freeRow) freeRow.style.display = 'flex';
  } else {
    if (transportRow) transportRow.style.display = 'flex';
    if (freeRow) freeRow.style.display = 'none';
    if (transportPrice) transportPrice.textContent = '\u20B9' + transport.toLocaleString('en-IN');
  }
  const totEl = document.getElementById('billTotal');
  if (totEl) totEl.textContent = '\u20B9' + total.toLocaleString('en-IN');
  const barTotal = document.getElementById('placeBarTotal');
  if (barTotal) barTotal.textContent = '\u20B9' + total.toLocaleString('en-IN');
  const barNote = document.getElementById('placeBarNote');
  if (barNote) {
    const short = (window.MIN_ORDER || 100) - subtotal;
    barNote.textContent = short > 0 ? 'Add \u20B9' + short.toLocaleString('en-IN') + ' more'
      : transport ? 'incl. \u20B9' + transport + ' delivery' : 'Free delivery';
  }
  updateMinOrderProgress(subtotal);
}

function updateMinOrderProgress(subtotal) {
  const minOrder   = window.MIN_ORDER || 100;
  const freeMin    = window.FREE_DELIVERY_MIN || 500;
  const progressEl = document.getElementById('minOrderProgress');
  if (!progressEl) return;
  if (subtotal === 0) {
    progressEl.style.display = 'none';
    return;
  }
  progressEl.style.display = 'block';
  const pct        = Math.min(100, (subtotal / freeMin) * 100);
  const remaining  = Math.max(0, freeMin - subtotal);
  const barFill    = progressEl.querySelector('.mop-bar-fill');
  const barText    = progressEl.querySelector('.mop-text');
  if (barFill) barFill.style.width = pct + '%';
  if (barText) {
    if (subtotal >= freeMin) {
      barText.innerHTML = '<strong>Free delivery</strong>';
    } else if (subtotal < minOrder) {
      barText.innerHTML = 'Add \u20B9' + (minOrder - subtotal).toLocaleString('en-IN') + ' more (min. \u20B9' + minOrder.toLocaleString('en-IN') + ' order)';
    } else {
      barText.innerHTML = 'Add \u20B9' + remaining.toLocaleString('en-IN') + ' more for <strong>free delivery</strong>';
    }
  }
}

function removeCartItem(id) {
  Cart.remove(id);
  renderCart();
  updateBadges();
  updateStickyBar();
}

function clearAllCart() {
  document.getElementById('clearDialogBackdrop').classList.add('visible');
  document.getElementById('clearDialog').classList.add('visible');
}
function closeClearDialog() {
  document.getElementById('clearDialogBackdrop').classList.remove('visible');
  document.getElementById('clearDialog').classList.remove('visible');
}
function confirmClearAll() {
  closeClearDialog();
  Cart.clear();
  renderCart();
  updateBadges();
  updateStickyBar();
}

// ══════════════════════════════════════════════════════════════
// MIN ORDER DIALOG
// ══════════════════════════════════════════════════════════════

function showMinOrderDialog(subtotal, minOrder) {
  const backdrop = document.getElementById('minOrderBackdrop');
  const dialog = document.getElementById('minOrderDialog');
  if (!backdrop || !dialog) return;
  document.getElementById('minOrderCurrent').textContent = '\u20B9' + subtotal.toLocaleString('en-IN');
  document.getElementById('minOrderRequired').textContent = '\u20B9' + minOrder.toLocaleString('en-IN');
  document.getElementById('minOrderShortfall').textContent = '\u20B9' + (minOrder - subtotal).toLocaleString('en-IN');
  backdrop.classList.add('visible');
  dialog.classList.add('visible');
}

function closeMinOrderDialog() {
  const backdrop = document.getElementById('minOrderBackdrop');
  const dialog = document.getElementById('minOrderDialog');
  if (backdrop) backdrop.classList.remove('visible');
  if (dialog) dialog.classList.remove('visible');
}

function updateBadges() {
  const count = Cart.count();
  ['cartBadge', 'navCartBadge'].forEach(function(id) {
    const el = document.getElementById(id);
    if (el) { el.textContent = count; el.classList.toggle('hidden', count === 0); }
  });
}

function updateStickyBar() {
  const uniqueCount = Cart.count();
  const subtotal    = Cart.subtotal();
  const bar         = document.getElementById('stickyCartBar');
  if (!bar) return;
  bar.classList.toggle('visible', uniqueCount > 0);
  const countEl = bar.querySelector('.cart-bar-count');
  const totalEl = bar.querySelector('.cart-bar-total');
  if (countEl) countEl.textContent = uniqueCount + ' ' + (uniqueCount === 1 ? 'Item' : 'Items');
  if (totalEl) totalEl.textContent = '\u20B9' + subtotal.toLocaleString('en-IN');
}

// ── Submit order ──────────────────────────────────────────────
async function submitOrder() {
  const items = Cart.get();
  if (!items.length) { showFsDialog('Empty Cart', 'Your cart is empty.'); return; }

  // ── Min order check ────────────────────────────────────────
  const subtotal = Cart.subtotal();
  if (subtotal < MIN_ORDER) {
    showMinOrderDialog(subtotal, MIN_ORDER);
    return;
  }

  // ── Store closed check ─────────────────────────────────────
  if (window.STORE_OPEN === false) {
    showFsDialog('Store Closed', 'We are currently closed. You can add items and place the order when we open.');
    return;
  }

  // ── Delivery type + date (auto-computed) ──────────────────
  const deliveryType = document.querySelector('input[name="deliveryType"]:checked')?.value || 'next_day';
  const deliveryDate = getDeliveryDate();
  if (!deliveryDate) { showFsDialog('Missing Date', 'Please select a delivery date.'); return; }

  const today = new Date(); today.setHours(0, 0, 0, 0);
  if (new Date(deliveryDate) < today) {
    showFsDialog('Invalid Date', 'Delivery date cannot be in the past.'); return;
  }

  // ── Customer info ──────────────────────────────────────────
  const customerType = window.CUSTOMER_TYPE || 'guest';
  const instructions = document.getElementById('orderInstructions')?.value.trim() || '';

  let customerName = '', customerPhone = '', deliveryAddress = '';

  if (customerType === 'public') {
    customerName    = document.getElementById('hotelName')?.value               || '';
    customerPhone   = document.getElementById('hotelContact')?.value            || '';
    deliveryAddress = document.getElementById('deliveryAddress')?.value.trim()  || '';
    if (!deliveryAddress) { showFsDialog('Missing Address', 'Please enter your delivery address.'); return; }
  } else {
    customerName    = document.getElementById('guestName')?.value.trim()    || '';
    customerPhone   = document.getElementById('guestPhone')?.value.trim()   || '';
    deliveryAddress = document.getElementById('guestAddress')?.value.trim() || '';
    if (!customerName)   { showFsDialog('Missing Name', 'Please enter your name.'); return; }
    if (!customerPhone)  { showFsDialog('Missing Phone', 'Please enter your phone number.'); return; }
    if (!deliveryAddress){ showFsDialog('Missing Address', 'Please enter your delivery address.'); return; }
  }

  // ── Delivery fee ───────────────────────────────────────────
  const freeThreshold = window.FREE_DELIVERY_MIN || 500;
  const effectiveFee = subtotal >= freeThreshold ? 0 : TRANSPORT;
  const total = subtotal + effectiveFee;

  // ── Payment method ─────────────────────────────────────────
  const paymentMethod = document.querySelector('input[name="paymentMethod"]:checked')?.value || 'cod';

  // ── Build payload for api/place-order.php ──────────────────
  const payload = {
    customer_type:    customerType,
    customer_name:    customerName,
    customer_phone:   customerPhone,
    delivery_address: deliveryAddress,
    delivery_date:    deliveryDate,
    delivery_type:    deliveryType,
    delivery_fee:     effectiveFee,
    payment_method:   paymentMethod,
    subtotal:         subtotal,
    total:            total,
    instructions:     instructions,
    items:            items.map(function(i) { return { id: i.id, name: i.name, qty: i.qty, unit: i.unit, price: i.price }; }),
  };

  // ── Store payload and show confirmation dialog ─────────────
  window._pendingOrder = { payload: payload, items: items, total: total, deliveryDate: deliveryDate };
  showSubmitConfirm(items.length, deliveryDate, total);
}

// ══════════════════════════════════════════════════════════════
// SUBMIT CONFIRMATION DIALOG
// ══════════════════════════════════════════════════════════════

function showSubmitConfirm(itemCount, deliveryDate, total) {
  document.getElementById('confirmItemCount').textContent = itemCount + ' ' + (itemCount === 1 ? 'item' : 'items');
  document.getElementById('confirmDeliveryDate').textContent = new Date(deliveryDate + 'T00:00:00').toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' });
  document.getElementById('confirmTotal').textContent = '\u20B9' + total.toLocaleString('en-IN');
  document.getElementById('submitConfirmBackdrop').classList.add('visible');
  document.getElementById('submitConfirmDialog').classList.add('visible');
}

function closeSubmitConfirm() {
  document.getElementById('submitConfirmBackdrop').classList.remove('visible');
  document.getElementById('submitConfirmDialog').classList.remove('visible');
}

async function confirmSubmitOrder() {
  const pending = window._pendingOrder;
  if (!pending) return;
  const obj = pending;
  const isRazorpay = obj.payload.payment_method === 'razorpay';
  const confirmBtn = document.getElementById('confirmSubmitText');
  const spinner = document.getElementById('confirmSubmitSpinner');
  const confirmDialogBtn = document.querySelector('#submitConfirmDialog .fs-dialog-confirm');
  if (confirmBtn) confirmBtn.textContent = 'Placing\u2026';
  if (spinner) spinner.style.display = 'inline-block';
  if (confirmDialogBtn) confirmDialogBtn.disabled = true;

  try {
    if (isRazorpay) {
      // ── Razorpay flow: create order first, then pay, then place order ──

      // Step 1: Create Razorpay order
      const createRes = await fetch(fsUrl('api/razorpay.php?action=create_order'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          items: obj.payload.items.map(function(i) { return { id: i.id, qty: i.qty }; }),
        }),
      });
      const createData = await createRes.json();
      if (!createData.success) {
        throw new Error(createData.message || 'Could not initiate payment. Please try again.');
      }

      // Step 2: Open Razorpay Checkout
      const paymentResult = await new Promise((resolve, reject) => {
        const options = {
          key: createData.key_id,
          amount: createData.amount,
          currency: createData.currency || 'INR',
          name: 'FreshSupply',
          description: 'Order payment',
          order_id: createData.razorpay_order_id,
          prefill: {
            name: obj.payload.customer_name || '',
            contact: obj.payload.customer_phone || '',
          },
          theme: { color: 'var(--fs-leaf)' },
          handler: function(response) {
            resolve(response);
          },
          modal: {
            ondismiss: function() {
              reject(new Error('Payment cancelled.'));
            },
          },
        };
        const rzp = new Razorpay(options);
        rzp.open();
      });

      // Step 3: Verify payment signature
      const verifyRes = await fetch(fsUrl('api/razorpay.php?action=verify'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          razorpay_order_id:   paymentResult.razorpay_order_id,
          razorpay_payment_id: paymentResult.razorpay_payment_id,
          razorpay_signature:  paymentResult.razorpay_signature,
        }),
      });
      const verifyData = await verifyRes.json();
      if (!verifyData.success) {
        throw new Error('Payment verification failed. Please contact support.');
      }

      // Step 4: Place the order with payment reference
      obj.payload.payment_id = paymentResult.razorpay_payment_id;
      obj.payload.razorpay_order_id = paymentResult.razorpay_order_id;
      obj.payload.razorpay_signature = paymentResult.razorpay_signature;
    }

    // ── Place order ──────────────────────────────────────────
    const res  = await fetch(fsUrl('api/place-order.php'), {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify(obj.payload),
    });
    const data = await res.json();
    if (!data.success) {
      throw new Error(data.message || 'Order could not be placed. Please try again.');
    }
    const orderId   = data.order_id || '';
    const savedTotal = data.total || obj.total;
    closeSubmitConfirm();
    showSuccessScreen(obj.payload, obj.items, savedTotal, obj.deliveryDate, orderId);
    Cart.clear();
    window._pendingOrder = null;
  } catch (err) {
    showFsDialog('Order Failed', err.message || 'Something went wrong. Your cart has been preserved.');
  } finally {
    if (confirmBtn) confirmBtn.textContent = 'Confirm & Place Order';
    if (spinner) spinner.style.display = 'none';
    if (confirmDialogBtn) confirmDialogBtn.disabled = false;
  }
}

function showSuccessScreen(payload, items, total, deliveryDate, orderId) {
  const cartContent = document.getElementById('cartContent') || document.getElementById('main-content');
  if (cartContent) cartContent.style.display = 'none';
  const screen = document.getElementById('successScreen');
  screen.classList.add('visible');

  const dateFormatted = new Date((deliveryDate || payload.delivery_date) + 'T00:00:00').toLocaleDateString('en-IN', { weekday: 'short', year: 'numeric', month: 'short', day: 'numeric' });
  const displayOrderId = orderId || payload.order_id || 'ORD-' + Math.random().toString(36).toUpperCase().substr(2, 6);
  const waNumber = window.SUPPLIER_WHATSAPP || '9999999999';
  const waMsg    = encodeURIComponent('Hi! I just placed order ' + displayOrderId + ' on FreshSupply.');
  const typeDisplay = payload.delivery_type === 'same_day' ? ' (Same Day)' : '';
  const isLoggedIn = window.CUSTOMER_TYPE === 'public';

  var detailsHtml = [
    '<div class="success-detail-row"><span class="success-detail-label">Order ID</span><span class="success-detail-value" style="color:var(--green-primary)">' + displayOrderId + '</span></div>',
    '<div class="success-detail-row"><span class="success-detail-label">Name</span><span class="success-detail-value">' + esc(payload.customer_name || payload.hotel_name || '') + '</span></div>',
    '<div class="success-detail-row"><span class="success-detail-label">Delivery</span><span class="success-detail-value">' + dateFormatted + typeDisplay + '</span></div>',
    '<div class="success-detail-row"><span class="success-detail-label">Items</span><span class="success-detail-value">' + items.length + ' ' + (items.length === 1 ? 'vegetable' : 'vegetables') + '</span></div>',
    '<div class="success-detail-row"><span class="success-detail-label">Total</span><span class="success-detail-value" style="color:var(--green-primary)">\u20B9' + total.toLocaleString('en-IN') + '</span></div>',
    '<div class="success-detail-row"><span class="success-detail-label">Payment</span><span class="success-detail-value">' + (payload.payment_method === 'razorpay' ? 'Razorpay (Paid)' : 'Cash on Delivery') + '</span></div>'
  ];
  if (payload.delivery_address) {
    detailsHtml.push('<div class="success-detail-row"><span class="success-detail-label">Address</span><span class="success-detail-value">' + esc(payload.delivery_address) + '</span></div>');
  }
  if (payload.instructions) {
    detailsHtml.push('<div class="success-detail-row"><span class="success-detail-label">Notes</span><span class="success-detail-value">' + esc(payload.instructions) + '</span></div>');
  }
  detailsHtml.push('<div class="success-detail-row" style="border-bottom:none;padding-top:12px;"><span class="success-detail-label">Contact</span><a href="https://wa.me/' + waNumber + '?text=' + waMsg + '" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:6px;background:#25D366;color:#fff;padding:6px 14px;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;transition:0.2s;"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg> WhatsApp Supplier</a></div>');

  document.getElementById('successDetails').innerHTML = detailsHtml.join('\n');

  // Add action buttons below the details
  const actionsEl = document.getElementById('successActions');
  if (actionsEl) {
    var actionsHtml = '';
    // Track Order button
    if (displayOrderId) {
      actionsHtml += '<a href="track-order.php?order_id=' + encodeURIComponent(displayOrderId) + '" style="display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 24px;background:var(--fs-surface-2);color:#3A3A32;border-radius:14px;font-size:14px;font-weight:600;text-decoration:none;transition:0.2s;width:100%;box-sizing:border-box;">Track This Order</a>';
    }
    // My Orders button for logged-in users
    if (isLoggedIn) {
      actionsHtml += '<a href="my-account.php" style="display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 24px;background:transparent;color:var(--fs-ink-2);border:1.5px solid var(--fs-line);border-radius:14px;font-size:13px;font-weight:600;text-decoration:none;transition:0.2s;width:100%;box-sizing:border-box;margin-top:8px;">View My Orders</a>';
    }
    actionsEl.innerHTML = actionsHtml;

    // Start auto-redirect countdown for logged-in users
    if (isLoggedIn && displayOrderId) {
      startRedirectCountdown();
    }
  }

  window.scrollTo({ top: 0, behavior: 'smooth' });
}

// ── Auto-redirect countdown for logged-in users ────────────────
function startRedirectCountdown() {
  let countdown = 15;
  let cancelled = false;
  const bar = document.createElement('div');
  bar.style.cssText = 'display:inline-flex;align-items:center;gap:8px;font-size:12px;color:var(--fs-ink-3);margin-top:12px;animation:fadeInUp 0.4s ease;';
  bar.innerHTML = `
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
    </svg>
    Redirecting to your orders in <span id="successRedirectCount" style="display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;background:var(--fs-surface-2);border-radius:50%;font-size:11px;font-weight:700;color:var(--fs-ink-2);">15</span>s
    <a href="javascript:void(0)" onclick="window._cancelRedirect=true;this.parentElement.style.display='none'" style="color:var(--fs-leaf);font-weight:600;text-decoration:none;margin-left:4px;">Stay</a>
  `;

  const container = document.getElementById('successActions');
  if (container) container.parentElement.appendChild(bar);

  const timer = setInterval(function() {
    countdown--;
    if (window._cancelRedirect) { clearInterval(timer); return; }
    const el = document.getElementById('successRedirectCount');
    if (el) el.textContent = countdown;
    if (countdown <= 0) {
      clearInterval(timer);
      window.location.href = 'my-account.php';
    }
  }, 1000);
}
 
