/**
 * Indian Education ERP — Strict Non-PII Static-Only Service Worker (Stage 8)
 *
 * Security Rules (AGENTS.md Rule 7 & docs/11-ui-ux-guidelines.md §4.3):
 *  - Cache ONLY static build assets (/build/assets/*), manifest.webmanifest, and favicon.ico.
 *  - NEVER cache /api/* JSON payloads, /pwa/* HTML responses, /admin*, /platform*, or /livewire*.
 *  - Offline rosters and unsynced attendance batches reside strictly in IndexedDB (not Cache Storage).
 */

const STATIC_CACHE_NAME = 'erp-pwa-static-v1';
const STATIC_ASSET_REGEX = /^\/(?:build\/assets\/.+\.(?:js|css|woff2?|png|svg|ico)|manifest\.webmanifest|favicon\.ico)$/;
const NETWORK_ONLY_PREFIXES = ['/api/', '/pwa/', '/admin', '/platform', '/livewire'];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE_NAME)
            .then((cache) => cache.addAll(['/manifest.webmanifest']))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys.filter((key) => key !== STATIC_CACHE_NAME).map((key) => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    // Never cache mutations or non-GET requests.
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // Strict PII & CSRF protection: never cache HTML documents, APIs, or Livewire endpoints.
    const acceptHeader = request.headers.get('accept') || '';
    if (
        request.mode === 'navigate'
        || acceptHeader.includes('text/html')
        || NETWORK_ONLY_PREFIXES.some((prefix) => url.pathname.startsWith(prefix))
    ) {
        return;
    }

    if (!STATIC_ASSET_REGEX.test(url.pathname)) {
        return;
    }

    event.respondWith(
        caches.match(request).then((cachedResponse) => {
            if (cachedResponse) {
                return cachedResponse;
            }

            return fetch(request).then((networkResponse) => {
                if (networkResponse && networkResponse.status === 200 && networkResponse.type === 'basic') {
                    const cloned = networkResponse.clone();
                    caches.open(STATIC_CACHE_NAME).then((cache) => cache.put(request, cloned));
                }

                return networkResponse;
            });
        })
    );
});
