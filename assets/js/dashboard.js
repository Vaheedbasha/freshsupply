/**
 * FreshSupply, dashboard.js
 * Account page: Orders, Profile, Saved Addresses.
 * Config injected via window.FRESH_CONFIG.
 * 
 * Features:
 * - Real-time order status polling (30s interval)
 * - Compact visual-only progress bar (no text labels)
 * - Status change detection with toast + highlight animation
 */

const TRANSPORT = (window.FRESH_CONFIG && window.FRESH_CONFIG.transport !== undefined) ? window.FRESH_CONFIG.transport : 39;

// ── Status pipeline (order matters for progress) ───────────────
const STATUS_ORDER = ['pending', 'confirmed', 'out_for_delivery', 'delivered'];   // Confirmed and Processing are one stage

const STATUS_META = {
  pending:          { label: 'Pending',          color: 'var(--st-pending-fg)', bg: 'var(--st-pending-bg)', icon: '' },
  confirmed:        { label: 'Confirmed',        color: 'var(--st-confirmed-fg)', bg: 'var(--st-confirmed-bg)', icon: '' },
  out_for_delivery: { label: 'Out for Delivery', color: 'var(--st-out-fg)', bg: 'var(--st-out-bg)', icon: '' },
  delivered:        { label: 'Delivered',        color: 'var(--st-delivered-fg)', bg: 'var(--st-delivered-bg)', icon: '' },
  failed:           { label: 'Failed',           color: 'var(--st-failed-fg)', bg: 'var(--st-failed-bg)', icon: '' },
  cancelled:        { label: 'Cancelled',        color: 'var(--st-failed-fg)', bg: 'var(--st-failed-bg)', icon: '' },
};

STATUS_META.processing = STATUS_META.confirmed;   // orders saved as "processing" earlier read as Confirmed

let ADDRESSES = [];
let EDITING_ADDRESS_ID = null;

// Store previous order statuses for change detection
let _prevStatuses = new Map();
let _pollStartTime = Date.now();

document.addEventListener('DOMContentLoaded', async () => {
  await loadOrders();
  loadAddresses();
  // Start polling for order status updates
  startOrderPolling();
  
  // Check if a new order was just placed (from order-success redirect)
  const urlParams = new URLSearchParams(window.location.search);
  const newOrderId = urlParams.get('new_order');
  if (newOrderId) {
    // Remove the param from URL without reloading
    const url = new URL(window.location);
    url.searchParams.delete('new_order');
    window.history.replaceState({}, '', url);
    // Show a toast notification
    setTimeout(() => {
      showToast('New order ' + newOrderId + ' placed successfully!');
      // Navigate to the orders page
      if (typeof accNav === 'function') accNav('orders');
      // Scroll to the new order card after a brief delay
      setTimeout(() => {
        const card = document.getElementById('card-' + esc(newOrderId));
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }, 500);
    }, 1000);
  }
});

// ── Tab switching ──────────────────────────────────────────────
function switchDashTab(tab) {
  ['orders','profile','addresses'].forEach(t => {
    document.getElementById('dtab-' + t)?.classList.toggle('active', t === tab);
    document.getElementById('dashPanel-' + t)?.classList.toggle('active', t === tab);
  });
}

function fmtIST(isoStr) {
  if (!isoStr) return '\u2014';
  const d = new Date(isoStr);
  const date = d.toLocaleDateString('en-IN', {
    day:'numeric', month:'short', year:'numeric', timeZone:'Asia/Kolkata'
  });
  const time = d.toLocaleTimeString('en-IN', {
    hour:'2-digit', minute:'2-digit', hour12:true, timeZone:'Asia/Kolkata'
  }).toUpperCase();
  return `${date} ${time}`;
}

function fmtDelivery(dateStr) {
  return new Date(dateStr + 'T00:00:00')
    .toLocaleDateString('en-IN', { weekday:'short', day:'numeric', month:'short', year:'numeric' });
}

function esc(str) {
  const d = document.createElement('div');
  d.textContent = str || '';
  return d.innerHTML;
}

// ── Load orders ───────────────────────────────────────────────
async function loadOrders() {
  try {
    const res  = await fetch(fsUrl('api/orders.php?action=history'));
    const data = await res.json();
    if (!data.success) throw new Error(data.message || 'Could not load orders.');
    renderOrders(data.orders);
  } catch (err) {
    document.getElementById('ordersContainer').innerHTML = `
      <div class="dash-empty">
        <svg width="48" height="48" viewBox="0 0 24 24" fill="none"
             stroke="var(--text-muted)" stroke-width="1.3"
             stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="10"/>
          <line x1="12" y1="8" x2="12" y2="12"/>
          <line x1="12" y1="16" x2="12.01" y2="16"/>
        </svg>
        <p>Could not load orders.</p>
        <span>${esc(err.message)}</span>
      </div>`;
  }
}

