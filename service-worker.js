/**
 * FreshSupply — Service Worker
 * Offline support. Pages, scripts and styles are fetched from the network first so a
 * deploy reaches visitors at once; the cache is only the fallback when offline.
 * Images and fonts are cache-first (they rarely change).
 */

const CACHE_NAME = 'freshsupply-v34';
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
  if (event.request.method !== 'GET' || url.pathname.includes('/api/')) {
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
