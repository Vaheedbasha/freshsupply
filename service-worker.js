/**
 * FreshSupply — Service Worker
 * Provides offline support via Cache-First strategy for static assets.
 */

const CACHE_NAME = 'freshsupply-v3';
const STATIC_ASSETS = [
  './assets/css/style.css',
  './assets/js/cart.js',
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

// Fetch — Cache-first for static, network-first for API
self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);

  // Never touch anything but GET, and never cache API answers: they hold order history,
  // account details and CSRF tokens that must not be stored or replayed from a cache.
  if (event.request.method !== 'GET' || url.pathname.includes('/api/')) {
    return;
  }

  // PHP pages — network-first (never serve stale cached PHP)
  if (url.pathname.endsWith('.php')) {
    event.respondWith(
      fetch(event.request).catch(() => caches.match(event.request))
    );
    return;
  }

  // Static assets — cache-first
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
