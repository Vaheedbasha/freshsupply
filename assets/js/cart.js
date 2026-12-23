/**
 * FreshSupply — cart.js
 * Core cart engine using localStorage.
 * Loaded on every page via layout.php.
 */

/** Rupees for display: whole amounts plain (₹120), fractional ones with two decimals (₹7.50, ₹166.50). */
function fsMoney(n) {
  n = Math.round((Number(n) || 0) * 100) / 100;
  return '\u20B9' + n.toLocaleString('en-IN', { minimumFractionDigits: Number.isInteger(n) ? 0 : 2, maximumFractionDigits: 2 });
}

/**
 * Price of one cart line: price x quantity, rounded to paise exactly like the server
 * (includes/pricing.php rounds each line to 2 decimals, then adds the lines up).
 * The tiny nudge stops 8.335 turning into 8.33 because of binary floating point.
 */
function fsLineTotal(price, qty) {
  const v = (Number(price) || 0) * (Number(qty) || 0);
  return Math.round(v * 100 + (v >= 0 ? 1e-7 : -1e-7)) / 100;
}

/** One order never takes more than this of a vegetable sold by Kg (includes/veg_limits.php has the same number). */
const FS_KG_MAX_QTY = 10;

/** The most one order may take of a vegetable: its own limit (`max`, if known), never above the Kg ceiling. */
function fsQtyCap(unit, max) {
  const own = parseInt(max, 10) > 0 ? parseInt(max, 10) : 0;
  if (String(unit).toLowerCase() === 'kg') return own ? Math.min(own, FS_KG_MAX_QTY) : FS_KG_MAX_QTY;
  return own || 100;
}

const Cart = {

  KEY: 'fs_cart',

  /** Get all cart items */
  get() {
    try {
      return JSON.parse(localStorage.getItem(this.KEY)) || [];
    } catch (e) {
      return [];
    }
  },

  /** Save items array to localStorage */
  _save(items) {
    localStorage.setItem(this.KEY, JSON.stringify(items));
    Cart._sync();
  },

  /**
   * Signed-in customers only: a few seconds after the cart changes, send ids and quantities to the
   * shop so it can follow up on carts that were never ordered. Nothing is sent when it has not changed.
   */
  _sync() {
    const who = document.querySelector('meta[name="fs-logged-in"]');
    if (!who || who.getAttribute('content') === '0') return;
    clearTimeout(Cart._syncT);
    Cart._syncT = setTimeout(function () {
      const items = Cart.get().map(function (i) { return { id: i.id, qty: i.qty }; });
      const body = JSON.stringify({ items: items });
      let last = null;
      try { last = sessionStorage.getItem('fs_cart_sync'); } catch (e) {}
      if (last === body || (last === null && !items.length)) return;
      fetch(fsUrl('api/saved-cart.php'), { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true })
        .then(function (r) { if (r.ok) { try { sessionStorage.setItem('fs_cart_sync', body); } catch (e) {} } })
        .catch(function () { /* offline: it goes with the next change */ });
    }, 3000);
  },

  /**
   * Add or update an item in the cart.
   */
  set(id, name, img, qty, price, unit, max) {
    const items = this.get();
    const idx   = items.findIndex(i => i.id === id);
    // Every way into the cart passes here, so no button can put more in than one order may take.
    qty = Math.min(qty, fsQtyCap(unit || (idx >= 0 ? items[idx].unit : ''), max || (idx >= 0 ? items[idx].max : 0)));
    if (idx >= 0) {
      items[idx].qty   = qty;
      items[idx].price = price;
      items[idx].img   = img;
      if (max) items[idx].max = max;
    } else {
      items.push({ id, name, img, qty, price, unit, max: max || undefined });
    }
    this._save(items);
    Cart.refreshBadges();
  },

  /**
   * Apply the shop's current "max per order" limits to the saved cart. `list` is the
   * vegetable list from the API. Returns the names of items that had to be reduced.
   */
  applyLimits(list) {
    const items = this.get();
    const cut = [];
    items.forEach(it => {
      const veg = list.find(v => v.veg_id === it.id);
      const max = veg ? parseInt(veg.max_qty, 10) : 0;
      if (max > 0) it.max = fsQtyCap(veg.unit, max);
      const cap = fsQtyCap(it.unit, it.max);
      if (it.qty > cap) { it.qty = cap; cut.push(it.name); }
    });
    this._save(items);
    return cut;
  },

  /**
   * Bring the saved cart's prices in line with the shop's current ones (an offer starting or ending, or a
   * price change). `list` is the vegetable list from the API. Returns the names whose price changed.
   */
  applyPrices(list) {
    const items = this.get();
    const changed = [];
    items.forEach(it => {
      const veg = list.find(v => v.veg_id === it.id);
      const now = veg ? parseFloat(veg.price) : NaN;
      if (now > 0 && Math.abs(now - it.price) > 0.004) { it.price = now; changed.push(it.name); }
    });
    if (changed.length) this._save(items);
    return changed;
  },

  /** Remove an item by id */
  remove(id) {
    this._save(this.get().filter(i => i.id !== id));
    Cart.refreshBadges();
  },

  /** Clear entire cart */
  clear() {
    localStorage.removeItem(this.KEY);
    Cart._sync();
    Cart.refreshBadges();
  },

  /** Number of unique items in cart */
  count() {
    return this.get().length;
  },

  /** Total qty across all items */
  totalQty() {
    return this.get().reduce((s, i) => s + i.qty, 0);
  },

  /** Subtotal (before transport) */
  subtotal() {
    return Math.round(this.get().reduce((s, i) => s + fsLineTotal(i.price, i.qty), 0) * 100) / 100;
  },

  /** Returns true if item with given id is in cart */
  has(id) {
    return this.get().some(i => i.id === id);
  },

  /** Get qty of a specific item (0 if not in cart) */
  qty(id) {
    const item = this.get().find(i => i.id === id);
    return item ? item.qty : 0;
  },

  /** Update cart badges on all visible elements */
  refreshBadges() {
    const count = this.count();
    ['cartBadge', 'navCartBadge'].forEach(function(id) {
      const el = document.getElementById(id);
      if (el) {
        el.textContent = count;
        el.classList.toggle('hidden', count === 0);
      }
    });
  },
};

