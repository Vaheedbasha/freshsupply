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
    initPlaceBar();
    loadSavedAddresses().then(initCheckoutDraft, initCheckoutDraft);
    syncLimits();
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

});

// ══════════════════════════════════════════════════════════════
// PAYMENT METHOD: cash or UPI on delivery (the delivery person records which)
// ══════════════════════════════════════════════════════════════

function initPaymentMethod() {
  const cod = document.getElementById('payCOD'), upi = document.getElementById('payUPI');
  if (cod) cod.disabled = window.COD_ENABLED !== 1;
  if (cod && cod.disabled && upi) upi.checked = true;
}

// ══════════════════════════════════════════════════════════════
// DELIVERY TYPE (Same-day / Next-day)
// ══════════════════════════════════════════════════════════════

function initDeliveryType() {
  const now = new Date();
  const cutoffStr = window.CUTOFF_TIME || '19:00';
  const [cutH, cutM] = cutoffStr.split(':').map(Number);
  const cutoff = new Date(now.getFullYear(), now.getMonth(), now.getDate(), cutH, cutM);
  const isBeforeCutoff = now <= cutoff;
  const dayText = d => d.toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' });

  const sameInput = document.getElementById('dtypeSame');
  const sameText  = document.getElementById('dtypeSameLabelText');
  const nextText  = document.getElementById('dtypeNextLabelText');

  const tomorrow = new Date(now); tomorrow.setDate(tomorrow.getDate() + 1);
  if (nextText) nextText.textContent = dayText(tomorrow);

  if (isBeforeCutoff) {
    sameInput.disabled = false;
    sameText.textContent = 'Today, order by ' + timeText(cutoff);
    sameInput.checked = true;
  } else {
    sameInput.disabled = true;
    sameText.textContent = 'Cutoff at ' + timeText(cutoff) + ' passed';
    document.getElementById('dtypeNext').checked = true;
  }
  updateSlots();
}

/** The time on this phone as "09:05", to compare with slot start times. */
function clockNow() {
  const d = new Date();
  return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
}

/** "4:45 PM" */
function timeText(d) {
  return ((d.getHours() % 12) || 12) + ':' + String(d.getMinutes()).padStart(2, '0') + (d.getHours() < 12 ? ' AM' : ' PM');
}

/** When an order placed now would arrive: the area's travel time from now, never counted before deliveries start. */
function promisedTime() {
  const sel = document.getElementById('deliveryArea');
  const o = sel && sel.value ? sel.options[sel.selectedIndex] : null;
  if (!o) return '';
  const today = (document.querySelector('input[name="deliveryType"]:checked') || {}).value === 'same_day';
  const now = new Date(), from = new Date(now);
  if (!today) from.setDate(from.getDate() + 1);
  const [h, m] = (window.DAY_START || '06:30').split(':').map(Number);
  from.setHours(h, m, 0, 0);
  if (today && now > from) from.setTime(now.getTime());
  return timeText(new Date(from.getTime() + Number(o.dataset.minutes || 45) * 60000));
}

/** Every slot of the day, read once from the list the page came with. */
let _allSlots = null;
function allSlots() {
  if (!_allSlots) {
    const sel = document.getElementById('deliverySlot');
    _allSlots = sel ? Array.prototype.map.call(sel.options, o => ({ id: o.value, start: o.dataset.start, label: o.textContent.trim() })) : [];
  }
  return _allSlots;
}

/** For today only the slots still to come are offered; the next one is picked unless the customer chose another. */
function updateSlots() {
  const sel = document.getElementById('deliverySlot');
  if (!sel) return;
  const slots = allSlots();   // read before the list is rebuilt
  const today = (document.querySelector('input[name="deliveryType"]:checked') || {}).value === 'same_day';
  const now = clockNow(), keep = sel.dataset.byHand ? sel.value : '';
  sel.textContent = '';
  slots.filter(s => !today || !s.id || s.start > now).forEach(s => sel.add(new Option(s.label, s.id)));
  if (keep && Array.prototype.some.call(sel.options, o => o.value === keep)) sel.value = keep;
  showAreaNote();
}

function chosenSlot() {
  const sel = document.getElementById('deliverySlot');
  return sel && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
}

/** The selected look comes from the stylesheet (:checked / :disabled); the slots depend on the day. */
function onDeliveryTypeChange() { updateSlots(); }

// ══════════════════════════════════════════════════════════════
// AREA (required). Picked by hand, read from the typed address, or suggested by the location.
// ══════════════════════════════════════════════════════════════
let areaFrom = '';   // '', 'hand', 'text' or 'gps'

/** A name or address as plain words, so "V.V. Nagar" and "VV Nagar" are the same (matches fs_area_key in PHP). */
function areaKey(text) {
  const words = String(text || '').toLowerCase().replace(/\([^)]*\)/g, ' ').replace(/\./g, ' ')
    .replace(/[^\p{L}\p{M}\p{N}]+/gu, ' ').trim().split(' ');
  const out = [];
  let single = false;
  words.forEach(w => {
    const one = w.length === 1 && /\p{L}/u.test(w);
    if (one && single) out[out.length - 1] += w; else out.push(w);
    single = one;
  });
  return out.join(' ');
}

/** The listed area written in this address (the longest name wins), or ''. */
function areaInText(text) {
  const sel = document.getElementById('deliveryArea');
  if (!sel) return '';
  const hay = ' ' + areaKey(text) + ' ';
  let best = '', len = 0;
  Array.prototype.forEach.call(sel.options, o => {
    const k = o.value ? areaKey(o.value) : '';
    if (k && k.length > len && hay.indexOf(' ' + k + ' ') !== -1) { best = o.value; len = k.length; }
  });
  return best;
}