// ── Render order cards ────────────────────────────────────────
function renderOrders(orders) {
  const container = document.getElementById('ordersContainer');

  if (!orders || orders.length === 0) {
    container.innerHTML = `
      <div class="dash-empty">
        <svg width="52" height="52" viewBox="0 0 24 24" fill="none"
             stroke="var(--text-muted)" stroke-width="1.3"
             stroke-linecap="round" stroke-linejoin="round">
          <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/>
          <rect x="9" y="3" width="6" height="4" rx="1"/>
          <line x1="9" y1="12" x2="15" y2="12"/>
          <line x1="9" y1="16" x2="13" y2="16"/>
        </svg>
        <p>No orders yet</p>
        <span>Your order history will appear here</span>
        <a href="index.php" class="dash-new-order-btn" style="margin-top:16px">Place First Order</a>
      </div>`;
    return;
  }
  container.innerHTML = orders.map(order => orderCard(order)).join('');

  // Store initial statuses for change detection on next poll
  orders.forEach(o => _prevStatuses.set(o.order_id, o.status));
}

// ── Compact progress bar, with the stage names under it ─────────
function buildProgressBar(status) {
  if (status === 'cancelled') {
    return `<div class="dash-progress-status-line dash-progress-cancelled">
      <span class="dash-progress-icon"></span>
      <span class="dash-progress-status-text">Order Cancelled</span>
    </div>`;
  }
  if (status === 'failed') {
    return `<div class="dash-progress-status-line dash-progress-failed">
      <span class="dash-progress-icon"></span>
      <span class="dash-progress-status-text">Order Failed</span>
    </div>`;
  }

  const currentIdx = STATUS_ORDER.indexOf(status === 'processing' ? 'confirmed' : status);
  if (currentIdx === -1) return '';

  return `<div class="dash-progress-bar">` +
    STATUS_ORDER.map((s, i) => {
      const isCompleted = i < currentIdx;
      const isCurrent = i === currentIdx;
      // Tooltip shows on hover
      const meta = STATUS_META[s];
      const dotClass = isCurrent ? 'dash-pdot current' : (isCompleted ? 'dash-pdot done' : 'dash-pdot');
      const lineAfter = i < STATUS_ORDER.length - 1;
      return `<span class="${dotClass}" title="${meta ? meta.label : s}"></span>` +
        (lineAfter ? `<span class="dash-pline ${i < currentIdx ? 'done' : ''}"></span>` : '');
    }).join('') + `</div>` +
    `<div class="dash-plabels">` + ['Placed', 'Confirmed', 'On the way', 'Delivered']
      .map((label, i) => `<span${i === currentIdx ? ' class="on" aria-current="step"' : ''}>${label}</span>`).join('') + `</div>`;
}

