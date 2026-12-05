const cacheName = 'ojara-shell-v1'

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(cacheName).then((cache) => cache.addAll(['/', '/favicon.svg', '/manifest.webmanifest'])))
  self.skipWaiting()
})

self.addEventListener('activate', (event) => {
  event.waitUntil(self.clients.claim())
})

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url)
  if (event.request.method !== 'GET' || url.origin !== self.location.origin || url.pathname.startsWith('/api')) return
  event.respondWith(fetch(event.request).then((response) => {
    const copy = response.clone()
    caches.open(cacheName).then((cache) => cache.put(event.request, copy))
    return response
  }).catch(async () => (await caches.match(event.request)) ?? (await caches.match('/')) ?? Response.error()))
})