function showAreaNote() {
  const sel = document.getElementById('deliveryArea'), note = document.getElementById('areaNote');
  if (!sel || !note) return;
  const slot = chosenSlot();
  const due = slot && slot.value ? '' : promisedTime();   // a chosen slot speaks for itself
  note.hidden = !due;
  if (!due) { note.textContent = ''; return; }
  const today = (document.querySelector('input[name="deliveryType"]:checked') || {}).value === 'same_day';
  note.textContent = sel.value + (today ? ': arriving by about ' : ': arriving tomorrow by about ') + due + '.';
}

function setArea(name, from) {
  const sel = document.getElementById('deliveryArea');
  if (!sel) return;
  sel.value = name;
  areaFrom = sel.value ? from : (from === 'hand' ? 'hand' : '');
  showAreaNote();
}

/** Follow what the address says, unless the customer chose the area themselves. */
function autoArea() {
  if (areaFrom === 'hand') return;
  const box = document.getElementById('deliveryAddress') || document.getElementById('guestAddress');
  const found = box ? areaInText(box.value) : '';
  if (found) setArea(found, 'text');
  else if (areaFrom === 'text') setArea('', '');
}

function initArea() {
  const sel = document.getElementById('deliveryArea');
  if (!sel) return;
  sel.addEventListener('change', () => { areaFrom = 'hand'; showAreaNote(); });
  const slot = document.getElementById('deliverySlot');
  if (slot) slot.addEventListener('change', () => { slot.dataset.byHand = '1'; showAreaNote(); });
  ['deliveryAddress', 'guestAddress'].forEach(id => {
    const box = document.getElementById(id);
    if (box) box.addEventListener('input', autoArea);
  });
  autoArea();
  showAreaNote();
}

