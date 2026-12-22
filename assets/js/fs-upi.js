/**
 * Paying by any UPI app: the button that opens it, copying the UPI ID, and "I have paid".
 * The site cannot see the bank, so "I have paid" only tells the shop to check.
 */
(function () {
  const h = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const DONE = 'You told us you paid. We will check it before delivery.';
  const rupees = n => '\u20B9' + (Math.round(Number(n) * 100) % 100 ? Number(n).toFixed(2) : String(Math.round(Number(n))));

  window.fsUpiBox = function (u, phone) {
    if (!u || String(u.link).indexOf('upi://pay?') !== 0) return '';
    if (u.claimed) return '<div class="upi-box"><p class="upi-done">' + DONE + '</p></div>';
    return '<div class="upi-box" data-order="' + h(u.order_id) + '" data-phone="' + h(phone || '') + '">' +
      '<a class="upi-pay" href="' + h(u.link) + '"><span>Pay by any UPI app</span> <strong>' + rupees(u.amount) + '</strong></a>' +
      '<p class="upi-id"><span>UPI ID</span> <b>' + h(u.upi_id) + '</b> <button type="button" data-upi-copy="' + h(u.upi_id) + '">Copy</button></p>' +
      '<p class="upi-hint">Button not opening? Pay to this UPI ID from your UPI app.</p>' +
      '<button type="button" class="upi-told" data-upi-told>I have paid</button>' +
      '<div class="upi-confirm" hidden><input type="text" class="form-control" maxlength="35" autocomplete="off" placeholder="UPI transaction ID (optional)" aria-label="UPI transaction ID">' +
      '<button type="button" data-upi-send>Send</button></div>' +
      '<p class="upi-msg" role="status"></p></div>';
  };

  document.addEventListener('click', async function (e) {
    const t = e.target.closest('[data-upi-copy], [data-upi-told], [data-upi-send]');
    if (!t) return;
    const box = t.closest('.upi-box'), msg = box.querySelector('.upi-msg');
    if (t.hasAttribute('data-upi-copy')) {
      try { await navigator.clipboard.writeText(t.getAttribute('data-upi-copy')); t.textContent = 'Copied'; }
      catch (x) { msg.textContent = 'Press and hold the UPI ID to copy it.'; }
    } else if (t.hasAttribute('data-upi-told')) {
      t.hidden = true;
      box.querySelector('.upi-confirm').hidden = false;
    } else {
      t.disabled = true;
      msg.textContent = '';
      try {
        const res = await fetch(window.fsUrl ? fsUrl('api/upi-paid.php') : 'api/upi-paid.php', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ order_id: box.dataset.order, phone: box.dataset.phone, ref: box.querySelector('.upi-confirm input').value.trim() }),
        });
        const data = await res.json();
        if (data.success) { box.innerHTML = '<p class="upi-done">' + DONE + '</p>'; return; }
        msg.textContent = data.message || 'Could not save that. Please try again.';
      } catch (x) { msg.textContent = 'Network problem. Try again.'; }
      t.disabled = false;
    }
  });

  // Pages drawn on the server leave the order in data-upi; fill the box in
  const fill = () => document.querySelectorAll('[data-upi]').forEach(el => {
    try { el.innerHTML = window.fsUpiBox(JSON.parse(el.getAttribute('data-upi')), el.getAttribute('data-phone')); } catch (x) {}
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fill); else fill();
})();
