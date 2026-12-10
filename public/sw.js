/* instabox service worker — offline shell + runtime caching */
'use strict';

const VERSION = 'v1.1.0';
const SHELL = 'ib-shell-' + VERSION;
const RUNTIME = 'ib-runtime-' + VERSION;

const SHELL_ASSETS = [
  '/',
  '/offline.html',
  '/manifest.webmanifest',
  '/assets/icons/icon-192.png',
  '/assets/icons/icon-512.png',
  '/assets/icons/icon-maskable-512.png',
  '/assets/icons/apple-touch-icon.png',
  '/assets/icons/favicon-32.png',
  '/assets/fonts/Montserrat-Variable.woff2',
  '/assets/fonts/OpenSans-Variable.woff2'
];

/* ---------------- lifecycle ---------------- */

self.addEventListener('install', (event) => {
  event.waitUntil((async () => {
    const cache = await caches.open(SHELL);
    await Promise.allSettled(
      SHELL_ASSETS.map((url) => cache.add(new Request(url, { cache: 'reload' })))
    );
    await self.skipWaiting();
  })());
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(
      keys.filter((k) => k !== SHELL && k !== RUNTIME).map((k) => caches.delete(k))
    );
    await self.clients.claim();
  })());
});

self.addEventListener('message', (event) => {
  if (event.data === 'SKIP_WAITING') self.skipWaiting();
});

/* ---------------- helpers ---------------- */

function fetchWithTimeout(request, ms) {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), ms);
  return fetch(request, { signal: controller.signal }).finally(() => clearTimeout(timer));
}

async function networkFirstNavigation(request) {
  const cache = await caches.open(SHELL);
  try {
    const fresh = await fetchWithTimeout(request, 4000);
    if (fresh && fresh.ok) {
      /* keep one shell snapshot so the dashboard opens offline */
      cache.put('/', fresh.clone());
    }
    return fresh;
  } catch (err) {
    const cached = await cache.match('/');
    if (cached) return cached;
    const offline = await cache.match('/offline.html');
    return offline || Response.error();
  }
}

async function staleWhileRevalidate(request, cacheName) {
  const cache = await caches.open(cacheName);
  const cached = await cache.match(request);
  const network = fetch(request)
    .then((response) => {
      if (response && (response.ok || response.type === 'opaque')) {
        cache.put(request, response.clone());
      }
      return response;
    })
    .catch(() => null);

  if (cached) return cached;
  return (await network) || Response.error();
}

async function networkFirstResource(request, cacheName) {
  const cache = await caches.open(cacheName);
  try {
    const fresh = await fetchWithTimeout(request, 5000);
    if (fresh && fresh.ok) cache.put(request, fresh.clone());
    return fresh;
  } catch (err) {
    return (await cache.match(request)) || Response.error();
  }
}

/* ---------------- routing ---------------- */

const STATIC_RE = /\.(?:png|jpe?g|gif|webp|svg|ico|css|js|woff2?|ttf|otf|webmanifest)$/i;

self.addEventListener('fetch', (event) => {
  const request = event.request;

  if (request.method !== 'GET') return;

  const url = new URL(request.url);
  if (url.protocol !== 'http:' && url.protocol !== 'https:') return;
  if (url.pathname === '/sw.js') return;

  /* live data always goes to the network */
  if (url.pathname.startsWith('/api/')) return;

  /* page navigations: fresh when online, cached shell when offline */
  if (request.mode === 'navigate') {
    if (url.pathname === '/offline.html') {
      event.respondWith(
        caches.match('/offline.html').then((hit) => hit || fetch(request))
      );
      return;
    }
    event.respondWith(networkFirstNavigation(request));
    return;
  }

  /* dynamic share image */
  if (url.origin === self.location.origin && url.pathname === '/og.png') {
    event.respondWith(networkFirstResource(request, RUNTIME));
    return;
  }

  /* local static assets */
  if (url.origin === self.location.origin && STATIC_RE.test(url.pathname)) {
    event.respondWith(staleWhileRevalidate(request, RUNTIME));
    return;
  }
});
