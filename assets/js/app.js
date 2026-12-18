/** Escape text before it goes into an HTML template string. */
function escHtml(v) {
  return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

/**
 * FreshSupply — app.js
 * Ordering page logic.
 * Fetches vegetables from API, renders mobile + desktop views,
 * syncs cart, updates summary panel.
 */

const IMG_FALLBACK = (typeof fsUrl === 'function')
  ? fsUrl('assets/images/vegetables/placeholder.svg')
  : '/assets/images/vegetables/placeholder.svg';
const TRANSPORT    = window.TRANSPORT_FEE !== undefined ? window.TRANSPORT_FEE : 39;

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

/** Most a customer may order of this vegetable in one order (set per vegetable in admin). */
function vegMax(veg) {
  const n = parseInt(veg && veg.max_qty, 10);
  return n > 0 ? n : 10;
}
function limitUnitWord(unit, n) {
  const u = String(unit || '').toLowerCase();
  if (u === 'kg') return 'kg';
  if (n === 1) return u;
  return u === 'piece' ? 'pieces' : (u === 'bunch' ? 'bunches' : u);
}
function maxMessage(veg) {
  const unit = limitUnitWord(veg.unit, vegMax(veg));
  return 'Maximum ' + vegMax(veg) + ' ' + unit + ' of ' + veg.name + ' per order. Please call us for more.';
}

function weightLabel(qty) {
  return WEIGHT_LABELS[qty] || (qty >= 1 ? qty + 'kg' : Math.round(qty * 1000) + 'g');
}

function displayQty(qty, unit) {
  if (unit !== 'Kg') return qty + ' ' + unit;
  return weightLabel(qty);
}

/** Move one step forward/backward through the weight presets */
function nextWeight(currentQty, delta) {
  const idx = WEIGHT_VALUES.indexOf(currentQty);
  if (idx === -1) {
    // Unknown qty — snap to nearest
    return delta > 0 ? WEIGHT_VALUES[1] : 0;
  }
  const newIdx = Math.max(0, Math.min(WEIGHT_VALUES.length - 1, idx + delta));
  return WEIGHT_VALUES[newIdx];
}

let VEGETABLES = []; // loaded from api/vegetables.php
let catalogueDemo = false;
// ── Search state ──────────────────────────────────────────────
let searchQuery = '';

// ── Init ──────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', async () => {
  showSkeletons();
  initViewMenus();
  await loadVegetables();
  hideSkeletons();
  renderMobileList();
  renderDesktopList();
  revealCards = false;
  updateSummaryPanel();
  updateCartUI();
  updateBottomNavBadge();
  syncFavourites();
  window.dispatchEvent(new Event('fs:ready'));   // the first catalogue is on screen: the app intro can go
});

// ── Show skeleton placeholders ────────────────────────────────
function showSkeletons() {
  // The page already ships grey placeholder cards (index.php), so there is nothing to draw
  // unless a list is empty for some other reason.
  ['veggieListMobile', 'veggieListDesktop'].forEach(id => {
    const el = document.getElementById(id);
    if (!el || el.querySelector('.fs-sk')) return;
    el.innerHTML = Array(id === 'veggieListMobile' ? 9 : 10).fill(
      '<div class="fs-sk" aria-hidden="true"><div class="fs-sk-img"></div><div class="fs-sk-line"></div>'
      + '<div class="fs-sk-line fs-sk-short"></div><div class="fs-sk-chips"><i></i><i></i><i></i></div></div>'
    ).join('');
  });
}

function hideSkeletons() {
  // Skeletons get replaced when render is called
}

// ── Load vegetables from DB via API ───────────────────────────
let catalogueLoadFailed = false;

/** Fetches the list; a weak connection gets two more quiet tries. Returns true when the list arrived. */
async function loadVegetables() {
  catalogueLoadFailed = false;
  for (let attempt = 0; attempt < 3; attempt++) {
    try {
      const res  = await fetch(fsUrl('api/vegetables.php?action=list'));
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      if (data.success && Array.isArray(data.vegetables)) {
        VEGETABLES = data.vegetables;
        catalogueDemo = !!data.demo;
        return true;
      }
      throw new Error('Unexpected answer');
    } catch (e) {
      console.error('Failed to load vegetables:', e);
      if (attempt < 2) await new Promise(r => setTimeout(r, 700 * (attempt + 1)));
    }
  }
  catalogueLoadFailed = true;
  return false;
}

// ── Search/filter vegetables ──────────────────────────────────
function filterVegetables() {
  const mInput = document.getElementById('vegSearch');
  const dInput = document.getElementById('vegSearchDesktop');
  const mVal = (mInput?.value || '').toLowerCase().trim();
  const dVal = (dInput?.value || '').toLowerCase().trim();
  // Use whichever value is non-empty — both are synced below
  searchQuery = mVal || dVal;
  // Sync both search bars
  if (mInput) mInput.value = searchQuery;
  if (dInput) dInput.value = searchQuery;
  renderMobileList();
  renderDesktopList();
}

function getFilteredVegetables() {
  const list = searchQuery ? VEGETABLES.filter(v => v.name.toLowerCase().includes(searchQuery)) : VEGETABLES;
  return viewApply(list);
}

let revealCards = true; // entrance animation on first paint only