// ── Global dialog (replaces alert()) ───────────────────────────
// ── Context-aware icon mapping for dialogs ─────────────────────
const FS_DIALOG_ICONS = {
  error:     { icon: '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',           bg: '#FEF2F2', color: '#E53935' },
  success:   { icon: '<path d="M20 6L9 17l-5-5"/>',                                                                                                              bg: '#E4F5DC', color: '#0E7A3A' },
  warning:   { icon: '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>', bg: '#FFFBEB', color: '#F59E0B' },
  info:      { icon: '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',             bg: '#E3F2FD', color: '#1565C0' },
  confirm:   { icon: '<circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>',                 bg: '#FEF2F2', color: '#E53935' },
};

// ── Context-aware dialog (replaces alert()) ────────────────────
function showFsDialog(title, message, callback, type) {
  let backdrop = document.getElementById('fsGlobalDialogBackdrop');
  let dialog = document.getElementById('fsGlobalDialog');
  
  if (!backdrop) {
    backdrop = document.createElement('div');
    backdrop.id = 'fsGlobalDialogBackdrop';
    backdrop.className = 'fs-dialog-backdrop';
    backdrop.onclick = closeFsDialog;
    document.body.appendChild(backdrop);
    
    dialog = document.createElement('div');
    dialog.id = 'fsGlobalDialog';
    dialog.className = 'fs-dialog';
    dialog.innerHTML = `
      <div class="fs-dialog-icon" id="fsGlobalDialogIcon">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        </svg>
      </div>
      <h3 class="fs-dialog-title" id="fsGlobalDialogTitle">Notice</h3>
      <p class="fs-dialog-msg" id="fsGlobalDialogMsg"></p>
      <div class="fs-dialog-actions">
        <button class="fs-dialog-btn fs-dialog-cancel" id="fsGlobalDialogCancel" style="display:none;">Cancel</button>
        <button class="fs-dialog-btn fs-dialog-confirm" id="fsGlobalDialogOk" style="background:var(--green-primary);">OK</button>
      </div>`;
    document.body.appendChild(dialog);
    
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') closeFsDialog();
    });
  }
  
  // Determine icon set based on type
  const iconSet = (type === 'confirm' || type === 'yesno') ? FS_DIALOG_ICONS.confirm
    : (!type || type === 'ok') ? FS_DIALOG_ICONS.info
    : FS_DIALOG_ICONS.info;
  
  const iconSvg = document.querySelector('#fsGlobalDialogIcon svg');
  if (iconSvg) iconSvg.innerHTML = iconSet.icon;
  const iconWrap = document.getElementById('fsGlobalDialogIcon');
  if (iconWrap) {
    iconWrap.style.background = iconSet.bg;
    iconWrap.style.color = iconSet.color;
  }
  
  document.getElementById('fsGlobalDialogTitle').textContent = title || 'Notice';
  document.getElementById('fsGlobalDialogMsg').textContent = message || '';
  
  const okBtn = document.getElementById('fsGlobalDialogOk');
  const cancelBtn = document.getElementById('fsGlobalDialogCancel');
  
  okBtn.style.display = '';
  cancelBtn.style.display = 'none';
  
  if (type === 'ok') {
    okBtn.textContent = 'OK';
    okBtn.style.background = 'var(--green-primary)';
    okBtn.onclick = function() { closeFsDialog(); if (callback) callback(); };
  } else if (type === 'confirm' || type === 'yesno') {
    cancelBtn.style.display = '';
    cancelBtn.textContent = 'Cancel';
    cancelBtn.onclick = closeFsDialog;
    okBtn.textContent = 'Yes';
    okBtn.style.background = '#E53935';
    okBtn.onclick = function() { closeFsDialog(); if (callback) callback(); };
  } else {
    okBtn.textContent = 'OK';
    okBtn.style.background = 'var(--green-primary)';
    okBtn.onclick = function() { closeFsDialog(); if (callback) callback(); };
  }
  
  backdrop.classList.add('visible');
  dialog.classList.add('visible');
}