// ── Single order card ─────────────────────────────────────────
function orderCard(order) {
  const isFailed    = order.status === 'failed';
  const isCancelled = order.status === 'cancelled';
  const st          = STATUS_META[order.status] || STATUS_META.pending;
  const progressBar = buildProgressBar(order.status);
  const items       = Array.isArray(order.items) ? order.items : [];
  
  // Show all items, with expand/collapse toggle for many items at the bottom
  const maxVisibleItems = 4;
  const hasManyItems = items.length > maxVisibleItems;
  const orderId = esc(order.order_id);
  
  // For many items: show first 4, hide rest in a toggleable container, toggle link at the end
  const renderedItems = !hasManyItems ? items.map(i =>
    `<span class="dash-item-chip">${esc(i.name)} <strong>${i.qty} ${esc(i.unit)}</strong></span>`
  ).join('') : `
    ${items.slice(0, maxVisibleItems).map(i =>
      `<span class="dash-item-chip">${esc(i.name)} <strong>${i.qty} ${esc(i.unit)}</strong></span>`
    ).join('')}
    <div class="dash-items-extra" id="extra-${orderId}" style="display:none;">
      ${items.slice(maxVisibleItems).map(i =>
        `<span class="dash-item-chip">${esc(i.name)} <strong>${i.qty} ${esc(i.unit)}</strong></span>`
      ).join('')}
    </div>
  `;
  
  // Toggle link at the END (outside the items container)
  const toggleLink = hasManyItems
    ? `<div class="dash-items-toggle" id="more-${orderId}" onclick="toggleMoreItems('${orderId}')" style="cursor:pointer;color:var(--green-primary);font-size:12px;font-weight:600;margin-top:6px;">+${items.length - maxVisibleItems} more</div>`
    : '';

  // ── Collapsible toggle function (uses DOM for count, not closure) ──
  if (!window._moreTogglesAdded) {
    window._moreTogglesAdded = true;
    window.toggleMoreItems = function(oid) {
      const extra = document.getElementById('extra-' + oid);
      const more = document.getElementById('more-' + oid);
      if (!extra || !more) return;
      const isShowing = extra.style.display !== 'none';
      extra.style.display = isShowing ? 'none' : 'flex';
      extra.style.flexWrap = 'wrap';
      extra.style.gap = '6px';
      // Calculate count from actual DOM children (avoids closure stale-data bug)
      const extraCount = extra.children.length;
      more.textContent = isShowing ? '+' + extraCount + ' more' : 'Show less';
    };
  }

  // Cancellation: only show cancel button if order is still PENDING (not confirmed or later)
  const canCancel = order.status === 'pending' && order.cancellable;
  const isPending = order.status === 'pending';

  const cancelBtn = isCancelled
    ? `<span class="dash-no-edit" style="color:var(--fs-danger);">
         <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor"
              stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
           <circle cx="12" cy="12" r="10"/>
           <line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>
         </svg>
         Cancelled
       </span>`
    : (canCancel
        ? `<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
             <button class="dash-cancel-btn" onclick="confirmCancelOrder('${esc(order.order_id)}')">
               <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                 <circle cx="12" cy="12" r="10"/>
                 <line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>
               </svg>
               Cancel
             </button>
           </div>`
        : (isPending && !order.cancellable
            ? `<span class="dash-no-edit" style="color:var(--text-muted);font-size:12px;">
                 Cancel time over. Call us to change it.
               </span>`
            : ''));

  const isDelivered = order.status === 'delivered';
  
  // ── Rate button (appears for delivered orders) ──
  const stars = Number(order.rating) || 0;
  if (stars) _orderRatings[order.order_id] = { rating: stars, note: order.rating_note || '' };
  const rateBtn = isDelivered
    ? `<button class="dash-reorder-btn" onclick="openRateDialog('${esc(order.order_id)}')" style="margin-top:6px;background:#F6E7D0;color:#B85C0A;border-color:#E6C99A;">
         <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
           <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
         </svg>
         ${stars ? '<span>Your rating</span> ' + '★'.repeat(stars) : 'Rate Delivery'}
       </button>`
    : '';
  
  // ── Reorder button (appears for delivered orders) ──
  const reorderBtn = isDelivered
    ? `<button class="dash-reorder-btn" onclick="reorderOrder('${esc(order.order_id)}')" style="margin-top:6px;">
         <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
           <polyline points="23 4 23 10 17 10"/>
           <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
         </svg>
         Reorder
       </button>`
    : '';

  // ── Invoice (PDF): ready once the order is delivered ──
  const invoiceBtn = order.status !== 'delivered' ? ''
    : `<a class="dash-reorder-btn dash-invoice-btn" href="${fsUrl('invoice.php?order=' + encodeURIComponent(order.order_id))}" download
          aria-label="Download invoice for ${esc(order.order_id)} (PDF)">
         <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
           <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>
         </svg>
         Download invoice
       </a>`;

  // ── Refunds: money given back, each with its credit note ──
  const refundHtml = (order.refunds && order.refunds.length)
    ? `<div class="dash-refunds">${order.refunds.map(r =>
        `<a href="${fsUrl('credit-note.php?id=' + encodeURIComponent(r.credit_no))}" download><span>Refunded</span> ${fsMoney(r.amount)} &middot; <span>Credit note</span> ${esc(r.credit_no)}</a>`).join('')}</div>`
    : '';

  return `
    <div class="dash-order-card ${isCancelled ? 'dash-order-cancelled' : ''} ${isFailed ? 'dash-order-failed' : ''}"
         id="card-${esc(order.order_id)}" data-order-id="${esc(order.order_id)}" data-status="${esc(order.status)}">
      <div class="dash-order-head">
        <div class="dash-order-id-wrap">
          <span class="dash-order-id">${esc(order.order_id)}</span>
        </div>
        <span class="dash-status-badge" style="background:${st.bg};color:${st.color}">
          ${st.icon} ${st.label}
        </span>
      </div>
      ${progressBar}
      ${order.eta ? '<div class="dash-eta"><span>Arriving by</span> <strong>' + esc(order.eta) + '</strong></div>' : ''}
      ${order.upi ? fsUpiBox(order.upi) : ''}
      <div class="dash-order-dates">
        <div class="dash-date-item">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="4" width="18" height="18" rx="2"/>
            <path d="M16 2v4M8 2v4M3 10h18"/>
          </svg>
          Delivery: <strong>${fmtDelivery(order.delivery_date)}${order.delivery_slot ? ', ' + esc(order.delivery_slot) : ''}</strong>
        </div>
        <div class="dash-date-item">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"/>
            <polyline points="12 6 12 12 16 14"/>
          </svg>
          Placed: ${fmtIST(order.created_at)}
        </div>
      </div>
      <div class="dash-items-wrap">${renderedItems}</div>
      ${toggleLink}
      ${order.instructions
        ? `<div class="dash-instructions">"${esc(order.instructions)}"</div>` : ''}
      <div class="dash-order-foot">
        <div class="dash-total">
          <span>Total</span>
          <strong>${fsMoney(parseFloat(order.total))}</strong>
        </div>
        ${cancelBtn}
      </div>
      <div class="dash-order-actions">${rateBtn}${reorderBtn}${invoiceBtn}</div>
      ${refundHtml}
    </div>`;
}

