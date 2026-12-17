/* Set Player 2.3.7: app shell only. Audio, covers and the list API use the network directly. */
'use strict';
const VERSION = '2.3.7';   // keep equal to $APP_VERSION in index.php
const ROOT = new URL(self.registration.scope);
const PREFIX = 'dj-shell-' + encodeURIComponent(ROOT.pathname) + '-';
const CACHE = PREFIX + VERSION;
const SHELL = new URL('./', ROOT).href;
const ASSETS = ['player.js?v=' + VERSION, 'player.css?v=' + VERSION, 'fonts/dm-sans.woff2',
  'icon-192.png', 'icon-512.png', 'icon-maskable-512.png',
  'fonts/bebas-neue-400.woff2', 'fonts/space-mono-400.woff2', 'fonts/space-mono-700.woff2'].map(function (path) {
  return new URL(path, ROOT).href;
});

self.addEventListener('install', function (event) {
  event.waitUntil(caches.open(CACHE).then(function (cache) {
    return cache.addAll([SHELL].concat(ASSETS));
  }).then(function () { return self.skipWaiting(); }));
});
self.addEventListener('activate', function (event) {
  event.waitUntil(caches.keys().then(function (names) {
    return Promise.all(names.filter(function (name) {
      return (name.indexOf(PREFIX) === 0 && name !== CACHE)
        || (ROOT.pathname === '/' && name === 'dj-shell-v1');
    }).map(function (name) { return caches.delete(name); }));
  }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (event) {
  const request = event.request;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== ROOT.origin || url.searchParams.has('list') || url.searchParams.has('share')
      || url.pathname.indexOf(new URL('sets/', ROOT).pathname) === 0
      || url.pathname.indexOf(new URL('covers/', ROOT).pathname) === 0) return;
  const isShell = request.mode === 'navigate' &&
    (url.pathname === ROOT.pathname || url.pathname === new URL('index.php', ROOT).pathname);
  if (isShell) {
    event.respondWith((async function () {
      const cache = await caches.open(CACHE);
      try {
        const response = await fetch(request);
        if (response.ok) {
          // A storage failure must never discard a successful network response.
          if (!url.searchParams.has('set')) {
            try { await cache.put(SHELL, response.clone()); } catch (e) { /* optional cache */ }
          }
          return response;
        }
        if (response.status === 404) return response;
        return (await cache.match(SHELL)) || response;
      } catch (e) {
        return (await cache.match(SHELL)) || new Response('Offline. Please try again later. / Du bist offline. Bitte später erneut versuchen.',
          { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
      }
    })());
    return;
  }
  if (ASSETS.indexOf(url.href) === -1) return;
  event.respondWith((async function () {
    const cache = await caches.open(CACHE);
    const cached = await cache.match(request);
    if (cached) return cached;
    const response = await fetch(request);
    if (response.ok) {
      try { await cache.put(request, response.clone()); } catch (e) { /* optional cache */ }
    }
    return response;
  })());
});