/** Kilometres between two points (good enough for a town). */
function kmBetween(aLat, aLng, bLat, bLng) {
  const rad = v => v * Math.PI / 180;
  const x = rad(bLng - aLng) * Math.cos(rad((aLat + bLat) / 2)), y = rad(bLat - aLat);
  return Math.sqrt(x * x + y * y) * 6371;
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
      // No saved addresses: the plain address box is all that is needed
      const acc = document.getElementById('addrAccordion');
      if (acc) acc.style.display = 'none';
      return;
    }

    _savedAddresses = data.addresses;
    container.style.display = 'block';
    const accBox = document.getElementById('addrAccordion');
    if (accBox) accBox.style.display = '';
    if (!data.addresses.some(a => a.is_default)) data.addresses[0].is_default = 1;   // something is always chosen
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
  clearLocationPin();   // a pin from "my current location" belongs to the address typed then, not to this one
  document.querySelectorAll('.addr-select-option').forEach(o => o.classList.remove('selected'));
  el.classList.add('selected');
  el.querySelector('input[type="radio"]').checked = true;

  if (!address) {
    // 'Enter new address': the same plain box as everyone else, empty
    hideCartAddrForm();
    const box = document.getElementById('deliveryAddress');
    box.value = '';
    setAddressDisplay(false);
    updateAddrPreview('');
    collapseAddrAccordion();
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
  setArea('', '');   // another address: its area is read again
  autoArea();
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
  if (!full_name) { showFsDialog('Missing Name', 'Please enter the recipient full name.'); return false; }
  if (!address_line1) { showFsDialog('Missing Address', 'Please enter address line 1.'); return false; }
  if (!city) { showFsDialog('Missing City', 'Please enter the city.'); return false; }
  if (!state) { showFsDialog('Missing State', 'Please select a state.'); return false; }
  if (!/^\d{6}$/.test(pincode)) { showFsDialog('Invalid Pincode', 'Please enter a valid 6-digit pincode.'); return false; }
  let saved = false;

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
      saved = true;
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
  return saved;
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
  // Weight items show the bin at the smallest step (250 g); other units at 1.
  const isOne  = weight ? item.qty <= WEIGHT_VALUES[1] : item.qty <= 1;
  const change = (weight ? 'cartCycleQty' : 'cartQtyChange') + "('" + item.id + "',";

  const minus = isOne
    ? '<button type="button" class="cqty-btn cqty-del" id="cbtn-minus-' + item.id + '" onclick="' + change + '-1)" title="Remove" aria-label="Remove ' + esc(item.name) + ' from cart">' + SVG_TRASH + '</button>'
    : '<button type="button" class="cqty-btn cqty-minus" id="cbtn-minus-' + item.id + '" onclick="' + change + '-1)" aria-label="Decrease quantity of ' + esc(item.name) + '">\u2212</button>';
  const input = weight
    ? '<input class="cqty-input cqty-weight-input" type="text" readonly value="' + weightLabel(item.qty) + '" id="cqty-' + item.id + '" aria-label="Quantity of ' + esc(item.name) + '">'
    : '<input class="cqty-input" type="number" inputmode="numeric" min="1" max="' + fsQtyCap(item.unit, item.max) + '" value="' + item.qty + '" id="cqty-' + item.id + '" aria-label="Quantity of ' + esc(item.name) + '" onchange="cartQtyInputChange(\'' + item.id + '\',this.value)">';

  return [
    '<div class="c3-row" id="row-' + item.id + '">',
        cartPhotoHtml(item),
    '  <div class="c3-info">',
    '    <div class="c3-name">' + esc(item.name) + '</div>',
    '    <div class="c3-unit">\u20B9' + Number(item.price) + ' / ' + esc(item.unit) + '</div>',
    '  </div>',
    '  <div class="c3-right">',
    '    <div class="c3-line ci-line-price" id="cprice-' + item.id + '">' + fsMoney(fsLineTotal(item.price, item.qty)) + '</div>',
    '    <div class="c3-step" id="cqty-wrap-' + item.id + '">',
    '      ' + minus,
    '      ' + input,
    '      <button type="button" class="cqty-btn cqty-plus" onclick="' + change + '1)" aria-label="Increase quantity of ' + esc(item.name) + '">+</button>',
    '    </div>',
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
  if (delta > 0 && newQty > fsQtyCap(item.unit, item.max)) { showMaxDialog(item); return; }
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
  const newQty = delta < 0 ? Math.min(item.qty + delta, fsQtyCap(item.unit, item.max)) : item.qty + delta;
  if (newQty <= 0) {
    Cart.remove(id);
    renderCart();
    updateBadges();
    updateStickyBar();
    return;
  }
  if (newQty > fsQtyCap(item.unit, item.max)) {
    showMaxDialog(item);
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
  const items = Cart.get();
  const item  = items.find(i => i.id === id);
  if (!item) return;
  const cap = fsQtyCap(item.unit, item.max);
  if (qty > cap) { qty = cap; showMaxDialog(item); }
  Cart.set(id, item.name, item.img, qty, item.price, item.unit);
  patchRow(id, qty, item.price);
  refreshBill();
  updateBadges();
  updateStickyBar();
}

/** "Maximum 10 kg of Tomato per order" dialog. */
function limitUnitWord(unit, n) {
  const u = String(unit || '').toLowerCase();
  if (u === 'kg') return 'kg';
  if (n === 1) return u;
  return u === 'piece' ? 'pieces' : (u === 'bunch' ? 'bunches' : u);
}
function showMaxDialog(item) {
  const cap = fsQtyCap(item.unit, item.max);
  const label = cap + ' ' + limitUnitWord(item.unit, cap);
  const more = isWeightBased(item.unit) && cap >= FS_KG_MAX_QTY ? '' : ' Please call us if you need more.';
  showFsDialog('Maximum Quantity', 'Maximum ' + label + ' of ' + item.name + ' per order.' + more, null, 'ok');
}

/** Pick up the latest "max per order" limits and reduce anything over them. */
async function syncLimits() {
  try {
    const res  = await fetch(fsUrl('api/vegetables.php?action=list'));
    const data = await res.json();
    if (!data.success || !Array.isArray(data.vegetables)) return null;
    const cut = Cart.applyLimits(data.vegetables);
    const repriced = Cart.applyPrices(data.vegetables);   // an offer started or ended, or a price changed
    renderCart();
    updateBadges();
    updateStickyBar();
    if (cut.length) {
      showFsDialog('Quantity reduced', cut.join(', ') + (cut.length > 1 ? ' were' : ' was') + ' over the most we can deliver in one order, so the amount was reduced. Please call us if you need more.', null, 'ok');
    } else if (repriced.length) {
      showFsDialog('Prices updated', 'The price of ' + repriced.join(', ') + ' changed since you added ' + (repriced.length > 1 ? 'them' : 'it') + '. Your total below is up to date.', null, 'ok');
    }
    return { stop: cut.length > 0 || repriced.length > 0 };
  } catch (e) { return null; /* offline: the server still checks the limit and the prices when the order is placed */ }
}

function patchRow(id, qty, price) {
  const items = Cart.get();
  const item  = items.find(i => i.id === id);
  const weight = item && isWeightBased(item.unit);

  // Update input values
  ['cqty-' + id].forEach(function(elId) {
    const el = document.getElementById(elId);
    if (el) el.value = weight ? weightLabel(qty) : qty;
  });

  // Update minus/trash buttons
  const showTrash = weight ? qty <= WEIGHT_VALUES[1] : qty <= 1;
  ['cbtn-minus-' + id].forEach(function(btnId) {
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
  if (priceEl) priceEl.textContent = fsMoney(fsLineTotal(price, qty));
}

function refreshBill() {
  const subtotal        = Cart.subtotal();
  const freeDeliveryMin = window.FREE_DELIVERY_MIN || 500;
  const freeDelivery    = subtotal >= freeDeliveryMin;
  const transport       = freeDelivery ? 0 : TRANSPORT;
  const total           = subtotal + transport;
  const subEl = document.getElementById('billSubtotal');
  if (subEl) subEl.textContent = fsMoney(subtotal);
  const transportRow = document.getElementById('transportRow');
  const transportPrice = document.getElementById('billTransportPrice');
  const freeRow = document.getElementById('freeDeliveryRow');
  if (freeDelivery) {
    if (transportRow) transportRow.style.display = 'none';
    if (freeRow) freeRow.style.display = 'flex';
  } else {
    if (transportRow) transportRow.style.display = 'flex';
    if (freeRow) freeRow.style.display = 'none';
    if (transportPrice) transportPrice.textContent = fsMoney(transport);
  }
  const totEl = document.getElementById('billTotal');
  if (totEl) totEl.textContent = fsMoney(total);
  const barTotal = document.getElementById('placeBarTotal');
  if (barTotal) barTotal.textContent = fsMoney(total);
  const barNote = document.getElementById('placeBarNote');
  if (barNote) {
    const short = (window.MIN_ORDER || 100) - subtotal;
    barNote.textContent = short > 0 ? 'Add ' + fsMoney(short) + ' more'
      : transport ? 'incl. \u20B9' + transport + ' delivery' : 'Free delivery';
  }
  const countEl = document.getElementById('cartCountLabel');
  if (countEl) { const c = Cart.count(); countEl.textContent = c + (c === 1 ? ' item' : ' items'); }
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
  progressEl.style.display = 'flex';
  const pct        = Math.min(100, (subtotal / freeMin) * 100);
  const remaining  = Math.max(0, freeMin - subtotal);
  const barFill    = progressEl.querySelector('.mop-bar-fill');
  const barText    = progressEl.querySelector('.mop-text');
  if (barFill) barFill.style.width = pct + '%';
  if (barText) {
    if (subtotal >= freeMin) {
      barText.innerHTML = 'You get <strong>free delivery</strong> on this order';
    } else if (subtotal < minOrder) {
      barText.innerHTML = 'Add ' + fsMoney((minOrder - subtotal)) + ' more (min. ' + fsMoney(minOrder) + ' order)';
    } else {
      barText.innerHTML = 'Add ' + fsMoney(remaining) + ' more for <strong>free delivery</strong>';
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
  document.getElementById('minOrderCurrent').textContent = fsMoney(subtotal);
  document.getElementById('minOrderRequired').textContent = fsMoney(minOrder);
  document.getElementById('minOrderShortfall').textContent = fsMoney((minOrder - subtotal));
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
  if (totalEl) totalEl.textContent = fsMoney(subtotal);
}

// ── Submit order ──────────────────────────────────────────────
async function submitOrder() {
  const items = Cart.get();
  if (!items.length) { showFsDialog('Empty Cart', 'Your cart is empty.'); return; }

  // ── Latest prices and limits first (an offer may have ended since the cart was filled) ──
  const fresh = await syncLimits();
  if (fresh && fresh.stop) return;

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

  updateSlots();   // the page may have been open long enough for a slot to pass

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
    const editForm = document.getElementById('cartAddrForm');
    if (editForm && editForm.style.display === 'block' && !(await saveCartAddress())) return;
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

  if (document.getElementById('deliveryArea') && !document.getElementById('deliveryArea').value) {
    showFsDialog('Choose your area', 'Please choose your area, or the nearest one.'); return;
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
    delivery_area:    document.getElementById('deliveryArea')?.value || '',
    delivery_slot:    chosenSlot()?.value || '',
    delivery_fee:     effectiveFee,
    payment_method:   paymentMethod,
    subtotal:         subtotal,
    total:            total,
    instructions:     instructions,
    geo_lat:          fsGeo ? fsGeo.lat : undefined,
    geo_lng:          fsGeo ? fsGeo.lng : undefined,
    geo_accuracy:     fsGeo ? fsGeo.acc : undefined,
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
  const slot = chosenSlot();
  document.getElementById('confirmDeliveryDate').textContent = new Date(deliveryDate + 'T00:00:00').toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' }) +
    (slot && slot.value ? ', ' + slot.textContent.trim() : (promisedTime() ? ', by ' + promisedTime() : ''));
  document.getElementById('confirmTotal').textContent = fsMoney(total);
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
  const confirmBtn = document.getElementById('confirmSubmitText');
  const spinner = document.getElementById('confirmSubmitSpinner');
  const confirmDialogBtn = document.querySelector('#submitConfirmDialog .fs-dialog-confirm');
  if (confirmBtn) confirmBtn.textContent = 'Placing\u2026';
  if (spinner) spinner.style.display = 'inline-block';
  if (confirmDialogBtn) confirmDialogBtn.disabled = true;

  try {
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
    showSuccessScreen(obj.payload, obj.items, savedTotal, obj.deliveryDate, orderId, data);
    Cart.clear();
    forgetCheckoutDraft();
    window._pendingOrder = null;
  } catch (err) {
    showFsDialog('Order Failed', err.message || 'Something went wrong. Your cart has been preserved.');
  } finally {
    if (confirmBtn) confirmBtn.textContent = 'Confirm & Place Order';
    if (spinner) spinner.style.display = 'none';
    if (confirmDialogBtn) confirmDialogBtn.disabled = false;
  }
}

function showSuccessScreen(payload, items, total, deliveryDate, orderId, server) {
  server = server || {};
  const cartContent = document.getElementById('cartContent') || document.getElementById('main-content');
  if (cartContent) cartContent.style.display = 'none';
  const screen = document.getElementById('successScreen');
  screen.classList.add('visible');

  const displayOrderId = orderId || payload.order_id || '';
  const isLoggedIn = window.CUSTOMER_TYPE === 'public';
  const waNumber = window.SUPPLIER_WHATSAPP || '9999999999';
  const waMsg = encodeURIComponent('Hi! I just placed order ' + displayOrderId + ' on FreshSupply.');
  const when = new Date((deliveryDate || payload.delivery_date) + 'T00:00:00');
  const dateLong = when.toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
  const dateShort = when.toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'short' });
  const typeDisplay = payload.delivery_type === 'same_day' ? ' (same day)' : '';

  // Amounts come from the server so they match what was saved; fall back to what the cart worked out.
  const subtotal = server.subtotal !== undefined ? Number(server.subtotal) : Number(payload.subtotal || 0);
  const fee = server.delivery_fee !== undefined ? Number(server.delivery_fee) : Number(payload.delivery_fee || 0);

  document.getElementById('successTitle').textContent = 'Order placed';
  const byUpi = !!server.upi;
  document.getElementById('successSub').textContent = byUpi
    ? 'Pay ' + fsMoney(total) + ' now with your UPI app, or when your order arrives.'
    : 'Please keep ' + fsMoney(total) + ' ready for delivery. Pay in cash or by UPI.';

  const row = (label, value, cls) =>
    '<div class="success-detail-row' + (cls ? ' ' + cls : '') + '"><span class="success-detail-label">' + label + '</span><span class="success-detail-value">' + value + '</span></div>';

  const itemRows = items.map(function(it) {
    const line = fsLineTotal(it.price, it.qty);
    return '<div class="success-item"><div><div class="success-item-name">' + esc(it.name) + '</div>' +
           '<div class="success-item-qty">' + esc(displayQty(it.qty, it.unit)) + ' \u00D7 ' + fsMoney(it.price) + '</div></div>' +
           '<div class="success-item-total">' + fsMoney(line) + '</div></div>';
  }).join('');

  const html = [
    '<div class="success-id"><div><div class="success-id-label">Order ID</div><div class="success-id-value">' + esc(displayOrderId) + '</div></div>' +
      '<button type="button" class="success-copy" id="successCopyBtn">Copy</button></div>',
    row('Delivery', esc(dateLong + typeDisplay)),
    server.delivery_slot ? row('Time slot', esc(server.delivery_slot)) : '',
    server.eta ? row('Arriving by', esc(server.eta)) : '',
    row('Name', esc(payload.customer_name || payload.hotel_name || '')),
    payload.delivery_address ? row('Address', esc(server.delivery_address || payload.delivery_address)) : '',
    payload.instructions ? row('Notes', esc(payload.instructions)) : '',
    '<div class="success-section-title">' + items.length + ' ' + (items.length === 1 ? 'item' : 'items') + '</div>',
    itemRows,
    row('Subtotal', fsMoney(subtotal), 'success-sum'),
    row('Delivery fee', fee > 0 ? fsMoney(fee) : 'Free', 'success-sum'),
    row('Total', fsMoney(total), 'success-sum success-grand'),
    row('Payment', byUpi ? 'Pay by any UPI app' : 'Cash or UPI on delivery', 'success-sum'),
  ].join('');
  document.getElementById('successDetails').innerHTML = html;

  const details = document.getElementById('successDetails');
  if (byUpi) details.insertAdjacentHTML('beforebegin', fsUpiBox(server.upi, payload.customer_phone));
  details.insertAdjacentHTML('afterend',
    '<div class="success-next"><div class="success-section-title">What happens next</div><ol>' +
    '<li>The supplier confirms your order.</li>' +
    '<li>Your vegetables are packed and delivered on ' + esc(dateShort) + '.</li>' +
    '<li>' + (byUpi ? 'We check your UPI payment before delivery.' : 'Pay in cash or by UPI when they arrive.') + '</li></ol></div>');

  const waIcon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg>';
  const idParam = encodeURIComponent(displayOrderId);
  const actionsEl = document.getElementById('successActions');
  if (actionsEl) {
    actionsEl.innerHTML =
      '<a href="index.php" class="new-order-btn success-primary">Continue shopping</a>' +
      (displayOrderId ? '<a href="track-order.php?order_id=' + idParam + '" class="success-btn-line">Track this order</a>' : '') +
      (isLoggedIn ? '<a href="my-account.php?tab=orders&new_order=' + idParam + '" class="success-btn-line">View my orders</a>' : '') +
      '<a href="https://wa.me/' + encodeURIComponent(waNumber) + '?text=' + waMsg + '" target="_blank" rel="noopener" class="success-wa">' + waIcon + ' Questions? WhatsApp us</a>' +
      (isLoggedIn ? '' : '<div class="success-nudge">Want all your orders in one place? <a href="login.php?signup=1">Create a free account</a></div>');
  }

  // Remember the order on this phone so Track Order can fill itself in later.
  try {
    if (displayOrderId) localStorage.setItem('fs_last_order', JSON.stringify({ id: displayOrderId, phone: payload.customer_phone || '' }));
  } catch (e) {}

  const copyBtn = document.getElementById('successCopyBtn');
  if (copyBtn) copyBtn.addEventListener('click', function() {
    const done = function() { copyBtn.textContent = 'Copied'; setTimeout(function() { copyBtn.textContent = 'Copy'; }, 2000); };
    // Older browsers, or a refused clipboard permission, fall back to selecting a hidden box and copying from it.
    const fallback = function() {
      const ta = document.createElement('textarea');
      ta.value = displayOrderId; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      let ok = false;
      try { ok = document.execCommand('copy'); } catch (e) {}
      document.body.removeChild(ta);
      if (ok) done();
    };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(displayOrderId).then(done, fallback);
    else fallback();
  });

  window.scrollTo({ top: 0, behavior: 'smooth' });
}

// ═══════════════════════════════════════════════════════════════
// CURRENT LOCATION
// The customer taps the button (or the page finds the location by itself when the address
// is still empty) and allows the browser prompt. We keep the coordinates with the order
// (so the delivery person can open a map pin) and try to fill an empty address field.
// ═══════════════════════════════════════════════════════════════
let fsGeo = null;   // { lat, lng, acc } while a pin is set

/** The location button is a small icon in the address box: its words are for screen readers and the tooltip, its colour shows the state. */
function setLocBtnLabel(text, busy) {
  const btn = document.getElementById('locBtn'), t = document.getElementById('locBtnText');
  if (t) t.textContent = text;
  if (!btn) return;
  btn.title = text;
  btn.classList.toggle('is-busy', !!busy);
  btn.classList.toggle('is-pinned', text === 'Update location');
}

function setLocStatus(text, kind, withRemove, undoFn) {
  const box = document.getElementById('locStatus');
  if (!box) return;
  box.className = 'loc-status' + (kind ? ' ' + kind : '');
  box.textContent = text || '';
  if (text && undoFn) {
    const u = document.createElement('button');
    u.type = 'button'; u.className = 'loc-remove'; u.textContent = 'Undo';
    u.onclick = function () { undoFn(); setLocStatus('Your previous address is back. The pin is still saved.', 'ok', true); };
    box.appendChild(u);
  }
  if (text && withRemove) {
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'loc-remove'; b.textContent = 'Remove pin';
    b.onclick = function () { clearLocationPin(); };
    box.appendChild(b);
  }
  box.hidden = !text;
}

/** "Location pinned (about 35 m)." with a warning when the fix is rough. */
function pinText(g) {
  const acc = g && g.acc ? ' (about ' + (g.acc >= 1000 ? (g.acc / 1000).toFixed(1) + ' km' : g.acc + ' m') + ')' : '';
  return 'Location pinned' + acc + (g && g.acc > 300 ? '. Rough: please check the address.' : '.');
}

function clearLocationPin() {
  if (!fsGeo) return;
  fsGeo = null;
  setLocStatus('');
  setLocBtnLabel('Use my current location');
  saveDraftSoon();
}

/**
 * Put the address found for the pin into whichever address field is showing.
 * It replaces what is there (the customer asked for their current location), so a selected
 * saved address is switched to "current location" and unlocked for editing. The old text is
 * kept so the status line can offer Undo. Returns what happened, or null.
 */
function fillAddressFromLocation(a) {
  const form = document.getElementById('cartAddrForm');
  if (form && form.style.display !== 'none' && form.offsetParent !== null) {
    const was = {};
    const put = (id, v) => { const el = document.getElementById(id); if (el && v) { was[id] = el.value; el.value = v; } };
    put('cartAddrLine1', a.line); put('cartAddrCity', a.city); put('cartAddrPincode', a.pincode);
    const st = document.getElementById('cartAddrState');
    if (st && a.state) { for (const o of st.options) { if (o.value.toLowerCase() === a.state.toLowerCase()) { was.cartAddrState = st.value; st.value = o.value; break; } } }
    return { undo: function () { Object.keys(was).forEach(id => { const el = document.getElementById(id); if (el) el.value = was[id]; }); } };
  }
  const box = document.getElementById('deliveryAddress') || document.getElementById('guestAddress');
  if (!box || box.offsetParent === null) return null;
  const before = box.value, wasReadOnly = box.readOnly;
  const selectedBefore = document.querySelector('.addr-select-option.selected');
  const previewBefore = (document.getElementById('addrAccordionPreview') || {}).textContent || '';
  if (box.id === 'deliveryAddress') {
    setAddressDisplay(false);                                   // saved addresses are shown read-only: unlock it
    document.querySelectorAll('.addr-select-option').forEach(o => {
      o.classList.remove('selected');
      const r = o.querySelector('input[type="radio"]'); if (r) r.checked = false;
    });
    updateAddrPreview('Current location');
  }
  box.value = a.address;
  box.dispatchEvent(new Event('input', { bubbles: true }));
  return { undo: function () {
    box.value = before;
    if (box.id === 'deliveryAddress') {
      setAddressDisplay(wasReadOnly);
      if (selectedBefore) { selectedBefore.classList.add('selected'); const r = selectedBefore.querySelector('input[type="radio"]'); if (r) r.checked = true; }
      updateAddrPreview(previewBefore.replace(/…$/, ''));
    }
  } };
}

/** True while there is no address yet, so a detected one can go in without replacing anything the customer chose. */
function addressIsEmpty() {
  const form = document.getElementById('cartAddrForm');
  if (form && form.style.display !== 'none' && form.offsetParent !== null) return !((document.getElementById('cartAddrLine1') || {}).value || '').trim();
  const g = document.getElementById('guestAddress');
  if (g && g.offsetParent !== null) return !g.value.trim();
  const d = document.getElementById('deliveryAddress');
  if (d && d.offsetParent !== null) return !document.querySelector('.addr-select-option.selected') && !d.value.trim();
  return false;
}

/**
 * Set the pin at these coordinates and look up its address. In auto mode (nobody tapped the button) the address is
 * only filled when the field is empty, and nothing is shown as an error. The cursor is never moved: the customer
 * stays wherever they were on the page.
 */
async function pinAt(c, auto) {
  const town = window.FS_TOWN;
  if (town && kmBetween(c.lat, c.lng, town.lat, town.lng) > town.km) {   // no pin and no address from somewhere else
    if (!auto) {
      clearLocationPin();
      setLocStatus('You seem to be outside Guntakal. We deliver only in Guntakal.', 'warn');
    }
    return;
  }
  fsGeo = { lat: Math.round(c.lat * 1e6) / 1e6, lng: Math.round(c.lng * 1e6) / 1e6, acc: Math.round(c.acc || 0), t: Date.now() };
  setLocStatus(pinText(fsGeo), fsGeo.acc > 300 ? 'warn' : 'ok', true);
  setLocBtnLabel('Update location');
  saveDraftSoon();
  const ctl = new AbortController(), cut = setTimeout(function () { ctl.abort(); }, 15000);   // a dropped connection must not hold the button
  try {
    const res = await fetch(fsUrl('api/reverse-geocode.php'), {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ lat: fsGeo.lat, lng: fsGeo.lng }), signal: ctl.signal,
    });
    const data = await res.json();
    const filled = data && data.success && (!auto || addressIsEmpty()) ? fillAddressFromLocation(data) : null;
    if (filled) {
      setLocStatus('Address filled from your location. Please add your house or flat number at the start.', 'ok', true, filled.undo);
    } else if (!auto) {
      setLocStatus('Location pinned, but we could not read a street address for it. Please check or type your address.', 'warn', true);
    }
    // The map rarely names the area, so suggest the listed one next to a good pin
    if (data && data.area && fsGeo && fsGeo.acc <= 150 && areaFrom !== 'hand' && (!auto || filled)) setArea(data.area, 'gps');
  } catch (e) {
    if (!auto) setLocStatus('Location pinned, but the address lookup is not available. Please check or type your address.', 'warn', true);
  } finally { clearTimeout(cut); }
  saveDraftSoon();
}

function useCurrentLocation(auto) {
  auto = auto === true;   // the button passes a click event, which is not auto
  const btn = document.getElementById('locBtn');
  const label = document.getElementById('locBtnText');
  if (!btn || btn.disabled) return;
  if (!('geolocation' in navigator) || !window.isSecureContext) {
    if (!auto) setLocStatus('This browser cannot share your location here. Please type your address.', 'warn');
    return;
  }
  btn.disabled = true; setLocBtnLabel('Finding you\u2026', true);
  if (!auto) setLocStatus('');
  try { localStorage.setItem(window.FS_LOC_ASKED || 'fs_loc_asked', '1'); } catch (e) {}
  const done = function () { btn.disabled = false; setLocBtnLabel(fsGeo ? 'Update location' : 'Use my current location'); };

  window.fsGetPosition(auto ? { precise: false, wait: 6000, maxAge: 60000 } : { precise: true })
    .then(async function (c) {
      if (window.fsRememberLocation) window.fsRememberLocation(c.lat, c.lng, c.acc);
      await pinAt(c, auto);
    })
    .catch(function (err) {
      if (auto) return;
      const msg = err && err.code === 1
        ? 'Location is turned off for this site. Allow it in your browser settings, or type your address.'
        : err && err.code === 3
          ? 'Could not get your location in time. Try again, or type your address.'
          : 'Your location is not available right now. Please type your address.';
      setLocStatus(msg, 'warn');
    })
    .then(done, done);   // whatever happened, the button comes back
}

/**
 * When the cart page opens with no address yet, find the customer's location by itself: reuse the one the shop
 * found a moment ago, or ask the browser once (if the browser has not been asked on this phone and has not refused).
 * A saved address, or anything already typed, is never touched.
 */
async function autoLocate() {
  if (fsGeo || !addressIsEmpty() || !('geolocation' in navigator) || !window.isSecureContext) return;
  const last = window.fsLastLocation ? window.fsLastLocation(30 * 60 * 1000) : null;
  if (last) { await pinAt(last, true); return; }
  let state = 'prompt';
  try { state = (await navigator.permissions.query({ name: 'geolocation' })).state; } catch (e) {}
  if (state === 'denied') return;
  if (state === 'prompt' && localStorage.getItem(window.FS_LOC_ASKED || 'fs_loc_asked')) return;
  useCurrentLocation(true);
}

// ═══════════════════════════════════════════════════════════════
// PLACE ORDER BAR
// The bar is fixed to the bottom of the screen. A phone keyboard covers the bottom of the
// page without moving fixed elements, so we measure how much of the screen the keyboard
// takes (visualViewport) and lift the bar by that much. It never hides while typing.
// ═══════════════════════════════════════════════════════════════
function initPlaceBar() {
  const bar = document.getElementById('placeBar');
  const vv  = window.visualViewport;
  if (!bar) return;

  const lift = function () {
    const kb   = vv ? Math.max(0, Math.round(window.innerHeight - vv.height - vv.offsetTop)) : 0;
    const open = kb > 80;
    document.body.classList.toggle('kb-open', open);
    bar.style.setProperty('--kb', (open ? kb : 0) + 'px');
  };
  if (vv) {
    vv.addEventListener('resize', lift);
    vv.addEventListener('scroll', lift);
    lift();
  }

  // keep the field being typed in clear of the bar
  if (!initPlaceBar.bound) {
    initPlaceBar.bound = true;
    document.addEventListener('focusin', function (e) {
      const el = e.target;
      if (el && el.matches && el.matches('#main-content input, #main-content textarea, #main-content select')) {
        setTimeout(function () { try { el.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } catch (err) {} }, 300);
      }
    });
  }
}

// ═══════════════════════════════════════════════════════════════
// CHECKOUT DRAFT
// What the customer has typed (name, phone, address, note, delivery time) and the location
// pin are kept on this phone, so going to another page and coming back does not lose them.
// The pin is dropped after 6 hours (people move); the rest after 24 hours. Everything is
// deleted when the order is placed. It is only restored for the same signed-in customer.
// ═══════════════════════════════════════════════════════════════
const DRAFT_KEY = 'fs_checkout_draft';
const DRAFT_TTL = 24 * 60 * 60 * 1000;
const PIN_TTL   = 6 * 60 * 60 * 1000;
let _draftReady = false;
let _draftTimer = 0;

function draftOwner() { return (window.CUSTOMER_TYPE || 'guest') + ':' + (window.CUSTOMER_PHONE || ''); }

function readDraft() {
  try {
    const d = JSON.parse(localStorage.getItem(DRAFT_KEY) || 'null');
    if (d && typeof d === 'object' && Date.now() - d.t < DRAFT_TTL) return d;
    localStorage.removeItem(DRAFT_KEY);
  } catch (e) {}
  return null;
}

function validGeo(g) {
  if (!g || typeof g !== 'object') return null;
  const lat = Number(g.lat), lng = Number(g.lng);
  if (!isFinite(lat) || !isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180) return null;
  if (!g.t || Date.now() - g.t > PIN_TTL) return null;
  return { lat: lat, lng: lng, acc: Math.max(0, Math.round(Number(g.acc) || 0)), t: g.t };
}

function saveDraftSoon() {
  clearTimeout(_draftTimer);
  _draftTimer = setTimeout(saveDraft, 350);
}

function saveDraft() {
  if (!_draftReady) return;
  try {
    if (!Cart.get().length) return;
    const val  = function (id) { const el = document.getElementById(id); return el ? el.value : ''; };
    const box  = document.getElementById('deliveryAddress');
    const sel  = document.querySelector('.addr-select-option.selected input[type="radio"]');
    const form = document.getElementById('cartAddrForm');
    const formOpen = !!(form && form.style.display !== 'none' && form.offsetParent !== null);
    const d = {
      t: Date.now(), who: draftOwner(),
      name: val('guestName'), phone: val('guestPhone'), guestAddr: val('guestAddress'),
      note: val('orderInstructions'),
      area: areaFrom === 'hand' ? val('deliveryArea') : '', areaByHand: areaFrom === 'hand',
      slot: (document.getElementById('deliverySlot') || {}).dataset?.byHand ? val('deliverySlot') : '',
      dtype: (document.querySelector('input[name="deliveryType"]:checked') || {}).value || '',
      saved: sel && sel.value ? sel.value : '',
      // an address the page filled in itself and nobody touched is not remembered: it would outrank a saved one later
      custom: (box && !box.readOnly && box.offsetParent !== null && box.value !== box.defaultValue) ? box.value : '',
      form: formOpen ? { line1: val('cartAddrLine1'), line2: val('cartAddrLine2'), city: val('cartAddrCity'), state: val('cartAddrState'), pin: val('cartAddrPincode') } : null,
      geo: fsGeo,
    };
    const hasForm = d.form && (d.form.line1 || d.form.line2 || d.form.city || d.form.pin);
    if (!d.name && !d.phone && !d.guestAddr && !d.note && !d.custom && !d.geo && !d.saved && !hasForm) {
      localStorage.removeItem(DRAFT_KEY);
      return;
    }
    localStorage.setItem(DRAFT_KEY, JSON.stringify(d));
  } catch (e) { /* storage full or blocked: the page still works, it just cannot remember */ }
}

/** After the order is placed nothing about it should stay behind. */
function forgetCheckoutDraft() {
  _draftReady = false;
  clearTimeout(_draftTimer);
  try { localStorage.removeItem(DRAFT_KEY); } catch (e) {}
  fsGeo = null;
}

function applyDraft(d) {
  const set = function (id, v) { const el = document.getElementById(id); if (el && v) el.value = v; };
  set('guestName', d.name); set('guestPhone', d.phone); set('guestAddress', d.guestAddr);
  if (d.note) { set('orderInstructions', d.note); const n = document.getElementById('c3Note'); if (n) n.open = true; }
  if (d.dtype) {
    const r = document.querySelector('input[name="deliveryType"][value="' + d.dtype + '"]');
    if (r && !r.disabled) r.checked = true;
  }

  const slot = document.getElementById('deliverySlot');
  if (slot && d.slot) { slot.value = d.slot; slot.dataset.byHand = '1'; }
  updateSlots();

  const geo = validGeo(d.geo);
  const box = document.getElementById('deliveryAddress');
  let usedSaved = false;
  if (box) {                                   // signed in
    const radios = Array.prototype.slice.call(document.querySelectorAll('.addr-select-option input[type="radio"]'));
    const picked = d.saved ? radios.find(function (r) { return r.value === d.saved; }) : null;
    if (picked) {
      usedSaved = true;
      if (!picked.checked) picked.closest('.addr-select-option').click();
    } else if (d.custom) {
      setAddressDisplay(false);
      document.querySelectorAll('.addr-select-option').forEach(function (o) {
        o.classList.remove('selected');
        const r = o.querySelector('input[type="radio"]'); if (r) r.checked = false;
      });
      const wrap = document.getElementById('deliveryAddressWrap');
      if (wrap) wrap.style.display = 'block';
      box.value = d.custom;
      updateAddrPreview(geo ? 'Current location' : 'New address');
    } else if (d.form && !box.value) {
      box.value = [d.form.line1, d.form.line2, d.form.city, d.form.state, d.form.pin].filter(Boolean).join(', ');
    }
  }

  if (d.areaByHand) setArea(d.area || '', 'hand'); else autoArea();

  if (geo && !usedSaved) {
    fsGeo = geo;
    setLocStatus(pinText(geo), geo.acc > 300 ? 'warn' : 'ok', true);
    setLocBtnLabel('Update location');
  }
}

async function initCheckoutDraft() {
  try {
    const d = readDraft();
    if (d && d.who === draftOwner()) applyDraft(d);
  } catch (e) { /* a broken draft is simply ignored */ }
  initArea();
  _draftReady = true;
  autoLocate();

  const root = document.getElementById('cartFilledContent');
  if (root && !root.dataset.draftBound) {
    root.dataset.draftBound = '1';
    ['input', 'change'].forEach(function (ev) { root.addEventListener(ev, saveDraftSoon); });
    root.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('.addr-select-option')) saveDraftSoon(); });
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') saveDraft(); });
    window.addEventListener('pagehide', saveDraft);
  }
}
