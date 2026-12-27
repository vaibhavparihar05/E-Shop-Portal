/* E-Shop Portal service worker.
 *
 * Policy (mirrored and unit-tested in src/Services/PwaService.php —
 * update both together):
 * - Only static assets (/assets/*) and the offline page are cached.
 * - HTML pages are network-first and NEVER stored: they carry session
 *   state (cart counts, flash messages, account data).
 * - Non-GET requests and account/checkout paths are never intercepted
 *   for caching; POSTs always go straight to the network.
 * - Navigations that fail (offline) fall back to /offline.html.
 */
var CACHE_NAME = 'eshop-static-v1';
var PRECACHE_URLS = [
  '/offline.html',
  '/manifest.webmanifest',
  '/assets/css/app.css',
  '/assets/js/app.js',
  '/assets/icons/icon.svg'
];
var NETWORK_ONLY_PREFIXES = [
  '/login', '/register', '/logout', '/admin', '/cart',
  '/checkout', '/orders', '/wishlist', '/loyalty', '/search/suggestions', '/api'
];

function isNetworkOnly(pathname) {
  return NETWORK_ONLY_PREFIXES.some(function (prefix) {
    return pathname === prefix || pathname.indexOf(prefix + '/') === 0;
  });
}

function shouldCache(request, url) {
  if (request.method !== 'GET') return false;
  if (url.origin !== self.location.origin) return false;
  if (PRECACHE_URLS.indexOf(url.pathname) !== -1) return true;
  return url.pathname.indexOf('/assets/') === 0;
}

self.addEventListener('install', function (event) {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then(function (cache) { return cache.addAll(PRECACHE_URLS); })
      .then(function () { return self.skipWaiting(); })
  );
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys()
      .then(function (names) {
        return Promise.all(names.map(function (name) {
          return name === CACHE_NAME ? null : caches.delete(name);
        }));
      })
      .then(function () { return self.clients.claim(); })
  );
});

self.addEventListener('fetch', function (event) {
  var request = event.request;
  var url = new URL(request.url);

  // Never touch non-GET (cart, checkout, auth forms...) or cross-origin.
  if (request.method !== 'GET' || url.origin !== self.location.origin) {
    return;
  }

  // Page navigations: network-first, offline fallback, never cached.
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(function () {
        return caches.match('/offline.html');
      })
    );
    return;
  }

  // Account/checkout/JSON paths: straight to network.
  if (isNetworkOnly(url.pathname)) {
    return;
  }

  // Static assets: cache-first, then network and store a copy.
  if (shouldCache(request, url)) {
    event.respondWith(
      caches.match(request, { ignoreSearch: true }).then(function (cached) {
        if (cached) return cached;
        return fetch(request).then(function (response) {
          if (response && response.ok) {
            var copy = response.clone();
            caches.open(CACHE_NAME).then(function (cache) {
              cache.put(request, copy);
            });
          }
          return response;
        });
      })
    );
  }
  // Everything else falls through to the network untouched.
});
