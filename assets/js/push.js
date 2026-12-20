/**
 * FreshSupply - push.js
 * Order updates, offers and announcements as notifications.
 *  - a small card asks once (after the page has settled, never on first sight of an unsupported browser)
 *  - Account has a switch to turn them on or off
 *  - while the shop is open on screen a short chime plays and a toast shows, instead of a system notification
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
        return post('subscribe', s.toJSON()).then(function (d) { try { localStorage.setItem(KEY_SYNC, String(Date.now())); } catch (e) {} return { ok: !!d.success, why: d.success ? '' : 'server' }; });
      });
    }).catch(function () { return { ok: false, why: 'server' }; });
  }
  function disable() {
    return current().then(function (s) {
      if (!s) return true;
      var ep = s.endpoint;
      return s.unsubscribe().then(function () { return post('unsubscribe', { endpoint: ep }); }).then(function () { return true; });
    }).catch(function () { return false; });
  }
  function isOn() { return Notification.permission === 'granted' ? current().then(function (s) { return !!s; }) : Promise.resolve(false); }

  function toast(m) { if (typeof window.showToast === 'function') window.showToast(m); }
  function sayWhy(why) {
    if (why === 'blocked') toast('Notifications are blocked. Allow them in your browser settings for this site.');
    else if (why === 'server') toast('Could not turn notifications on. Please try again.');
  }

  // Keep the server's copy fresh once a day (links the device to the customer after sign-in)
  function sync() {
    if (Notification.permission !== 'granted') return;
    var last = 0, who = ''; try { last = Number(localStorage.getItem(KEY_SYNC) || 0); who = localStorage.getItem('fs_push_user') || ''; } catch (e) {}
    var now = String(window.FS_PUSH_USER || 0);
    // a different person signed in since the last sync: link at once, not tomorrow
    var p = location.pathname.replace(/^.*\//, '');
    var always = ['my-account.php', 'order-success.php', 'track-order.php', 'public-dashboard.php'].indexOf(p) >= 0;
    if (!always && Date.now() - last < 30 * 60000 && who === now) return;
    try { localStorage.setItem('fs_push_user', now); } catch (e) {}
    current().then(function (s) { if (s) post('subscribe', s.toJSON()).then(function () { try { localStorage.setItem(KEY_SYNC, String(Date.now())); } catch (e) {} }); });
  }

  // ── the asking card ──
  function wantPrompt() {
    if (Notification.permission !== 'default') return false;
    var p = location.pathname.replace(/^.*\//, '');
    if (['', 'index.php', 'public-dashboard.php', 'order-success.php'].indexOf(p) < 0) return false;
    try { if (Date.now() - Number(localStorage.getItem(KEY_DISMISS) || 0) < 14 * DAY) return false; } catch (e) {}
    return true;
  }
  function showCard() {
    var card = document.getElementById('fsPushCard');
    if (!card || !wantPrompt()) return;
    card.hidden = false;
    requestAnimationFrame(function () { card.classList.add('show'); });
    function close(remember) { card.classList.remove('show'); setTimeout(function () { card.hidden = true; }, 300); if (remember) { try { localStorage.setItem(KEY_DISMISS, String(Date.now())); } catch (e) {} } }
    card.querySelector('[data-push-yes]').addEventListener('click', function () { close(false); enable().then(function (r) { if (r.ok) { toast('Notifications are on.'); paint(); } else { if (r.why !== 'dismissed') sayWhy(r.why); try { localStorage.setItem(KEY_DISMISS, String(Date.now())); } catch (e) {} } }); });
    card.querySelector('[data-push-no]').addEventListener('click', function () { close(true); });
  }

  // ── the switch in Account ──
  function paint() {
    isOn().then(function (on) {
      document.querySelectorAll('[data-push-test]').forEach(function (b) { b.hidden = !on; });
      document.querySelectorAll('[data-push-toggle]').forEach(function (b) {
        b.setAttribute('aria-pressed', String(on));
        var t = b.querySelector('[data-push-state]'); if (t) t.textContent = Notification.permission === 'denied' ? 'Blocked in browser settings' : (on ? 'On' : 'Off');
      });
    });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-push-toggle]') : null;
    if (!b) return;
    b.disabled = true;
    isOn().then(function (on) { return on ? disable().then(function () { toast('Notifications are off.'); }) : enable().then(function (r) { if (r.ok) toast('Notifications are on.'); else sayWhy(r.why); }); })
      .then(function () { b.disabled = false; paint(); });
  });

  // ── "Send a test notification": one message to this phone, shown as a real notification even with the shop open ──
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-push-test]') : null;
    if (!b) return;
    b.disabled = true;
    current().then(function (s) {
      if (!s) { toast('Notifications are off on this phone. Turn them on first.'); return; }
      return post('test', { endpoint: s.endpoint }).then(function (d) {
        if (!d.success) { toast(d.message || 'The test could not be sent.'); return; }
        toast(d.signed_in ? 'Test sent. Lock your phone or switch apps: it appears in a few seconds, and the sound is your phone\'s own. Order updates will reach this phone.'
                          : 'Test sent. But you are not signed in, so order updates cannot reach this phone. Please log in first.');
      });
    }).catch(function () { toast('The test could not be sent. Check your connection.'); }).then(function () { b.disabled = false; });
  });

  // ── a message arrives while the shop is open: chime + toast ──
  navigator.serviceWorker.addEventListener('message', function (e) {
    var m = e.data; if (!m || m.type !== 'fs-push') return;
    try { var a = new Audio(base('assets/audio/chime.wav')); a.volume = 0.7; a.play().catch(function () {}); } catch (x) {}
    if (m.data) toast((m.data.title ? m.data.title + ': ' : '') + (m.data.body || ''));
    if (m.data && m.data.kind === 'order' && typeof window.loadOrders === 'function') { try { window.loadOrders(); } catch (x) {} }
  });

  document.addEventListener('DOMContentLoaded', function () { paint(); sync(); setTimeout(showCard, 5000); });
  window.fsPush = { enable: enable, disable: disable, isOn: isOn };
})();
