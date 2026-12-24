/**
 * FreshSupply — Service Worker
 * Offline support. Pages, scripts and styles are fetched from the network first so a
 * deploy reaches visitors at once; the cache is only the fallback when offline.
 * Images and fonts are cache-first (they rarely change).
 */

const CACHE_NAME = 'freshsupply-v55';
const STATIC_ASSETS = [
  './assets/css/style.css',
  './assets/js/cart.js',
  './assets/js/i18n.js',
  './assets/js/theme.js',
  './assets/js/header-menus.js',
  './assets/js/app.js',
  './assets/js/cart-page.js',
  './assets/js/dashboard.js',
  './manifest.json',
];

// Install — cache core assets
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      return cache.addAll(STATIC_ASSETS).catch(() => {
        // Skip assets that fail to cache (e.g. on first load)
      });
    })
  );
  self.skipWaiting();
});

// Activate — clean old caches
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => {
      return Promise.all(
        keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k))
      );
    })
  );
  self.clients.claim();
});

// Fetch: network first for pages, scripts and styles; cache first for images and fonts; API never touched
self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);

  // Never touch anything but GET, and never cache API answers: they hold order history,
  // account details and CSRF tokens that must not be stored or replayed from a cache.
  // Map pictures keep to the browser's own cache, as OpenStreetMap asks
  if (event.request.method !== 'GET' || url.pathname.includes('/api/') || url.hostname === 'tile.openstreetmap.org') {
    return;
  }

  // Pages (including clean URLs), scripts and styles: network first, cache only when offline
  const isDoc = event.request.mode === 'navigate' || event.request.destination === 'document';
  const isCode = /\.(php|js|css|json)$/.test(url.pathname) && !url.pathname.endsWith('/photo.php');
  if (isDoc || isCode) {
    event.respondWith(
      fetch(event.request, { cache: 'no-cache' }).then((response) => {
        if (response && response.status === 200 && isCode) {
          const clone = response.clone();
          caches.open(CACHE_NAME).then((cache) => cache.put(event.request, clone));
        }
        return response;
      }).catch(() => caches.match(event.request))
    );
    return;
  }

  // Images and fonts: cache first, refresh in the background
  event.respondWith(
    caches.match(event.request).then((cached) => {
      const fetchPromise = fetch(event.request).then((response) => {
        if (response && response.status === 200) {
          const clone = response.clone();
          caches.open(CACHE_NAME).then((cache) => cache.put(event.request, clone));
        }
        return response;
      }).catch(() => cached);
      return cached || fetchPromise;
    })
  );
});

// Push: a notification from the shop (order update, offer, announcement).
// The system notification always shows (banner + the phone's own sound), even when the shop is open; an open page just refreshes its orders.
// Staff alerts are the one exception to the sound: an open admin page that plays its own tone says so, and the banner comes quietly.
// This file is registered twice: for the shop (scope /) and for the admin app (scope /admin/). Addresses are therefore
// taken from where the file is, not from the scope.
self.addEventListener('push', (event) => {
  let d = {};
  try { d = event.data ? event.data.json() : {}; } catch (e) { d = { body: event.data ? event.data.text() : '' }; }
  event.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const staff = String(d.kind || '').indexOf('staff-') === 0;
    let heard = false;
    if (staff) {
      const answers = wins.map((c) => new Promise((done) => {
        const line = new MessageChannel();
        line.port1.onmessage = (m) => done(!!m.data);
        setTimeout(() => done(false), 700);
        c.postMessage({ type: 'fs-push', data: d }, [line.port2]);
      }));
      heard = (await Promise.all(answers)).some(Boolean);
    } else if (!d.force) wins.forEach((c) => c.postMessage({ type: 'fs-push', data: d }));
    const buzz = d.kind === 'staff-delivery' ? [300, 120, 300, 120, 300] : staff ? [200, 80, 200, 80, 200, 80, 200] : [140, 70, 140];
    await self.registration.showNotification(d.title || 'FreshSupply', {
      body: d.body || '',
      icon: staff ? './assets/images/icons/admin-icon-192.png?v=1' : './assets/images/icons/icon-192.png?v=4',
      badge: './assets/images/icons/icon-192.png?v=4',
      tag: d.tag || undefined,
      renotify: !!d.tag,
      ...(heard ? {} : { vibrate: buzz }),   // a silent notification may not ask to vibrate
      silent: heard,
      data: { url: d.url || 'index.php' },
    });
  })());
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const target = new URL((event.notification.data && event.notification.data.url) || 'index.php', self.location.href).href;
  // a shop notification reuses a shop window and a staff one an admin window: neither takes over the other app
  const adminRoot = new URL('admin/', self.location.href).href;
  const isAdmin = (u) => u.startsWith(adminRoot);
  event.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const c of wins) {
      if (c.url.startsWith(self.registration.scope) && isAdmin(c.url) === isAdmin(target) && 'focus' in c) { await c.focus(); if ('navigate' in c) { try { await c.navigate(target); } catch (e) {} } return; }
    }
    await self.clients.openWindow(target);
  })());
});
