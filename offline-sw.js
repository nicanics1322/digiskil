'use strict';

const SHELL_CACHE = 'digiskil-offline-shell-v4';
const BASE_URL = new URL('./', self.registration.scope);
const OFFLINE_PAGE = new URL('offline.html', BASE_URL).href;
const SHELL_FILES = [
  OFFLINE_PAGE,
  new URL('assets/css/offline-course.css', BASE_URL).href,
  new URL('assets/css/pwa.css', BASE_URL).href,
  new URL('assets/js/offline-store.js', BASE_URL).href,
  new URL('assets/js/offline-player.js', BASE_URL).href,
  new URL('assets/js/pwa.js', BASE_URL).href,
  new URL('assets/img/digiskil-offline-icon.svg', BASE_URL).href,
  new URL('assets/img/digiskil-offline-icon-192.png', BASE_URL).href,
  new URL('assets/img/digiskil-offline-icon-512.png', BASE_URL).href,
  new URL('manifest.webmanifest', BASE_URL).href
];

self.addEventListener('install', event => {
  event.waitUntil(caches.open(SHELL_CACHE).then(cache => cache.addAll(SHELL_FILES)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', event => {
  event.waitUntil(caches.keys().then(keys => Promise.all(keys
    .filter(key => key.startsWith('digiskil-offline-shell-') && key !== SHELL_CACHE)
    .map(key => caches.delete(key))
  )).then(() => self.clients.claim()));
});

async function cachedRangeResponse(request) {
  const range = request.headers.get('range');
  if (!range) return null;
  const cached = await caches.match(new Request(request.url, { method: 'GET' }));
  if (!cached) return null;
  const match = range.match(/^bytes=(\d*)-(\d*)$/);
  if (!match) return new Response(null, { status: 416, headers: { 'Content-Range': 'bytes */0' } });

  const buffer = await cached.arrayBuffer();
  const total = buffer.byteLength;
  let start = match[1] === '' ? Math.max(0, total - Number(match[2])) : Number(match[1]);
  let end = match[1] === '' ? total - 1 : (match[2] === '' ? total - 1 : Number(match[2]));
  if (!Number.isFinite(start) || !Number.isFinite(end) || start < 0 || start >= total || end < start) {
    return new Response(null, { status: 416, headers: { 'Content-Range': `bytes */${total}` } });
  }
  end = Math.min(end, total - 1);
  const headers = new Headers(cached.headers);
  headers.set('Accept-Ranges', 'bytes');
  headers.set('Content-Range', `bytes ${start}-${end}/${total}`);
  headers.set('Content-Length', String(end - start + 1));
  return new Response(buffer.slice(start, end + 1), { status: 206, statusText: 'Partial Content', headers });
}

self.addEventListener('fetch', event => {
  const request = event.request;
  if (request.method !== 'GET') return;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  if (url.pathname === new URL(OFFLINE_PAGE).pathname) {
    event.respondWith(caches.open(SHELL_CACHE).then(cache => cache.match(OFFLINE_PAGE)).then(response => response || fetch(request)));
    return;
  }

  // Only resources deliberately cached by the offline shell are served cache-first.
  // PHP routes (including login, progress, assessments, and admin pages) stay network-only.
  event.respondWith((async () => {
    if (request.headers.has('range')) {
      const partial = await cachedRangeResponse(request);
      if (partial) return partial;
    }
    return (await caches.match(request)) || fetch(request);
  })());
});