function revealAttr(i) {
  return revealCards ? ` style="--i:${Math.min(i, 8)}"` : '';
}

/** Small photo that flies from the card to the cart when an item is first added. */
function flyToCart(card) {
  if (!card || !card.animate || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const img = card.querySelector('.veg-photo img');
  const target = window.innerWidth < 768
    ? document.getElementById('navCartBadge')?.closest('.bottom-nav-item')
    : document.querySelector('.split-summary');
  if (!img || !target) return;
  const from = img.getBoundingClientRect();
  const to = target.getBoundingClientRect();
  const ghost = img.cloneNode();
  ghost.className = 'fs-fly';
  ghost.alt = '';
  Object.assign(ghost.style, { left: from.left + 'px', top: from.top + 'px', width: from.width + 'px', height: from.height + 'px' });
  document.body.appendChild(ghost);
  const dx = to.left + to.width / 2 - (from.left + from.width / 2);
  const dy = to.top + Math.min(to.height / 2, 60) - (from.top + from.height / 2);
  ghost.animate([
    { transform: 'translate(0,0) scale(1)', opacity: 1 },
    { transform: `translate(${dx}px, ${dy}px) scale(.12)`, opacity: .35 }
  ], { duration: 560, easing: 'cubic-bezier(.5,-0.1,.3,1)' }).finished.finally(() => ghost.remove());
}

/** Free-delivery progress in the hero. */
function updateDeliveryMeter(subtotal) {
  const fill = document.getElementById('fsDeliveryFill');
  const text = document.getElementById('fsDeliveryText');
  if (!fill || !text) return;
  const min = window.FREE_DELIVERY_MIN || 500;
  const rs = n => fsMoney(n);
  fill.style.transform = `scaleX(${Math.min(1, subtotal / min)})`;
  text.textContent = subtotal >= min
    ? 'Free delivery unlocked'
    : subtotal === 0
      ? `Min. order ${rs(window.MIN_ORDER || 100)} \u00B7 Delivery ${rs(TRANSPORT)}, free above ${rs(min)}`
      : `${rs(TRANSPORT)} delivery \u00B7 add ${rs(min - subtotal)} more for free`;
}

/** The line under the item count in the floating cart bar. */
function cartBarNote(subtotal) {
  const minOrder = window.MIN_ORDER || 100;
  if (subtotal < minOrder) return `Add ${fsMoney((minOrder - subtotal))} to order`;
  if (subtotal < (window.FREE_DELIVERY_MIN || 500)) return `+ \u20B9${TRANSPORT} delivery`;
  return 'Free delivery';
}

/** Nothing to show: the list would not load, or the shop has nothing on sale. Either way there is a button to try again. */
function catalogueEmptyHtml() {
  const failed = catalogueLoadFailed;
  return `<div class="veggie-loading fs-empty">
    <p>${failed ? "Couldn't load the vegetables" : 'No vegetables available'}</p>
    <span>${failed ? 'Check your internet connection and try again.' : 'Please try again in a moment.'}</span>
    <button type="button" class="fs-retry" onclick="retryCatalogue()">Try again</button>
  </div>`;
}

/** The list is there but the search or the filter hides all of it. */
function noMatchHtml() {
  if (searchQuery) {
    return `<div class="veggie-loading fs-empty">
      <p>No results for "${escHtml(searchQuery)}"</p>
      <span>Try a different search term</span>
    </div>`;
  }
  return `<div class="veggie-loading fs-empty">
    <p>No vegetables match this filter</p>
    <button type="button" class="fs-retry" onclick="resetView()">Clear filter</button>
  </div>`;
}

/** "Try again" under the empty message: show the grey cards, ask the server again, draw what comes back. */
async function retryCatalogue() {
  ['veggieListMobile', 'veggieListDesktop'].forEach(id => { const el = document.getElementById(id); if (el) el.innerHTML = ''; });
  showSkeletons();
  await loadVegetables();
  renderMobileList();
  renderDesktopList();
  updateSummaryPanel();
}
// Back online with an empty list: try again without being asked
window.addEventListener('online', () => { if (!VEGETABLES.length && document.getElementById('veggieListMobile')) retryCatalogue(); });

// ── Refresh prices (called by refresh button) ─────────────────
async function refreshPrices() {
  // Show spinning state on both buttons
  ['refreshBtn', 'refreshBtnDesktop'].forEach(id => {
    const btn = document.getElementById(id);
    if (btn) btn.classList.add('spinning');
  });

  const ok = await loadVegetables();
  renderMobileList();
  renderDesktopList();
  updateSummaryPanel();

  ['refreshBtn', 'refreshBtnDesktop'].forEach(id => {
    const btn = document.getElementById(id);
    if (btn) btn.classList.remove('spinning');
  });

  showToast(ok ? 'Prices updated!' : 'Could not update prices. Check your internet connection.');
}

// ══════════════════════════════════════════════════════════════
// MOBILE — vertical cards
// ══════════════════════════════════════════════════════════════
function renderMobileList() {
  const list = document.getElementById('veggieListMobile');
  if (!list) return;

  const filtered = getFilteredVegetables();

  if (!filtered.length) {
    list.innerHTML = VEGETABLES.length ? noMatchHtml() : catalogueEmptyHtml();
    return;
  }

  list.innerHTML = filtered.map((veg, i) => mobileCard(veg, i)).join('');
}

/** Photos bundled with the site, matched on the first word of the name. */
const BUNDLED_PHOTOS = ['cabbage', 'capsicum', 'carrot', 'cauliflower', 'onion', 'potato', 'spinach', 'tomato'];

function vegPhoto(veg) {
  if (veg.image_url && !/placeholder/i.test(veg.image_url)) return veg.image_url;
  const first = String(veg.name || '').toLowerCase().split(/[^a-z]+/)[0];
  if (BUNDLED_PHOTOS.indexOf(first) === -1) return '';
  const rel = 'assets/images/vegetables/' + first + '.jpg';
  return (typeof fsUrl === 'function') ? fsUrl(rel) : '/' + rel;
}

/** Square photo for the card; falls back to a plain tile with the first letter. */
function photoHtml(veg, unavail) {
  const src = vegPhoto(veg);
  const initial = escHtml(String(veg.name || '?').trim().charAt(0).toUpperCase());
  const HUES = [18, 42, 92, 140, 268, 342];
  const hue = HUES[[...String(veg.name || '')].reduce((n, c) => n + c.charCodeAt(0), 0) % HUES.length];
  return '<div class="veg-photo' + (src ? '' : ' no-photo') + '" style="--h:' + hue + '">'
    + (src ? '<img src="' + escHtml(src) + '" alt="' + escHtml(veg.name) + '" loading="lazy" onerror="this.parentElement.classList.add(\'no-photo\');this.remove()">' : '')
    + '<span class="veg-initial" aria-hidden="true">' + initial + '</span>'
    + (unavail ? '<span class="veg-photo-badge">Unavailable</span>' : '')
    + '</div>';
}

/** Short unit shown after the price: "kg", "pc". */
function unitShort(unit) {
  const u = String(unit || '').trim();
  return { kg: 'kg', piece: 'pc', gram: 'g', bunch: 'bunch', dozen: 'dozen' }[u.toLowerCase()] || u;
}

/** What one tap on ADD puts in the cart, shown under the photo: "250g", "1 pc". */
function packLabel(unit) {
  if (isWeightBased(unit)) return weightLabel(WEIGHT_VALUES[1]);
  const u = unitShort(unit);
  return /^\d/.test(u) ? u : '1 ' + u;
}

// ══════════════════════════════════════════════════════════════
// QUANTITY PICKER + LIVE PRICE (shared by phone cards and desktop rows)
//   Kg items:      [250g] [500g] [1kg] chips, then ADD
//   Other units:   [-] 1 [+] stepper, then ADD
// Prices always come from the loaded product data: price x quantity.
// ══════════════════════════════════════════════════════════════
const QUICK_WEIGHTS = [0.25, 0.5, 1];
const pendingQty = {};   // what a card will add on ADD, per vegetable (not in cart yet)

function pendingFor(veg) {
  const q = pendingQty[veg.veg_id];
  if (q) return q;
  return isWeightBased(veg.unit) ? QUICK_WEIGHTS[0] : 1;
}

/** The quantity the card is showing: what is in the cart, else what ADD would add. */
function shownQty(veg) {
  const inCart = Cart.qty(veg.veg_id);
  return inCart > 0 ? inCart : pendingFor(veg);
}

/** "₹10" big, "₹40/kg" small. Other units: "₹20" and "/ pc". */
function priceHtml(veg) {
  const unitPrice = parseFloat(veg.price) || 0;
  const qty  = shownQty(veg);
  const unit = unitShort(veg.unit);
  const total = fsMoney(fsLineTotal(unitPrice, qty));
  if (isWeightBased(veg.unit)) {
    const odd = QUICK_WEIGHTS.indexOf(qty) === -1;   // e.g. 1.5kg in the cart: say which quantity this is
    return '<strong>' + total + '</strong>'
      + (odd ? '<span class="veggie-for">' + escHtml(weightLabel(qty)) + '</span>' : '')
      + '<span class="veggie-perkg">' + fsMoney(unitPrice) + '/kg</span>';
  }
  return '<strong>' + total + '</strong>'
    + (qty === 1
        ? '<span class="veggie-unit">/ ' + escHtml(unit) + '</span>'
        : '<span class="veggie-perkg">' + fsMoney(unitPrice) + '/' + escHtml(unit) + ' &times; ' + qty + '</span>');
}

/** The selector row under the price. */
function pickHtml(veg, ctx) {
  const id = escHtml(veg.veg_id);
  const unavail = !parseInt(veg.is_available);
  const dis = unavail ? ' disabled' : '';
  if (isWeightBased(veg.unit)) {
    const cur = shownQty(veg);
    return '<div class="veg-pick veg-chips" role="group" aria-label="Choose quantity of ' + escHtml(veg.name) + '">'
      + QUICK_WEIGHTS.map(w =>
          '<button type="button" class="veg-chip' + (w === cur ? ' active' : '') + '" data-w="' + w + '"'
          + ' aria-pressed="' + (w === cur) + '"' + dis
          + ' onclick="pickWeight(\'' + id + '\',' + w + ',\'' + ctx + '\')">' + weightLabel(w) + '</button>').join('')
      + '</div>';
  }
  // Pieces, bunches and other units: no chooser (ADD adds 1, then the card shows the green stepper),
  // so a quiet line fills the row where the kg chips would be, and the cards line up.
  return '<div class="veg-pick veg-note">Sold per ' + escHtml(String(veg.unit || 'piece').toLowerCase()) + '</div>';
}

/** True when one more tap on "-" takes the item out of the cart (250g of a Kg item, 1 of anything else). */
function atMinStep(veg, qty) {
  return qty > 0 && qty <= (isWeightBased(veg.unit) ? WEIGHT_VALUES[1] : 1);
}

/** The ADD button, which opens into a green stepper once the item is in the cart. */
function buyHtml(veg, ctx, qty, unavail, weight) {
  const id = escHtml(veg.veg_id);
  return `
      <div class="qty-control${ctx === 'd' ? ' d-qty' : ''}">
        <button class="qty-btn minus${atMinStep(veg, qty) ? ' is-remove' : ''}"
                id="${ctx}-minus-${id}"
                onclick="${weight ? `cycleQty('${id}',-1,'${ctx}')` : `updateQty('${id}',-1,'${ctx}')`}"
                ${qty === 0 || unavail ? 'disabled' : ''}
                aria-label="${atMinStep(veg, qty) ? 'Remove ' : 'Decrease quantity of '}${escHtml(veg.name)}${atMinStep(veg, qty) ? ' from cart' : ''}">&#8722;</button>
        ${weight
          ? `<input class="qty-input qty-weight-input" type="text" readonly
                   value="${weightLabel(qty)}" id="${ctx}-qty-${id}"
                   aria-label="Quantity of ${escHtml(veg.name)}"
                   ${unavail ? 'disabled' : ''}>`
          : `<input class="qty-input" type="number" min="0" max="${vegMax(veg)}"
                   value="${qty}" id="${ctx}-qty-${id}"
                   aria-label="Quantity of ${escHtml(veg.name)}"
                   ${unavail ? 'disabled' : ''}
                   oninput="handleQtyInput('${id}',this.value,'${ctx}')">`
        }
        <button class="qty-btn plus${qty >= vegMax(veg) ? ' at-max' : ''}"
                onclick="plusTap('${id}','${ctx}')"
                ${unavail ? 'disabled' : ''}
                aria-label="Add ${escHtml(veg.name)} to cart">+</button>
      </div>`;
}

function mobileCard(veg, i) {
  const qty     = Cart.qty(veg.veg_id);
  const unavail = !parseInt(veg.is_available);
  const inCart  = qty > 0;
  const weight  = isWeightBased(veg.unit);
  return `
    <div class="veggie-card ${inCart ? 'in-cart' : ''} ${unavail ? 'veggie-unavailable' : ''} ${revealCards ? 'fs-reveal' : ''}"
         id="m-card-${veg.veg_id}"${revealAttr(i)}>
      <div class="veg-media">${photoHtml(veg, unavail)}${favHtml(veg)}${buyHtml(veg, 'm', qty, unavail, weight)}</div>
      <div class="veggie-info">
        <div class="veggie-name" title="${escHtml(veg.name)}">${escHtml(veg.name)}</div>
        <div class="veggie-price">${priceHtml(veg)}</div>
      </div>
      ${pickHtml(veg, 'm')}
    </div>`;
}

// ══════════════════════════════════════════════════════════════
// DESKTOP — compact horizontal rows
// ══════════════════════════════════════════════════════════════
function renderDesktopList() {
  const list = document.getElementById('veggieListDesktop');
  if (!list) return;

  const filtered = getFilteredVegetables();

  if (!filtered.length) {
    list.innerHTML = VEGETABLES.length ? noMatchHtml() : catalogueEmptyHtml();
    return;
  }

  list.innerHTML = filtered.map((veg, i) => desktopRow(veg, i)).join('');
}

function desktopRow(veg, i) {
  const qty     = Cart.qty(veg.veg_id);
  const unavail = !parseInt(veg.is_available);
  const inCart  = qty > 0;
  const weight  = isWeightBased(veg.unit);
  return `
    <div class="d-veg-row ${inCart ? 'in-cart' : ''} ${unavail ? 'veggie-unavailable' : ''} ${revealCards ? 'fs-reveal' : ''}"
         id="d-card-${veg.veg_id}"${revealAttr(i)}>
      <div class="veg-media">${photoHtml(veg, unavail)}${favHtml(veg)}</div>
      <div class="d-veg-info">
        <span class="d-veg-name">${escHtml(veg.name)}</span>
        <span class="d-veg-price">${priceHtml(veg)}</span>
      </div>
      ${pickHtml(veg, 'd')}
      ${buyHtml(veg, 'd', qty, unavail, weight)}
    </div>`;
}

// ══════════════════════════════════════════════════════════════
// QTY CONTROLS
// ══════════════════════════════════════════════════════════════

/** Cycle weight-based qty through presets (used for Kg items) */
function cycleQty(vegId, delta, ctx) {
  const currentQty = Cart.qty(vegId);
  const newQty = nextWeight(currentQty, delta);
  if (newQty === currentQty) return; // at min/max
  const limitVeg = VEGETABLES.find(v => v.veg_id === vegId);
  if (delta > 0 && limitVeg && newQty > vegMax(limitVeg)) { showToast(maxMessage(limitVeg)); return; }
  // Update the current view's input BEFORE applyQtyChange (just like updateQty does)
  const input = document.getElementById(`${ctx}-qty-${vegId}`);
  if (input) input.value = weightLabel(newQty);
  applyQtyChange(vegId, newQty, ctx);
}

/** Tap on a quantity chip: before ADD it only chooses; once in the cart it sets that quantity. */
function pickWeight(vegId, w, ctx) {
  const veg = VEGETABLES.find(v => v.veg_id === vegId);
  if (!veg || !parseInt(veg.is_available)) return;
  if (w > vegMax(veg)) { showToast(maxMessage(veg)); return; }
  if (Cart.qty(vegId) > 0) {
    if (Cart.qty(vegId) === w) return;
    setCartQtyAbsolute(veg, w, ctx);
  } else {
    pendingQty[vegId] = w;
    syncCard(vegId);
  }
}

function setCartQtyAbsolute(veg, qty, ctx) {
  ['m', 'd'].forEach(c => {
    const input = document.getElementById(`${c}-qty-${veg.veg_id}`);
    if (input) input.value = isWeightBased(veg.unit) ? weightLabel(qty) : qty;
  });
  applyQtyChange(veg.veg_id, qty, ctx);
}

/** The green button: ADD puts the chosen quantity in the cart; inside the cart it adds one more step. */
function plusTap(vegId, ctx) {
  const veg = VEGETABLES.find(v => v.veg_id === vegId);
  if (!veg) return;
  const have = Cart.qty(vegId);
  if (have > 0) {
    return isWeightBased(veg.unit) ? cycleQty(vegId, 1, ctx) : updateQty(vegId, 1, ctx);
  }
  const want = pendingFor(veg);
  if (want > vegMax(veg)) { showToast(maxMessage(veg)); return; }
  setCartQtyAbsolute(veg, want, ctx);
}

/** Refresh price, chips, stepper and the in-cart note of one vegetable on every card showing it. */
function syncCard(vegId) {
  const veg = VEGETABLES.find(v => v.veg_id === vegId);
  if (!veg) return;
  const inCart = Cart.qty(vegId);
  const cur = shownQty(veg);
  ['m', 'd'].forEach(ctx => {
    const card = document.getElementById((ctx === 'm' ? 'm-card-' : 'd-card-') + vegId);
    if (!card) return;
    const price = card.querySelector('.veggie-price, .d-veg-price');
    if (price) price.innerHTML = priceHtml(veg);
    card.querySelectorAll('.veg-chip').forEach(b => {
      const on = parseFloat(b.dataset.w) === cur;
      b.classList.toggle('active', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    const minusBtn = card.querySelector('.qty-btn.minus');
    if (minusBtn) {
      const rm = atMinStep(veg, inCart);
      minusBtn.classList.toggle('is-remove', rm);
      minusBtn.setAttribute('aria-label', rm ? 'Remove ' + veg.name + ' from cart' : 'Decrease quantity of ' + veg.name);
    }
    const plusBtn = card.querySelector('.qty-btn.plus');
    if (plusBtn) plusBtn.setAttribute('aria-label', (inCart > 0 ? 'Add one more ' : 'Add ') + veg.name + (inCart > 0 ? '' : ' to cart'));
  });
}

function updateQty(vegId, delta, ctx) {
  const input = document.getElementById(`${ctx}-qty-${vegId}`);
  if (!input) return;
  const limitVeg = VEGETABLES.find(v => v.veg_id === vegId);
  const before = parseInt(input.value) || 0;
  let newVal = Math.max(0, before + delta);
  if (limitVeg && newVal > vegMax(limitVeg)) {
    showToast(maxMessage(limitVeg));
    newVal = vegMax(limitVeg);
    if (newVal === before) return;
  }
  input.value  = newVal;
  applyQtyChange(vegId, newVal, ctx);
}

function handleQtyInput(vegId, rawVal, ctx) {
  let val = parseInt(rawVal);
  if (isNaN(val) || val < 0) val = 0;
  const limitVeg = VEGETABLES.find(v => v.veg_id === vegId);
  const cap = limitVeg ? vegMax(limitVeg) : 100;
  if (val > cap) { val = cap; showToast(maxMessage(limitVeg)); }
  const input = document.getElementById(`${ctx}-qty-${vegId}`);
  if (input) input.value = val;
  applyQtyChange(vegId, val, ctx);
}

function applyQtyChange(vegId, qty, ctx) {
  const veg = VEGETABLES.find(v => v.veg_id === vegId);
  if (!veg) return;
  const weight = isWeightBased(veg.unit);

  // Update card highlight + minus button state
  const prefix = ctx === 'm' ? 'm-card-' : 'd-card-';
  const card   = document.getElementById(prefix + vegId);
  if (qty > 0 && !Cart.has(vegId)) {
    flyToCart(card);
    if (navigator.vibrate && (!navigator.userActivation || navigator.userActivation.hasBeenActive)) navigator.vibrate(8);
  }
  if (card) {
    card.classList.toggle('in-cart', qty > 0);
    const minus = card.querySelector('.qty-btn.minus');
    if (minus) minus.disabled = (qty === 0);
    const plus = card.querySelector('.qty-btn.plus');
    if (plus) plus.classList.toggle('at-max', qty >= vegMax(veg));
  }

  // Sync the other view (mobile ↔ desktop)
  const otherCtx   = ctx === 'm' ? 'd' : 'm';
  const otherInput = document.getElementById(`${otherCtx}-qty-${vegId}`);
  if (otherInput) {
    const otherCard = document.getElementById(
      (otherCtx === 'm' ? 'm-card-' : 'd-card-') + vegId
    );
    if (weight) {
      otherInput.value = weightLabel(qty);
    } else {
      otherInput.value = qty;
    }
    if (otherCard) {
      otherCard.classList.toggle('in-cart', qty > 0);
      const otherMinus = otherCard.querySelector('.qty-btn.minus');
      if (otherMinus) otherMinus.disabled = (qty === 0);
      const otherPlus = otherCard.querySelector('.qty-btn.plus');
      if (otherPlus) otherPlus.classList.toggle('at-max', qty >= vegMax(veg));
    }
  }

  // Update cart
  if (qty === 0) {
    Cart.remove(vegId);
  } else {
    Cart.set(
      vegId,
      veg.name,
      vegPhoto(veg),
      qty,
      parseFloat(veg.price),
      veg.unit,
      vegMax(veg)
    );
  }

  updateSummaryPanel();
  updateCartUI();
  updateBottomNavBadge();
  syncCard(vegId);
  window.dispatchEvent(new Event('fs:cart'));   // the offer strip's + buttons follow the cart
}

// ══════════════════════════════════════════════════════════════
// DESKTOP SUMMARY PANEL
// ══════════════════════════════════════════════════════════════
function updateSummaryPanel() {
  const summaryItems  = document.getElementById('summaryItems');
  const summaryBill   = document.getElementById('summaryBill');
  const summaryAction = document.getElementById('summaryAction');
  const countChip     = document.getElementById('summaryCountChip');
  if (!summaryItems) return;

  const items       = Cart.get();
  const uniqueCount = items.length;

  // Update count chip
  if (countChip) {
    countChip.textContent = `${uniqueCount} ${uniqueCount === 1 ? 'item' : 'items'}`;
    countChip.classList.toggle('visible', uniqueCount > 0);
  }

  if (uniqueCount === 0) {
    summaryItems.innerHTML = `
      <div class="summary-empty">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none"
             stroke="var(--text-muted)" stroke-width="1.3"
             stroke-linecap="round" stroke-linejoin="round">
          <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
          <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
        </svg>
        <p>No items yet</p>
        <span>Add vegetables from the list</span>
      </div>`;
    if (summaryBill)   summaryBill.style.display   = 'none';
    if (summaryAction) summaryAction.style.display = 'none';
    return;
  }

  summaryItems.innerHTML = items.map(item => `
    <div class="summary-item-row">
      <div class="summary-item-img">
        <img src="${item.img}" alt="" loading="lazy"
             onerror="this.style.display='none'">
      </div>
      <div class="summary-item-info">
        <span class="summary-item-name">${escHtml(item.name)}</span>
        <span class="summary-item-qty">${displayQty(item.qty, item.unit)}</span>
      </div>
      <span class="summary-item-price">
        ${fsMoney(fsLineTotal(item.price, item.qty))}
      </span>
    </div>`).join('');

  // Also update the local input fields with the formatted weight label
  items.forEach(item => {
    if (isWeightBased(item.unit)) {
      ['m-qty-' + item.id, 'd-qty-' + item.id].forEach(function(id) {
        const inp = document.getElementById(id);
        if (inp) inp.value = weightLabel(item.qty);
      });
    }
  });

  const subtotal          = Cart.subtotal();
  const freeDeliveryMin   = window.FREE_DELIVERY_MIN || 500;
  const freeDelivery      = subtotal >= freeDeliveryMin;
  const transport         = freeDelivery ? 0 : TRANSPORT;
  const total             = subtotal + transport;

  const subEl        = document.getElementById('summarySubtotal');
  const totEl        = document.getElementById('summaryTotal');
  const transportRow = document.getElementById('summaryTransportRow');

  if (subEl) subEl.textContent = `${fsMoney(subtotal)}`;

  if (transportRow) {
    if (freeDelivery) {
      transportRow.innerHTML = '<span style="color:var(--green-primary);font-weight:600;">Free delivery</span><span style="color:var(--green-primary);">₹0</span>';
    } else {
      transportRow.innerHTML = `<span>Transport</span><span>${fsMoney(TRANSPORT)}</span>`;
    }
  }

  if (totEl) totEl.textContent = `${fsMoney(total)}`;

  if (summaryBill)   summaryBill.style.display   = 'block';
  if (summaryAction) summaryAction.style.display = 'block';
}

// ── Clear cart (desktop) ──────────────────────────────────────
function clearCartDesktop() {
  let backdrop = document.getElementById('desktopClearBackdrop');
  if (!backdrop) {
    backdrop = document.createElement('div');
    backdrop.id        = 'desktopClearBackdrop';
    backdrop.className = 'fs-dialog-backdrop';
    backdrop.onclick   = closeDesktopClearDialog;
    document.body.appendChild(backdrop);

    const dialog = document.createElement('div');
    dialog.id        = 'desktopClearDialog';
    dialog.className = 'fs-dialog';
    dialog.innerHTML = `
      <div class="fs-dialog-icon">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none"
             stroke="currentColor" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round">
          <polyline points="3 6 5 6 21 6"/>
          <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
          <path d="M10 11v6M14 11v6"/>
          <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
        </svg>
      </div>
      <h3 class="fs-dialog-title">Clear all items?</h3>
      <p class="fs-dialog-msg">All vegetables will be removed from your order.</p>
      <div class="fs-dialog-actions">
        <button class="fs-dialog-btn fs-dialog-cancel"
                onclick="closeDesktopClearDialog()">Cancel</button>
        <button class="fs-dialog-btn fs-dialog-confirm"
                onclick="confirmDesktopClear()">Yes, Clear All</button>
      </div>`;
    document.body.appendChild(dialog);
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape') closeDesktopClearDialog();
    });
  }
  backdrop.classList.add('visible');
  document.getElementById('desktopClearDialog').classList.add('visible');
}

function closeDesktopClearDialog() {
  const b = document.getElementById('desktopClearBackdrop');
  const d = document.getElementById('desktopClearDialog');
  if (b) b.classList.remove('visible');
  if (d) d.classList.remove('visible');
}

function confirmDesktopClear() {
  closeDesktopClearDialog();
  Cart.clear();
  // Reset all inputs
  VEGETABLES.forEach(veg => {
    ['m', 'd'].forEach(ctx => {
      const inp  = document.getElementById(`${ctx}-qty-${veg.veg_id}`);
      if (inp) inp.value = 0;
      const card = document.getElementById(`${ctx}-card-${veg.veg_id}`);
      if (card) {
        card.classList.remove('in-cart');
        const minus = card.querySelector('.qty-btn.minus');
        if (minus) minus.disabled = true;
      }
    });
  });
  updateSummaryPanel();
  updateCartUI();
  updateBottomNavBadge();
}

// ══════════════════════════════════════════════════════════════
// GLOBAL UI SYNC
// ══════════════════════════════════════════════════════════════
function updateCartUI() {
  const uniqueCount = Cart.count();
  const subtotal    = Cart.subtotal();

  // Desktop header cart badge
  const badge = document.getElementById('cartBadge');
  if (badge) {
    badge.textContent = uniqueCount;
    badge.classList.toggle('hidden', uniqueCount === 0);
  }

  updateDeliveryMeter(subtotal);

  // Mobile sticky cart bar
  const bar = document.getElementById('stickyCartBar');
  if (bar) {
    bar.classList.toggle('visible', uniqueCount > 0);
    const countEl = bar.querySelector('.cart-bar-count');
    const totalEl = bar.querySelector('.cart-bar-total');
    if (countEl) countEl.textContent =
      `${uniqueCount} ${uniqueCount === 1 ? 'Item' : 'Items'}`;
    const noteEl = bar.querySelector('.cart-bar-note');
    if (noteEl) noteEl.textContent = cartBarNote(subtotal);
    if (totalEl) {
      const next = `${fsMoney(subtotal)}`;
      if (totalEl.textContent !== next) {
        const btn = bar.querySelector('.sticky-cart-btn');
        btn.classList.remove('fs-bump');
        void btn.offsetWidth; // restart the animation
        btn.classList.add('fs-bump');
      }
      totalEl.textContent = next;
    }
  }
}

function updateBottomNavBadge() {
  const count = Cart.count();
  const badge = document.getElementById('navCartBadge');
  if (badge) {
    badge.textContent = count;
    badge.classList.toggle('hidden', count === 0);
    // Update cart link aria-label with item count
    const cartLink = document.querySelector('.bottom-nav-item[aria-label="View cart"]');
    if (cartLink) {
      cartLink.setAttribute('aria-label',
        count > 0 ? `View cart (${count} ${count === 1 ? 'item' : 'items'})` : 'View cart (empty)');
    }
  }
}

// ── Toast notification ────────────────────────────────────────
function showToast(msg) {
  let t = document.getElementById('appToast');
  if (!t) return;
  t.textContent = msg;
  t.classList.add('show');
  t.setAttribute('role', 'alert');
  // Announce to screen readers
  const ann = document.getElementById('ariaToastAnnounce');
  if (ann) { ann.textContent = msg; }
  setTimeout(() => {
    t.classList.remove('show');
    t.removeAttribute('role');
  }, 2500);
}

// ══════════════════════════════════════════════════════════════
// FAVOURITES, SORT & FILTER
// Favourites live on this phone (the heart on a card); the Sort & filter menu can show only them.
// ══════════════════════════════════════════════════════════════
const FAV_KEY  = 'fs_favs';
const HEART_SVG = '<svg width="15" height="15" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.6-9.3C.9 8.3 2.7 4.5 6.4 4.5c2.1 0 3.8 1.2 5.6 3.4 1.8-2.2 3.5-3.4 5.6-3.4 3.7 0 5.5 3.8 4 7.2C19.5 16.4 12 21 12 21z"/></svg>';

function readIds(key) {
  try { const a = JSON.parse(localStorage.getItem(key)); return Array.isArray(a) ? a.filter(x => typeof x === 'string') : []; } catch (e) { return []; }
}
function writeIds(key, list) { try { localStorage.setItem(key, JSON.stringify(list)); } catch (e) { /* private mode: hearts last until the page closes */ } }
function isFav(id) { return readIds(FAV_KEY).indexOf(id) !== -1; }

/** The signed-in customer's id from the page, or '' for a guest. */
function loggedInUserId() {
  const m = document.querySelector('meta[name="fs-logged-in"]');
  const v = m && m.getAttribute('content');
  return v && v !== '0' ? v : '';
}

/**
 * Signed-in customers keep favourites on their account, so they follow them to any phone.
 * The first time a phone meets an account, its own hearts are added to the account's; after that the account is the master.
 */
async function syncFavourites() {
  const uid = loggedInUserId();
  if (!uid) return;
  try {
    const res = await fetch(fsUrl('api/favourites.php'));
    const data = await res.json();
    if (!data.success || !Array.isArray(data.ids)) return;
    const mine = localStorage.getItem('fs_favs_for') === uid;
    const merged = mine ? data.ids : data.ids.concat(readIds(FAV_KEY).filter(x => data.ids.indexOf(x) === -1));
    writeIds(FAV_KEY, merged.slice(0, 40));
    try { localStorage.setItem('fs_favs_for', uid); } catch (e) {}
    if (merged.length !== data.ids.length) pushFavourites();
    rerenderLists();   // hearts on the cards follow the account
  } catch (e) { /* offline: the hearts on this phone still work */ }
}

let favPushTimer = null;
function pushFavourites() {
  if (!loggedInUserId()) return;
  clearTimeout(favPushTimer);
  favPushTimer = setTimeout(() => {
    fetch(fsUrl('api/favourites.php'), { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ids: readIds(FAV_KEY) }), keepalive: true }).catch(() => {});
  }, 800);
}