function closeFsDialog() {
  const b = document.getElementById('fsGlobalDialogBackdrop');
  const d = document.getElementById('fsGlobalDialog');
  if (b) b.classList.remove('visible');
  if (d) d.classList.remove('visible');
}

// Auto-update badges on any page that includes cart.js
document.addEventListener('DOMContentLoaded', function() {
  Cart.refreshBadges();
});
// A signed-in customer who opens the app with a cart already filled: let the shop know about it once
document.addEventListener("DOMContentLoaded", function () { Cart._sync(); });

/**
 * The customer's last known location, kept only on this phone (never sent anywhere by itself).
 * The shop asks once when the site is opened; the cart page then uses it to fill an empty address.
 * It goes to the server only inside an order, as the delivery pin.
 */
window.FS_LOC_KEY = 'fs_loc_last';
window.FS_LOC_ASKED = 'fs_loc_asked';
window.FS_ROUGH_M = 100;   // a fix wider than this is called rough and is not trusted to choose the area
window.fsRememberLocation = function (lat, lng, acc) {
  try { localStorage.setItem(FS_LOC_KEY, JSON.stringify({ lat: lat, lng: lng, acc: acc || 0, t: Date.now() })); } catch (e) {}
};
/**
 * One good location fix, or a clear failure. Phones often miss the first GPS request indoors, or answer with a rough
 * network fix, so this watches for a few seconds and keeps the best fix (it stops at once on a fix within `good` metres),
 * falls back to a coarse network fix when the precise request fails, and always ends: if the browser's own location
 * question is never answered, it gives up after a hard limit instead of leaving the button waiting for ever.
 * Resolves { lat, lng, acc }; rejects with an object that has a `code` (1 = turned off, 2 = unavailable, 3 = too slow).
 *   precise: use the GPS (manual taps); false = quick network fix, first answer wins (automatic)
 */
window.fsGetPosition = function (o) {
  o = o || {};
  var precise = o.precise !== false;
  var wait = o.wait || (precise ? 10000 : 6000);
  var good = o.good || (precise ? 50 : 1e9);
  var maxAge = o.maxAge !== undefined ? o.maxAge : (precise ? 15000 : 600000);
  return new Promise(function (resolve, reject) {
    if (!('geolocation' in navigator)) { reject({ code: 2 }); return; }
    var best = null, settled = false, wid = null, timer = null, hard = null, lastErr = null;
    var conv = function (p) { return { lat: p.coords.latitude, lng: p.coords.longitude, acc: Math.round(p.coords.accuracy || 0) }; };
    var stopWatch = function () { if (wid !== null) { try { navigator.geolocation.clearWatch(wid); } catch (e) {} wid = null; } };
    var end = function () { stopWatch(); clearTimeout(timer); clearTimeout(hard); };
    var ok = function (c) { if (settled) return; settled = true; end(); resolve(c); };
    var fail = function (e) { if (settled) return; settled = true; end(); reject(e && e.code ? e : { code: 2 }); };
    var coarse = function () {
      navigator.geolocation.getCurrentPosition(function (p) { ok(conv(p)); },
        function (e) { fail(lastErr && lastErr.code === 1 ? lastErr : e); },
        { enableHighAccuracy: false, timeout: 10000, maximumAge: 10 * 60 * 1000 });
    };
    hard = setTimeout(function () { fail({ code: 3 }); }, wait + 12000);
    timer = setTimeout(function () { stopWatch(); if (settled) return; if (best) ok(best); else coarse(); }, wait);
    try {
      wid = navigator.geolocation.watchPosition(function (p) {
        var c = conv(p);
        if (!best || c.acc < best.acc) best = c;
        if (c.acc <= good) ok(best);
      }, function (e) {
        lastErr = e;
        if (e && e.code === 1) { fail(e); return; }
        if (!best) { stopWatch(); clearTimeout(timer); coarse(); }
      }, { enableHighAccuracy: precise, maximumAge: maxAge, timeout: wait });
    } catch (e) { fail({ code: 2 }); }
  });
};
window.fsLastLocation = function (maxAgeMs) {
  try {
    const d = JSON.parse(localStorage.getItem(FS_LOC_KEY) || 'null');
    if (d && isFinite(d.lat) && isFinite(d.lng) && Date.now() - d.t < maxAgeMs && Math.abs(d.lat) <= 90 && Math.abs(d.lng) <= 180) return d;
  } catch (e) {}
  return null;
};