// ── Polling: check for order status updates every 5s ─────────
function startOrderPolling() {
  // Don't start polling until first load is done
  const POLL_INTERVAL = 5000; // 5 seconds for near real-time
  let pollingActive = false;

  setInterval(async () => {
    // Prevent request stacking if previous poll hasn't completed
    if (pollingActive) return;
    
    // Only poll if orders page is visible (check accOrders or legacy dashPanel-orders)
    const ordersPage = document.getElementById('accOrders');
    const ordersPanel = document.getElementById('dashPanel-orders');
    if ((ordersPage && !ordersPage.classList.contains('active')) ||
        (!ordersPage && ordersPanel && !ordersPanel.classList.contains('active')) ||
        (!ordersPage && !ordersPanel)) return;

    pollingActive = true;
    try {
      const res  = await fetch(fsUrl('api/orders.php?action=history'));
      const data = await res.json();
      if (!data.success || !data.orders) return;

      let changedCount = 0;
      let lastChanged = '';

      data.orders.forEach(order => {
        const prevStatus = _prevStatuses.get(order.order_id);
        if (prevStatus && prevStatus !== order.status) {
          // Status changed! Update the card
          const card = document.getElementById('card-' + esc(order.order_id));
          if (card) {
            // Update data attribute
            card.dataset.status = order.status;
            // Update status badge
            const badge = card.querySelector('.dash-status-badge');
            const meta  = STATUS_META[order.status] || STATUS_META.pending;
            if (badge) {
              badge.textContent = meta.icon + ' ' + meta.label;
              badge.style.background = meta.bg;
              badge.style.color = meta.color;
            }
            // Update progress bar
            const progressEl = card.querySelector('.dash-progress-bar, .dash-progress-status-line');
            if (progressEl) {
              progressEl.outerHTML = buildProgressBar(order.status);
            }
            // Add highlight animation
            card.classList.remove('dash-status-flash');
            void card.offsetWidth; // force reflow
            card.classList.add('dash-status-flash');

            changedCount++;
            lastChanged = order.order_id;
          }
          // Update stored status
          _prevStatuses.set(order.order_id, order.status);
        } else if (!prevStatus) {
          // New order appeared
          _prevStatuses.set(order.order_id, order.status);
        }
      });

      // Show toast if status changed
      if (changedCount > 0) {
        const meta = STATUS_META[data.orders.find(o => o.order_id === lastChanged)?.status] || STATUS_META.pending;
        const msg = changedCount === 1
          ? `${meta.icon} Order ${lastChanged} → ${meta.label}`
          : `${meta.icon} ${changedCount} orders updated`;
        showToast(msg);
      }
    } catch (e) {
      // Silently fail on poll errors
    } finally {
      pollingActive = false;
    }
  }, POLL_INTERVAL);
}

// ── Cancel Order ──────────────────────────────────────────────
function confirmCancelOrder(orderId) {
  const backdrop = document.getElementById('cancelOrderBackdrop');
  const dialog   = document.getElementById('cancelOrderDialog');
  if (backdrop && dialog) {
    document.getElementById('cancelConfirmBtn').dataset.orderId = orderId;
    backdrop.classList.add('visible');
    dialog.classList.add('visible');
  }
}

function closeCancelDialog() {
  const b = document.getElementById('cancelOrderBackdrop');
  const d = document.getElementById('cancelOrderDialog');
  if (b) b.classList.remove('visible');
  if (d) d.classList.remove('visible');
}

async function doCancelOrder() {
  const btn     = document.getElementById('cancelConfirmBtn');
  const orderId = btn.dataset.orderId;
  const origTxt = btn.textContent;
  btn.textContent = 'Cancelling\u2026';
  btn.disabled    = true;

  try {
    const res  = await fetch(fsUrl('api/orders.php?action=cancel'), {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify({ order_id: orderId })
    });
    const data = await res.json();
    closeCancelDialog();

    if (data.success) { showToast('Order cancelled.'); loadOrders(); }
    else if (data.contact_required) showContactAlert();
    else showFsDialog('Cannot Cancel', data.message || 'Could not cancel order.');
  } catch (err) {
    closeCancelDialog();
    showFsDialog('Network Error', 'Network error. Please try again.');
  } finally {
    btn.textContent = origTxt;
    btn.disabled    = false;
  }
}

// ── Contact alert ─────────────────────────────────────────────
function showContactAlert() {
  const cfg      = window.FRESH_CONFIG || {};
  const phone    = cfg.supplier_phone    || '';
  const whatsapp = cfg.supplier_whatsapp || '';
  const toast    = document.createElement('div');
  toast.className = 'dash-contact-toast';
  toast.innerHTML = `
    <strong>Cancel window has closed.</strong><br>
    Contact us to make changes:
    <div style="display:flex;gap:10px;margin-top:10px;">
      <a href="https://wa.me/${whatsapp}" class="dash-contact-wa">WhatsApp</a>
      <a href="tel:+${phone}" class="dash-contact-call">Call</a>
    </div>`;
  document.body.appendChild(toast);
  setTimeout(() => toast.remove(), 8000);
}

// ══════════════════════════════════════════════════════════════
// PROFILE
// ══════════════════════════════════════════════════════════════

// Reveal the password box only when the email is being changed.
function pfEmailChanged() {
  const el = document.getElementById('pfEmail');
  const grp = document.getElementById('pfEmailPwGroup');
  if (!el || !grp) return;
  grp.style.display = el.value.trim().toLowerCase() !== (el.dataset.orig || '').toLowerCase() ? '' : 'none';
}

