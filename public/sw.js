// Minimal network-first Service Worker for PWA installability (desktop & mobile shortcut).
// Never caches authenticated HTML or API responses so store data stays always live.
self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', () => {
    // Pass through all requests directly to network
});
