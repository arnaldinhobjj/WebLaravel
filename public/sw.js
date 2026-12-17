// Fort Vale service worker: makes the app installable, keeps the look
// (CSS, scripts, icons) on the device, and shows an offline page when there's
// no signal. Signed-in pages are never stored, so nothing private stays on a
// shared device.
const CACHE = 'fortvale-v2';
const ASSETS = ['/offline.html', '/css/fortvale.css', '/js/fortvale.js', '/js/offline-forms.js', '/icons/icon-192.png', '/icons/icon.svg'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(ASSETS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET' || new URL(request.url).origin !== self.location.origin) {
        return;
    }

    // Pages: always from the network; the offline page when there is none.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('/offline.html')));
        return;
    }

    // CSS, fonts, scripts and icons from the public folders only (never app routes
    // such as private AI images): from the network when it answers (so
    // updates show at once), otherwise the stored copy.
    if (/^\/(css|js|icons|fonts|vendor|build)\//.test(new URL(request.url).pathname)) {
        event.respondWith(
            fetch(request)
                .then((response) => {
                    if (response.ok) {
                        const copy = response.clone();
                        caches.open(CACHE).then((cache) => cache.put(request, copy));
                    }
                    return response;
                })
                .catch(() => caches.match(request, { ignoreSearch: true })),
        );
    }
});