// Small helper: run a JSON request and always hand back an object with success/message.
async function acctPost(action, body) {
  try {
    const res = await fetch(fsUrl('api/user-features.php?action=' + action), {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
    });
    const data = await res.json().catch(() => ({}));
    if (data && typeof data.success === 'boolean') return data;
    return { success: false, message: res.status === 429 ? 'Too many attempts. Please wait a few minutes and try again.' : 'Something went wrong. Please try again.' };
  } catch (e) {
    return { success: false, message: 'Network error. Please try again.' };
  }
}

function setBusy(btnId, textId, spinId, busy, busyText, idleText) {
  const btn = document.getElementById(btnId), txt = document.getElementById(textId), sp = document.getElementById(spinId);
  if (btn) btn.disabled = busy;
  if (txt) txt.textContent = busy ? busyText : idleText;
  if (sp) sp.classList.toggle('active', busy);
}

async function saveProfile() {
  const name  = document.getElementById('pfName').value.trim();
  const emailEl = document.getElementById('pfEmail');
  const email = emailEl.value.trim();
  const phone = document.getElementById('pfPhone').value.trim();
  const pw    = (document.getElementById('pfEmailPw') || {}).value || '';

  if (!name) { showPMsg('Please enter your name.', 'error'); return; }
  if (!email) { showPMsg('Please enter your email.', 'error'); return; }
  if (phone.replace(/\D/g, '').length < 10) { showPMsg('Enter a valid 10-digit phone number.', 'error'); return; }

  setBusy('pfSaveBtn', 'pfSaveText', 'pfSpinner', true, 'Saving\u2026', 'Save Changes');
  const data = await acctPost('update_profile', { name, email, phone, current_password: pw });
  setBusy('pfSaveBtn', 'pfSaveText', 'pfSpinner', false, '', 'Save Changes');

  if (data.success) {
    emailEl.dataset.orig = data.email || email;
    document.getElementById('pfName').value = data.name || name;
    emailEl.value = data.email || email;
    document.getElementById('pfPhone').value = data.phone || phone;
    const pwBox = document.getElementById('pfEmailPw'); if (pwBox) pwBox.value = '';
    pfEmailChanged();
    const hello = document.querySelector('.acc-hello'); if (hello) hello.textContent = 'Hi, ' + (data.name || name);
    showPMsg('Profile updated successfully!', 'success');
  } else {
    if (data.need_password) { pfEmailChanged(); const b = document.getElementById('pfEmailPw'); if (b) b.focus(); }
    showPMsg(data.message || 'Could not update profile.', 'error');
  }
}

function showMsgIn(id, text, type, ms) {
  const el = document.getElementById(id);
  if (!el) return;
  el.textContent = text;
  el.className = 'profile-msg ' + (type === 'error' ? 'profile-msg-error' : 'profile-msg-success');
  el.style.display = 'block';
  clearTimeout(el._t);
  if (ms) el._t = setTimeout(() => { el.style.display = 'none'; }, ms);
}
function showPMsg(text, type) { showMsgIn('profileMsg', text, type, 4000); }

async function changePassword() {
  const cur = document.getElementById('pwCurrent').value;
  const nw  = document.getElementById('pwNew').value;
  if (!cur || !nw) { showMsgIn('pwMsg', 'Enter your current and new password.', 'error', 6000); return; }
  if (nw.length < 8) { showMsgIn('pwMsg', 'New password must be at least 8 characters.', 'error', 6000); return; }
  if (nw === cur) { showMsgIn('pwMsg', 'Choose a password different from your current one.', 'error', 6000); return; }
  setBusy('pwBtn', 'pwBtnText', 'pwSpinner', true, 'Updating\u2026', 'Update password');
  const data = await acctPost('change_password', { current: cur, new: nw });
  setBusy('pwBtn', 'pwBtnText', 'pwSpinner', false, '', 'Update password');
  if (data.success) {
    document.getElementById('pwCurrent').value = '';
    document.getElementById('pwNew').value = '';
    showMsgIn('pwMsg', data.message || 'Password changed.', 'success', 8000);
  } else {
    showMsgIn('pwMsg', data.message || 'Could not change the password.', 'error', 6000);
  }
}

function toggleDelete(open) {
  document.getElementById('delPanel').style.display = open ? 'block' : 'none';
  document.getElementById('delOpenBtn').style.display = open ? 'none' : '';
  const m = document.getElementById('delMsg'); if (m) m.style.display = 'none';
  const pw = document.getElementById('delPassword');
  if (pw) { pw.value = ''; if (open) pw.focus(); }
}

