/**
 * FreshSupply admin - admin-push.js
 * Alerts for the people who run the shop: new orders for whoever handles orders, stops for delivery people.
 *  - once the phone has allowed notifications the alerts are on; there is no separate switch
 *  - while an admin page is open, it plays its own tone (different for orders and deliveries) instead of the phone's
 *  - with the app closed, the sound is the phone's own: a web page cannot choose it
 */
(function () {
  'use strict';
  var me = window.FS_STAFF || {};
  var page = location.pathname.replace(/^.*\//, '') || 'index.php';

  // ── Fresh content without reloading (a reload would silence the tone until the next tap) ──
  function busy() { return !!document.querySelector('.sidebar-drawer.open, .ui-dialog-back, .home-queue .is-busy, .rt-pay.open'); }
  function refresh() {
    if (['index.php', 'delivery.php'].indexOf(page) < 0 || busy()) return;
    fetch(location.href, { cache: 'no-store' }).then(function (r) {
      if (r.redirected) { location.reload(); return null; }   // signed out in the meantime
      return r.ok ? r.text() : null;
    }).then(function (html) {
      if (!html || busy()) return;
      var doc = new DOMParser().parseFromString(html, 'text/html');
      var fresh = doc.querySelector('.app-content'), here = document.querySelector('.app-content');
      if (fresh && here) here.innerHTML = fresh.innerHTML;
      ['sidebarPendingBadge', 'navPendingBadge'].forEach(function (id) {
        var a = doc.getElementById(id), b = document.getElementById(id);
        if (a && b) { b.textContent = a.textContent; b.className = a.className; }
      });
    }).catch(function () {});
  }
  window.fsStaffRefresh = refresh;

  var supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && window.isSecureContext;
  var isIos = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var installed = window.matchMedia && matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  if (!me.kind) return;
  // The admin has a registration of its own (scope /admin/), so its alerts belong to the admin app
  // and are kept apart from the shop's on the same phone.
  var worker = !supported ? null : navigator.serviceWorker.register('../service-worker.js', { scope: './' }).then(function (reg) {
    if (reg.active) return reg;
    return new Promise(function (done) {
      var w = reg.installing || reg.waiting;
      w.addEventListener('statechange', function () { if (w.state === 'activated') done(reg); });
    });
  });
  if (worker) worker.catch(function () {});

  // ── The two tones ──
  var ctx = null;
  function unlock() {
    try {
      if (!ctx) ctx = new (window.AudioContext || window.webkitAudioContext)();
      if (ctx.state === 'suspended') ctx.resume();
    } catch (e) {}
  }
  document.addEventListener('pointerdown', unlock, { passive: true });
  document.addEventListener('keydown', unlock, { passive: true });
  // [pitch, start, length] in seconds. Orders: a two-note chime, twice. Deliveries: three rising beeps, twice.
  var TONES = {
    'staff-order': { wave: 'sine', level: 0.35, notes: [[988, 0, 0.18], [784, 0.2, 0.3], [988, 0.65, 0.18], [784, 0.85, 0.35]] },
    'staff-delivery': { wave: 'square', level: 0.14, notes: [[523, 0, 0.11], [659, 0.15, 0.11], [784, 0.3, 0.14], [523, 0.62, 0.11], [659, 0.77, 0.11], [784, 0.92, 0.28]] }
  };
  function play(kind) {
    var t = TONES[kind];
    if (!t || !ctx || ctx.state !== 'running') return false;
    t.notes.forEach(function (n) {
      var o = ctx.createOscillator(), g = ctx.createGain(), at = ctx.currentTime + 0.02 + n[1];
      o.type = t.wave; o.frequency.value = n[0];
      g.gain.setValueAtTime(0.0001, at);
      g.gain.exponentialRampToValueAtTime(t.level, at + 0.015);
      g.gain.exponentialRampToValueAtTime(0.0001, at + n[2]);
      o.connect(g); g.connect(ctx.destination); o.start(at); o.stop(at + n[2] + 0.02);
    });
    return true;
  }
  var myTone = me.kind === 'delivery' ? 'staff-delivery' : 'staff-order';

  function toast(m, tone) { if (window.adminToast) window.adminToast(m, tone); }

  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('[data-staff-tone]')) { unlock(); setTimeout(function () { play(myTone); }, 60); }
  });

  if (!supported) {
    if (isIos && !installed) showBar('To get alerts on an iPhone, first add this page to the Home Screen, then open it from there.', false);
    return;
  }

  // ── An alert arrives while a page is open ──
  navigator.serviceWorker.addEventListener('message', function (e) {
    var m = e.data;
    if (!m || m.type !== 'fs-push' || !m.data || String(m.data.kind).indexOf('staff-') !== 0) return;
    var heard = document.visibilityState === 'visible' && play(m.data.kind);
    if (e.ports && e.ports[0]) e.ports[0].postMessage(heard);   // so the phone's own sound is not added on top
    toast(m.data.title || 'New alert');
    refresh();
  });
  if (navigator.serviceWorker.startMessages) navigator.serviceWorker.startMessages();
  document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });

  // ── Signing this phone up ──
  function toKey(b64) { var s = (b64 + '='.repeat((4 - b64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/'); var raw = atob(s), a = new Uint8Array(raw.length); for (var i = 0; i < raw.length; i++) a[i] = raw.charCodeAt(i); return a; }
  function post(action, body) {
    return fetch('../api/push.php?action=' + action, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).then(function (r) { return r.json(); });
  }
  function current() { return worker.then(function (r) { return r.pushManager.getSubscription(); }); }
  function subscription() {
    return worker.then(function (reg) {
      return reg.pushManager.getSubscription().then(function (s) {
        return s || fetch('../api/push.php?action=key').then(function (r) { return r.json(); }).then(function (k) {
          return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: toKey(k.key) });
        });
      });
    });
  }
  function link() {
    return subscription().then(function (s) {
      var body = s.toJSON(); body.staff = true;
      return post('subscribe', body);
    }).then(function (d) {
      if (d.success) { try { localStorage.setItem('fs_staff_sync', me.id + ':' + Date.now()); } catch (e) {} dropShopLink(); }
      return !!d.success;
    }).catch(function () { return false; });
  }
  // Phones signed up before the admin had its own registration used the shop's: stop staff alerts there,
  // or every alert would arrive twice.
  function dropShopLink() {
    try { if (localStorage.getItem('fs_staff_moved')) return; } catch (e) { return; }
    var shop = new URL('../', location.href).href;
    navigator.serviceWorker.getRegistration(shop).then(function (r) {
      return r && r.scope === shop ? r.pushManager.getSubscription() : null;
    }).then(function (s) { return s ? post('staff_off', { endpoint: s.endpoint }) : { success: true }; })
      .then(function (d) { if (d.success) localStorage.setItem('fs_staff_moved', '1'); })
      .catch(function () {});
  }
  function sync() {
    if (Notification.permission !== 'granted') return;
    var last = []; try { last = String(localStorage.getItem('fs_staff_sync') || '').split(':'); } catch (e) {}
    current().then(function (s) {
      if (!s || last[0] !== String(me.id) || Date.now() - Number(last[1] || 0) > 30 * 60000) link();
    }).catch(function () {});
  }

  // ── The bar that asks ──
  function showBar(text, canTurnOn) {
    var bar = document.getElementById('staffAlertBar');
    if (!bar) return;
    try { if (Date.now() - Number(localStorage.getItem('fs_staff_later') || 0) < 86400000) return; } catch (e) {}
    document.getElementById('staffAlertText').textContent = text;
    bar.querySelector('[data-staff-on]').hidden = !canTurnOn;
    bar.hidden = false;
  }
  function hideBar() { var bar = document.getElementById('staffAlertBar'); if (bar) bar.hidden = true; }
  function turnOn() {
    unlock();
    return Notification.requestPermission().then(function (perm) {
      if (perm !== 'granted') { toast(perm === 'denied' ? 'Notifications are blocked. Allow them for this site in your browser settings.' : 'Alerts were not allowed.', 'bad'); return false; }
      return link().then(function (ok) {
        if (ok) { hideBar(); play(myTone); toast('Alerts are on for this phone.'); }
        else toast('Could not turn alerts on. Please try again.', 'bad');
        return ok;
      });
    });
  }
  document.addEventListener('click', function (e) {
    if (!e.target.closest) return;
    if (e.target.closest('[data-staff-on]')) { turnOn(); return; }
    if (e.target.closest('[data-staff-later]')) { try { localStorage.setItem('fs_staff_later', String(Date.now())); } catch (x) {} hideBar(); return; }
    var test = e.target.closest('[data-staff-test]');
    if (test) {
      unlock();
      var go = Notification.permission === 'granted' ? link() : turnOn();
      go.then(function (ok) {
        if (!ok) return;
        return current().then(function (s) {
          return post('test', { endpoint: s.endpoint, staff: true }).then(function (d) {
            toast(d.success ? 'Test sent.' : (d.message || 'The test could not be sent.'), d.success ? '' : 'bad');
            if (d.renew) return s.unsubscribe().then(link);
          });
        });
      }).catch(function () { toast('The test could not be sent. Check your connection.', 'bad'); });
      return;
    }
    // Signing out: this phone stops getting staff alerts before the page leaves
    var out = e.target.closest('a[href*="logout=1"]');
    if (out && Notification.permission === 'granted') {
      e.preventDefault();
      var left = false, leave = function () { if (!left) { left = true; location.href = out.href; } };
      setTimeout(leave, 1500);
      current().then(function (s) { return s && post('staff_off', { endpoint: s.endpoint }); }).then(leave, leave);
      try { localStorage.removeItem('fs_staff_sync'); } catch (x) {}
    }
  });

  var ask = me.kind === 'delivery' ? 'Get an alert when a delivery stop is added.' : 'Get an alert for every new order.';
  if (Notification.permission === 'default') showBar(ask, true);
  else if (Notification.permission === 'denied') showBar('Alerts are blocked. Allow notifications for this site in your browser settings.', false);
  else sync();
  unlock();   // an installed app may play without a tap first
})();
