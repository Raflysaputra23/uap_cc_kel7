const STATIC_CACHE = 'sk4mart-static-v5';
const PRECACHE_URLS = [
    '/offline.html',
    '/manifest.webmanifest',
    '/icons/icon-192.png?v=4',
    '/icons/icon-512.png?v=4',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE).then((cache) =>
            Promise.all(
                PRECACHE_URLS.map((url) =>
                    fetch(new Request(url, { cache: 'reload' })).then((response) => {
                        if (response && response.ok) {
                            return cache.put(url, response);
                        }
                    })
                )
            )
        )
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(
                keys
                    .filter((key) => key !== STATIC_CACHE)
                    .map((key) => caches.delete(key))
            )
        )
    );
    self.clients.claim();
});

function isCacheFirstAsset(pathname) {
    return (
        pathname.startsWith('/build/assets/') ||
        pathname.startsWith('/icons/')
    );
}

function isUncachedEndpoint(pathname) {
    return (
        pathname.startsWith('/pos') ||
        pathname.startsWith('/api')
    );
}

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (url.pathname === '/manifest.webmanifest') {
        event.respondWith(
            fetch(request, { cache: 'no-cache' })
                .then((response) => {
                    if (response && response.ok) {
                        const copy = response.clone();
                        caches.open(STATIC_CACHE).then((cache) => cache.put(request, copy));
                    }
                    return response;
                })
                .catch(() =>
                    caches.match(request).then(
                        (cached) =>
                            cached ||
                            new Response('{}', {
                                status: 503,
                                headers: { 'Content-Type': 'application/manifest+json; charset=UTF-8' },
                            })
                    )
                )
        );
        return;
    }

    if (isCacheFirstAsset(url.pathname)) {
        event.respondWith(
            caches.match(request).then((cached) => {
                if (cached) {
                    return cached;
                }
                return fetch(request).then((response) => {
                    if (response && response.ok) {
                        const copy = response.clone();
                        caches.open(STATIC_CACHE).then((cache) => cache.put(request, copy));
                    }
                    return response;
                });
            })
        );
        return;
    }

    const offlineFallback = () =>
        caches.match('/offline.html').then(
            (cached) =>
                cached ||
                new Response('Koneksi terputus dan halaman offline belum tersedia.', {
                    status: 503,
                    headers: { 'Content-Type': 'text/plain; charset=UTF-8' },
                })
        );

    if (isUncachedEndpoint(url.pathname)) {
        event.respondWith(
            fetch(request).catch(() => {
                if (request.mode === 'navigate') {
                    return offlineFallback();
                }
                return new Response(
                    JSON.stringify({ message: 'Koneksi jaringan terputus.' }),
                    {
                        status: 503,
                        headers: { 'Content-Type': 'application/json' },
                    }
                );
            })
        );
        return;
    }

    if (request.mode === 'navigate' || (request.headers.get('accept') || '').includes('text/html')) {
        event.respondWith(fetch(request).catch(() => offlineFallback()));
    }
});