async function deleteAccount() {
  const pw = document.getElementById('delPassword').value;
  if (!pw) { showMsgIn('delMsg', 'Enter your password to confirm.', 'error', 6000); return; }
  setBusy('delBtn', 'delBtnText', 'delSpinner', true, 'Deleting\u2026', 'Delete forever');
  const data = await acctPost('delete_account', { password: pw });
  if (!data.success) {
    setBusy('delBtn', 'delBtnText', 'delSpinner', false, '', 'Delete forever');
    showMsgIn('delMsg', data.message || 'Could not delete the account.', 'error', 9000);
    return;
  }
  try { localStorage.removeItem('fs_last_order'); } catch (e) {}
  const box = document.querySelector('.acc-pages');
  if (box) box.innerHTML = '<div class="acc-deleted"><h1 class="acc-hello">Your account is deleted</h1>'
    + '<p>Your profile, saved addresses and reviews have been removed. Thank you for ordering with us.</p>'
    + '<a class="acc-login-btn" href="index.php">Back to the shop</a></div>';
  window.scrollTo({ top: 0 });
  history.replaceState(null, '', window.location.pathname);
}

// ══════════════════════════════════════════════════════════════
// SAVED ADDRESSES
// ══════════════════════════════════════════════════════════════

async function loadAddresses() {
  const container = document.getElementById('addressesContainer');
  if (!container) return;

  try {
    const res  = await fetch(fsUrl('api/user-features.php?action=list_addresses'));
    const data = await res.json();
    if (!data.success) throw new Error(data.message);
    ADDRESSES = data.addresses || [];
    renderAddresses();
  } catch (e) {
    container.innerHTML = '<div class="dash-empty"><p>Could not load addresses.</p></div>';
  }
}

function renderAddresses() {
  const container = document.getElementById('addressesContainer');
  if (!container) return;

  if (!ADDRESSES.length) {
    container.innerHTML = `
      <div class="dash-empty">
        <svg width="48" height="48" viewBox="0 0 24 24" fill="none"
             stroke="var(--text-muted)" stroke-width="1.3"
             stroke-linecap="round" stroke-linejoin="round">
          <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/>
          <circle cx="12" cy="10" r="3"/>
        </svg>
        <p>No saved addresses</p>
        <span>Save an address for faster checkout</span>
        <button class="dash-new-order-btn" style="margin-top:14px;border:none;font-family:inherit;"
                onclick="showAddressForm()">
          + Add Address
        </button>
      </div>`;
    return;
  }

  container.innerHTML = `
    <div class="panel-header">
      <span>${ADDRESSES.length} saved ${ADDRESSES.length === 1 ? 'address' : 'addresses'}</span>
      <button class="dash-new-order-btn" style="border:none;font-family:inherit;"
              onclick="showAddressForm()">+ Add</button>
    </div>
    <div id="addrList">
      ${ADDRESSES.map(a => addressCard(a)).join('')}
    </div>`;
}

function addressCard(addr) {
  const parts = [
    addr.full_name,
    addr.address_line1,
    addr.address_line2,
    addr.city ? (addr.city + (addr.state ? ', ' + addr.state : '') + (addr.pincode ? ' - ' + addr.pincode : '')) : '',
  ].filter(Boolean);
  const addrText = parts.join(', ');
  return `
    <div class="addr-card">
      <div class="addr-header">
        <span class="addr-badge${addr.is_default ? ' addr-badge-default' : ''}">
          ${esc(addr.label)}
          ${addr.is_default ? ' · Default' : ''}
        </span>
        <div style="display:flex;gap:6px;">
          <button class="addr-action-btn" onclick="showAddressForm(${addr.id})" title="Edit">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
              <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
            </svg>
          </button>
          <button class="addr-action-btn addr-del-btn" onclick="openDeleteAddrDialog(${addr.id})" title="Delete">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="3 6 5 6 21 6"/>
              <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
            </svg>
          </button>
        </div>
      </div>
      <div class="addr-body">${esc(addrText)}</div>
      ${addr.phone ? `<div class="addr-phone">${esc(addr.phone)}</div>` : ''}
    </div>`;
}