function favHtml(veg) {
  const on = isFav(veg.veg_id);
  return '<button type="button" class="fs-fav' + (on ? ' on' : '') + '" data-fav="' + escHtml(veg.veg_id) + '" aria-pressed="' + on + '"'
    + ' aria-label="' + (on ? 'Remove ' : 'Save ') + escHtml(veg.name) + (on ? ' from favourites' : ' to favourites') + '"'
    + ' onclick="toggleFav(\'' + escHtml(veg.veg_id) + '\', event)">' + HEART_SVG + '</button>';
}

function toggleFav(id, ev) {
  if (ev) ev.stopPropagation();
  const favs = readIds(FAV_KEY), i = favs.indexOf(id);
  if (i === -1) favs.unshift(id); else favs.splice(i, 1);
  writeIds(FAV_KEY, favs.slice(0, 40));
  pushFavourites();
  const on = i === -1, veg = VEGETABLES.find(v => v.veg_id === id);
  document.querySelectorAll('.fs-fav').forEach(b => {
    if (b.dataset.fav !== id) return;
    b.classList.toggle('on', on);
    b.setAttribute('aria-pressed', on ? 'true' : 'false');
    b.setAttribute('aria-label', (on ? 'Remove ' : 'Save ') + (veg ? veg.name : '') + (on ? ' from favourites' : ' to favourites'));
  });
  if (view.show === 'fav') rerenderLists();   // an unhearted item leaves the Favourites view
}

