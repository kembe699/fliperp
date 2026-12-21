// FlipERP service worker: makes the site installable as an app on PCs and
// phones. It caches nothing, so every page and API call always comes fresh
// from the server and a deploy shows up on the next load.
self.addEventListener('install', () => self.skipWaiting())
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()))
self.addEventListener('fetch', () => {
  // Let the browser handle every request normally.
})