function showAddressForm(editId) {
  EDITING_ADDRESS_ID = editId || null;
  document.getElementById('addrFormTitle').textContent = editId ? 'Edit Address' : 'Add Address';
  document.getElementById('addrSaveTxt').textContent   = editId ? 'Update Address' : 'Save Address';
  document.getElementById('addrId').value              = editId || '';

  if (editId) {
    const addr = ADDRESSES.find(a => a.id == editId);
    if (addr) {
      document.getElementById('addrLabel').value     = addr.label || 'Home';
      document.getElementById('addrFullName').value  = addr.full_name || '';
      document.getElementById('addrLine1').value     = addr.address_line1 || '';
      document.getElementById('addrLine2').value     = addr.address_line2 || '';
      document.getElementById('addrCity').value      = addr.city || '';
      document.getElementById('addrState').value     = addr.state || '';
      document.getElementById('addrPincode').value   = addr.pincode || '';
      document.getElementById('addrPhone').value     = addr.phone || '';
      document.getElementById('addrDefault').checked = !!addr.is_default;
    }
  } else {
    document.getElementById('addrLabel').value     = 'Home';
    document.getElementById('addrFullName').value  = '';
    document.getElementById('addrLine1').value     = '';
    document.getElementById('addrLine2').value     = '';
    document.getElementById('addrCity').value      = 'Guntakal';   // the only town we deliver to
    document.getElementById('addrState').value     = 'Andhra Pradesh';
    document.getElementById('addrPincode').value   = '';
    document.getElementById('addrPhone').value     = '';
    document.getElementById('addrDefault').checked = false;
  }

  document.getElementById('addrForm').classList.add('visible');
  const formEl = document.getElementById('addrForm');
  if (formEl) formEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function hideAddressForm() {
  document.getElementById('addrForm').classList.remove('visible');
  EDITING_ADDRESS_ID = null;
}

async function saveAddress() {
  const editId     = document.getElementById('addrId').value;
  const label      = document.getElementById('addrLabel').value;
  const full_name  = document.getElementById('addrFullName').value.trim();
  const address_line1 = document.getElementById('addrLine1').value.trim();
  const address_line2 = document.getElementById('addrLine2').value.trim();
  const city       = document.getElementById('addrCity').value.trim();
  const state      = document.getElementById('addrState').value;
  const pincode    = document.getElementById('addrPincode').value.trim();
  const phone      = document.getElementById('addrPhone').value.trim();
  const isDefault  = document.getElementById('addrDefault').checked;

  if (!full_name) { showFsDialog('Missing Name', 'Please enter the recipient full name.'); return; }
  if (!address_line1) { showFsDialog('Missing Address', 'Please enter address line 1.'); return; }
  if (!city) { showFsDialog('Missing City', 'Please enter the city.'); return; }
  if (!state) { showFsDialog('Missing State', 'Please select a state.'); return; }
  if (!/^\d{6}$/.test(pincode)) { showFsDialog('Invalid Pincode', 'Please enter a valid 6-digit pincode.'); return; }

  const btn     = document.getElementById('addrSaveBtn');
  const btnText = document.getElementById('addrSaveTxt');
  const spinner = document.getElementById('addrSpinner');
  btn.disabled = true; btnText.textContent = 'Saving\u2026'; spinner.classList.add('active');

  try {
    const action = editId ? 'update_address' : 'save_address';
    const body   = { label, full_name, address_line1, address_line2, city, state, pincode, phone, is_default: isDefault };
    if (editId) body.id = parseInt(editId);

    const res  = await fetch(fsUrl('api/user-features.php?action=' + action), {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
    });
    const data = await res.json();
    if (data.success) {
      hideAddressForm();
      showToast(editId ? 'Address updated!' : 'Address saved!');
      loadAddresses();
    } else {
      showFsDialog('Save Failed', data.message || 'Failed to save address.');
    }
  } catch(e) { showFsDialog('Network Error', 'Network error.'); }
  finally { btn.disabled = false; btnText.textContent = editId ? 'Update Address' : 'Save Address'; spinner.classList.remove('active'); }
}

let DELETING_ADDR_ID = null;

function openDeleteAddrDialog(id) {
  DELETING_ADDR_ID = id;
  document.getElementById('deleteAddrBackdrop').classList.add('visible');
  document.getElementById('deleteAddrDialog').classList.add('visible');
}

function closeDeleteAddrDialog() {
  document.getElementById('deleteAddrBackdrop').classList.remove('visible');
  document.getElementById('deleteAddrDialog').classList.remove('visible');
  DELETING_ADDR_ID = null;
}

async function doDeleteAddress() {
  const id = DELETING_ADDR_ID;
  if (!id) return;
  const btn = document.getElementById('deleteAddrConfirmBtn');
  const origTxt = btn.textContent;
  btn.textContent = 'Deleting…';
  btn.disabled = true;
  try {
    const res  = await fetch(fsUrl('api/user-features.php?action=delete_address'), {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id })
    });
    const data = await res.json();
    closeDeleteAddrDialog();
    if (data.success) { showToast('Address deleted.'); loadAddresses(); }
    else showFsDialog('Delete Failed', data.message || 'Failed.');
  } catch(e) { showFsDialog('Network Error', 'Network error.'); closeDeleteAddrDialog(); }
  finally { btn.textContent = origTxt; btn.disabled = false; }
}

// ── Reorder ─────────────────────────────────────────────────────
// ── Rating ─────────────────────────────────────────────────────
let _selectedRating = 0;
const _orderRatings = {};   // order id -> { rating, note } already given

function openRateDialog(orderId) {
  _selectedRating = 0;
  document.getElementById('rateOrderId').value = orderId;
  document.getElementById('rateDialogOrderId').textContent = 'Order: ' + orderId;
  document.getElementById('rateReview').value = '';
  document.getElementById('rateLabel').textContent = 'Tap a star to rate';
  
  // Reset stars
  document.querySelectorAll('.rate-star').forEach(s => {
    s.style.color = 'var(--fs-ink-3)';
    s.style.transform = 'scale(1)';
  });
  
  const given = _orderRatings[orderId];   // rated before: show it, ready to change
  if (given) {
    document.getElementById('rateReview').value = given.note;
    setRating(given.rating);
  }

  document.getElementById('rateDialogBackdrop').classList.add('visible');
  document.getElementById('rateDialog').classList.add('visible');
}