// ── Sort & filter ─────────────────────────────────────────────
const view = { sort: 'default', show: 'all' };

function viewApply(list) {
  let out = list;
  if (view.show === 'fav')       { const f = readIds(FAV_KEY); out = out.filter(v => f.indexOf(v.veg_id) !== -1); }
  else if (view.show === 'kg')   out = out.filter(v => isWeightBased(v.unit));
  else if (view.show === 'pc')   out = out.filter(v => !isWeightBased(v.unit));
  else if (view.show === 'cart') out = out.filter(v => Cart.has(v.veg_id));
  if (view.sort !== 'default') {
    const p = v => parseFloat(v.price) || 0;
    out = out.slice();
    if (view.sort === 'low')       out.sort((a, b) => p(a) - p(b));
    else if (view.sort === 'high') out.sort((a, b) => p(b) - p(a));
    else                           out.sort((a, b) => String(a.name).localeCompare(String(b.name)));
  }
  return out;
}

function rerenderLists() { renderMobileList(); renderDesktopList(); }

function paintView() {
  const active = view.sort !== 'default' || view.show !== 'all';
  document.querySelectorAll('.fs-view [data-sort]').forEach(b => { const on = b.dataset.sort === view.sort; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
  document.querySelectorAll('.fs-view [data-show]').forEach(b => { const on = b.dataset.show === view.show; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
  document.querySelectorAll('.fs-view-btn').forEach(b => b.classList.toggle('is-active', active));
  document.querySelectorAll('[data-view-clear]').forEach(b => { b.hidden = !active; });
}

function resetView() { view.sort = 'default'; view.show = 'all'; paintView(); rerenderLists(); }

function initViewMenus() {
  document.querySelectorAll('.fs-view').forEach(box => {
    box.addEventListener('click', e => {
      if (e.target.closest('[data-view-clear]')) { resetView(); return; }
      const b = e.target.closest('[data-sort],[data-show]');
      if (!b) return;
      if (b.dataset.sort) view.sort = b.dataset.sort;
      if (b.dataset.show) view.show = b.dataset.show;
      paintView();
      rerenderLists();
    });
  });
  paintView();
}
