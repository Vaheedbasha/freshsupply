/**
 * FreshSupply - push.js
 * Order updates, offers and announcements as notifications.
 *  - a small card asks once (after the page has settled, never on first sight of an unsupported browser)
 *  - once the phone has allowed them they are on: Account only offers "Allow", never an on/off switch
 *  - the notification always shows as a system banner, with the phone's own sound, even while the shop is open
 * The tone of a notification when the app is closed is the phone's own: a web page cannot choose it.
 */
(function () {
  'use strict';
  var KEY_DISMISS = 'fs_push_dismissed', KEY_SYNC = 'fs_push_synced', DAY = 86400000;
  var supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && window.isSecureContext;
  var isIos = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var standalone = window.matchMedia && matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  if (isIos && !standalone) supported = false;   // iPhone only allows notifications for an installed app
  if (!supported) { document.querySelectorAll('[data-push-row]').forEach(function (e) { e.hidden = true; }); return; }

  function base(p) { return (window.fsUrl ? window.fsUrl(p) : p); }
  function toKey(b64) { var s = (b64 + '='.repeat((4 - b64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/'); var raw = atob(s), a = new Uint8Array(raw.length); for (var i = 0; i < raw.length; i++) a[i] = raw.charCodeAt(i); return a; }
  function post(action, body) {
    var f = window.fsFetch || window.fetch;
    return f(base('api/push.php?action=' + action), { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).then(function (r) { return r.json(); });
  }
  function reg() { return navigator.serviceWorker.ready; }
  // a guest following one order: the phone is tied to that order number, there is no account to tie it to
  var following = null, linked = false;
  function details(s) { var b = s.toJSON(); if (following) b.order = following; return b; }
  function current() { return reg().then(function (r) { return r.pushManager.getSubscription(); }); }

  function enable() {
    if (Notification.permission === 'denied') return Promise.resolve({ ok: false, why: 'blocked' });
    return Notification.requestPermission().then(function (perm) {
      if (perm !== 'granted') return { ok: false, why: perm === 'denied' ? 'blocked' : 'dismissed' };
      return fetch(base('api/push.php?action=key')).then(function (r) { return r.json(); }).then(function (k) {
        if (!k.success) return { ok: false, why: 'server' };
        return reg().then(function (r) {
          return r.pushManager.getSubscription().then(function (s) { return s || r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: toKey(k.key) }); });
        });
      }).then(function (s) {
        if (!s || !s.endpoint) return { ok: false, why: 'server' };
        return post('subscribe', details(s)).then(function (d) { if (d.following) linked = true; try { localStorage.setItem(KEY_SYNC, String(Date.now())); } catch (e) {} return { ok: !!d.success, why: d.success ? '' : 'server' }; });
      });
    }).catch(function () { return { ok: false, why: 'server' }; });
  }
  function isOn() { return Notification.permission === 'granted' ? current().then(function (s) { return !!s; }) : Promise.resolve(false); }

  function toast(m) { if (typeof window.showToast === 'function') window.showToast(m); }
  function sayWhy(why) {
    if (why === 'blocked') toast('Notifications are blocked. Allow them in your browser settings for this site.');
    else if (why === 'server') toast('Could not turn notifications on. Please try again.');
  }

  // Allowed means on: there is no second switch. A signed-in customer's phone is signed up by itself,
  // and the server's copy is kept fresh (this also links the phone to the customer after sign-in).
  function sync() {
    if (Notification.permission !== 'granted') return;
    var who = String(window.FS_PUSH_USER || 0), last = 0, was = '';
    try { last = Number(localStorage.getItem(KEY_SYNC) || 0); was = localStorage.getItem('fs_push_user') || ''; } catch (e) {}
    current().then(function (s) {
      if (!s) { if (who !== '0') enable().then(paint); return; }
      // a different person signed in since the last sync: link at once, not tomorrow
      var p = location.pathname.replace(/^.*\//, '');
      var always = ['my-account.php', 'order-success.php', 'track-order.php', 'public-dashboard.php'].indexOf(p) >= 0;
      if (!always && Date.now() - last < 30 * 60000 && was === who) return;
      try { localStorage.setItem('fs_push_user', who); } catch (e) {}
      post('subscribe', details(s)).then(function () { try { localStorage.setItem(KEY_SYNC, String(Date.now())); } catch (e) {} });
    }).catch(function () {});
  }

  // ── the asking card ──
  function wantPrompt(anyPage) {
    if (Notification.permission !== 'default') return false;
    var p = location.pathname.replace(/^.*\//, '');
    if (!anyPage && ['', 'index.php', 'public-dashboard.php', 'order-success.php'].indexOf(p) < 0) return false;
    try { if (Date.now() - Number(localStorage.getItem(KEY_DISMISS) || 0) < 14 * DAY) return false; } catch (e) {}
    return true;
  }
  function showCard(anyPage) {
    var card = document.getElementById('fsPushCard');
    if (!card || !card.hidden || !wantPrompt(anyPage)) return;
    card.hidden = false;
    requestAnimationFrame(function () { card.classList.add('show'); });
    function close(remember) { card.classList.remove('show'); setTimeout(function () { card.hidden = true; }, 300); if (remember) { try { localStorage.setItem(KEY_DISMISS, String(Date.now())); } catch (e) {} } }
    card.querySelector('[data-push-yes]').onclick = function () { close(false); enable().then(function (r) { if (r.ok) { toast('Notifications are on.'); paint(); } else { if (r.why !== 'dismissed') sayWhy(r.why); try { localStorage.setItem(KEY_DISMISS, String(Date.now())); } catch (e) {} } }); };
    card.querySelector('[data-push-no]').onclick = function () { close(true); };
  }

  // ── in Account: "Allow notifications" until the phone allows them, then nothing to switch ──
  function paint() {
    var perm = Notification.permission;
    isOn().then(function (on) {
      document.querySelectorAll('[data-push-test]').forEach(function (b) { b.hidden = !on; });
      document.querySelectorAll('[data-push-allow]').forEach(function (b) { b.hidden = perm !== 'default'; });
      document.querySelectorAll('[data-push-blocked]').forEach(function (b) { b.hidden = perm !== 'denied'; });
      document.querySelectorAll('[data-push-row]').forEach(function (r) { r.hidden = perm === 'granted' && !on; });
      // the guest's box: a button until this phone follows the order, then one line saying so
      var box = document.getElementById('fsFollow');
      if (!box) return;
      box.hidden = perm === 'denied';
      box.querySelector('[data-follow-ask]').hidden = linked;
      box.querySelector('[data-push-allow]').hidden = linked;
      box.querySelector('[data-follow-on]').hidden = !linked;
    });
  }

  function follow(order, before) {
    if (Number(window.FS_PUSH_USER || 0) || !before || !order || !order.id || !order.phone) return;
    following = { id: String(order.id), phone: String(order.phone) };
    linked = false;
    var old = document.getElementById('fsFollow');
    if (old) old.remove();
    var box = document.createElement('div');
    box.id = 'fsFollow';
    box.className = 'fs-follow';
    box.hidden = true;
    box.innerHTML = '<span data-follow-ask>Get updates about this order, and offers, as notifications on this phone.</span>' +
      '<button type="button" data-push-allow>Turn on</button>' +
      '<span data-follow-on hidden>This phone will be told when your order moves.</span>';
    before.parentNode.insertBefore(box, before);
    if (Notification.permission === 'granted') enable().then(paint); else paint();
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-push-allow]') : null;
    if (!b) return;
    b.disabled = true;
    enable().then(function (r) { if (r.ok) toast('Notifications are on.'); else if (r.why !== 'dismissed') sayWhy(r.why); b.disabled = false; paint(); });
  });

  // ── "Send a test notification": one message to this phone, shown as a real notification even with the shop open ──
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-push-test]') : null;
    if (!b) return;
    b.disabled = true;
    current().then(function (s) {
      if (!s) { toast('Notifications are off on this phone. Allow them first.'); return; }
      return post('test', { endpoint: s.endpoint }).then(function (d) {
        if (!d.success) {
          toast(d.message || 'The test could not be sent.');
          if (d.renew) return s.unsubscribe().then(enable).then(paint);   // a registration that stopped working is replaced
          return;
        }
        toast(d.signed_in ? 'Test sent. A banner appears in a few seconds with your phone\'s own sound. Order updates will reach this phone.'
                          : 'Test sent. But you are not signed in, so order updates cannot reach this phone. Please log in first.');
      });
    }).catch(function () { toast('The test could not be sent. Check your connection.'); }).then(function () { b.disabled = false; });
  });

  // ── a message arrives while the shop is open: refresh My Orders ──
  navigator.serviceWorker.addEventListener('message', function (e) {
    var m = e.data; if (!m || m.type !== 'fs-push') return;
    if (e.ports && e.ports[0]) e.ports[0].postMessage(false);   // a staff alert: a shop page leaves the sound to the phone
    // the system banner and sound come from the notification itself; the open page only refreshes its orders
    if (m.data && m.data.kind === 'order' && typeof window.loadOrders === 'function') { try { window.loadOrders(); } catch (x) {} }
  });

  document.addEventListener('DOMContentLoaded', function () {
    var mark = document.querySelector('[data-follow-order]');   // Track Order, for a guest
    if (mark) { try { follow(JSON.parse(mark.getAttribute('data-follow-order')), mark); } catch (e) {} }
    paint(); sync(); setTimeout(showCard, 5000);
  });
  // ask() is for the moment an order has just been placed, the best time to offer updates about it
  window.fsPush = { enable: enable, isOn: isOn, follow: follow, ask: function () { if (window.FS_PUSH_USER) setTimeout(function () { showCard(true); }, 1500); } };
})();