function closeRateDialog() {
  document.getElementById('rateDialogBackdrop').classList.remove('visible');
  document.getElementById('rateDialog').classList.remove('visible');
}

function hoverStar(star) {
  document.querySelectorAll('.rate-star').forEach(s => {
    const val = parseInt(s.dataset.star);
    s.style.color = val <= star ? 'var(--fs-yellow)' : 'var(--fs-ink-3)';
    s.style.transform = val <= star ? 'scale(1.1)' : 'scale(1)';
  });
}

function unhoverStar() {
  // Restore to selected rating or reset
  if (_selectedRating > 0) {
    setRating(_selectedRating);
  } else {
    document.querySelectorAll('.rate-star').forEach(s => {
      s.style.color = 'var(--fs-ink-3)';
      s.style.transform = 'scale(1)';
    });
  }
}

function setRating(star) {
  _selectedRating = star;
  const labels = ['', 'Poor ', 'Fair ', 'Good ', 'Great ', 'Excellent '];
  document.getElementById('rateLabel').textContent = labels[star] || 'Rated ' + star + ' stars';
  
  document.querySelectorAll('.rate-star').forEach(s => {
    const val = parseInt(s.dataset.star);
    if (val <= star) {
      s.style.color = 'var(--fs-yellow)';
      s.style.transform = 'scale(1.15)';
    } else {
      s.style.color = 'var(--fs-ink-3)';
      s.style.transform = 'scale(1)';
    }
  });
}

async function submitRating() {
  const orderId = document.getElementById('rateOrderId').value;
  const rating = _selectedRating;
  const review = document.getElementById('rateReview').value.trim();
  
  if (!orderId || rating < 1) {
    showFsDialog('Select Rating', 'Please tap a star to rate your delivery.');
    return;
  }
  
  const btn = document.getElementById('rateSubmitBtn');
  const txt = document.getElementById('rateSubmitText');
  const spn = document.getElementById('rateSubmitSpinner');
  btn.disabled = true;
  txt.textContent = 'Submitting…';
  spn.style.display = 'inline-block';
  
  try {
    const res = await fetch(fsUrl('api/user-features.php?action=rate_order'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        order_id: orderId,
        rating: rating,
        review: review || ''
      })
    });
    const data = await res.json();
    
    if (data.success) {
      closeRateDialog();
      showToast('Thanks for rating! Your feedback helps us improve.');
      _orderRatings[orderId] = { rating: rating, note: review };
      const btnLabel = document.querySelector('#card-' + CSS.escape(orderId) + ' button[onclick^="openRateDialog"]');
      if (btnLabel) btnLabel.innerHTML = '<span>Your rating</span> ' + '★'.repeat(rating);
    } else {
      showFsDialog('Rating Failed', data.message || 'Could not submit rating.');
    }
  } catch (e) {
    showFsDialog('Network Error', 'Network error. Please try again.');
  } finally {
    btn.disabled = false;
    txt.textContent = 'Submit Rating';
    spn.style.display = 'none';
  }
}

window.reorderOrder = async function(orderId) {
  try {
    const res = await fetch(fsUrl('api/orders.php?action=history'));
    const data = await res.json();
    if (!data.success || !data.orders) {
      showFsDialog('Reorder Failed', 'Could not fetch order details.');
      return;
    }
    const order = data.orders.find(o => o.order_id === orderId);
    if (!order || !Array.isArray(order.items)) {
      showFsDialog('Reorder Failed', 'Order items not found.');
      return;
    }
    
    // Add each item from the order to cart using the existing Cart API
    const limited = [];
    order.items.forEach(item => {
      const vegId = item.id || item.veg_id;
      if (!vegId) return;
      const unit = item.unit || 'Kg';
      let want = (parseFloat(Cart.qty(vegId)) || 0) + (parseFloat(item.qty) || 1);
      if (unit === 'Kg' && want > 1) want = Math.round(want);   // above 1 kg the shop sells whole kilos only
      Cart.set(vegId, item.name || 'Item', '', want, parseFloat(item.price) || 0, unit);
      if (Cart.qty(vegId) < want) limited.push(item.name || 'Item');
    });
    showToast('Items added to cart!');
    
    // Show notification with option to go to cart
    setTimeout(() => {
      const note = limited.length ? ' ' + limited.join(', ') + (limited.length > 1 ? ' are' : ' is') + ' at the most one order can take.' : '';
      showFsDialog('Items Added', 'Items from this order have been added to your cart.' + note, function() {
        window.location.href = 'cart.php';
      }, 'confirm');
    }, 500);
  } catch (e) {
    showFsDialog('Reorder Failed', 'Network error. Please try again.');
  }
};

// ── Toast ─────────────────────────────────────────────────────
function showToast(msg) {
  const t = document.getElementById('appToast');
  if (!t) return;
  t.textContent = msg;
  t.classList.add('show');
  setTimeout(() => t.classList.remove('show'), 2500);
}

document.addEventListener('keydown', e => {
  if (e.key === 'Escape') { closeCancelDialog(); closeDeleteAddrDialog(); hideAddressForm(); }
});