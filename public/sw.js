const STATIC_CACHE = 'fg-static-v3';
const PREVIOUS_STATIC_CACHE = 'fg-static-v2';
const PAGE_CACHE = 'fg-ranger-pages-v2';
const META_CACHE = 'fg-sw-meta-v2';
const ACTIVE_USER_KEY = '/__fg_sw_active_user__';

const CORE_PRECACHE_URLS = [
    '/offline',
    '/manifest.webmanifest',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/icons/icon.svg',
    '/icons/contour.svg',
    '/fonts/barlow-condensed-600.woff2',
    '/fonts/barlow-condensed-700.woff2',
    '/fonts/public-sans.woff2',
    '/fonts/ibm-plex-mono.woff2',
];

async function safeCacheAddAll(cache, urls) {
    await Promise.all(
        urls.map(async (url) => {
            try {
                const request = new Request(url, { credentials: 'omit' });
                const response = await fetch(request);
                if (response && response.ok && !response.redirected) {
                    await cache.put(request, response);
                }
            } catch {
                // Ignore individual precache failures (e.g. offline during install)
            }
        }),
    );
}

async function getActiveUserId() {
    const metaCache = await caches.open(META_CACHE);
    const res = await metaCache.match(ACTIVE_USER_KEY);
    return res ? (await res.text()).trim() : null;
}

async function setActiveUserId(userId) {
    const nextId = userId ? String(userId) : '';
    const prevId = await getActiveUserId();
    if (prevId && prevId !== nextId) {
        await caches.delete(PAGE_CACHE);
    }
    const metaCache = await caches.open(META_CACHE);
    await metaCache.put(ACTIVE_USER_KEY, new Response(nextId, { headers: { 'Content-Type': 'text/plain' } }));
}

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then(async (cache) => {
                await safeCacheAddAll(cache, CORE_PRECACHE_URLS);
                try {
                    const response = await fetch('/build/manifest.json');
                    if (!response.ok) return;
                    const manifest = await response.json();
                    const files = Object.values(manifest).flatMap(({ file, css = [] }) => [file, ...css]);
                    await safeCacheAddAll(cache, [...new Set(files.filter(Boolean))].map((file) => `/build/${file}`));
                } catch {
                    // Cached Ranger pages keep their previously bundled assets.
                }
            })
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    const keep = new Set([STATIC_CACHE, PREVIOUS_STATIC_CACHE, PAGE_CACHE, META_CACHE]);
    event.waitUntil(
        caches.keys()
            .then((names) => Promise.all(names.filter((name) => name.startsWith('fg-') && !keep.has(name)).map((name) => caches.delete(name))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('message', (event) => {
    const data = event.data || {};
    const replyPort = event.ports && event.ports[0];

    const respond = (payload) => {
        if (replyPort) {
            replyPort.postMessage(payload);
        }
    };

    if (data.type === 'SET_ACTIVE_USER') {
        event.waitUntil((async () => {
            await setActiveUserId(data.userId);

            if (Array.isArray(data.precacheAssets) && data.precacheAssets.length > 0) {
                const staticCache = await caches.open(STATIC_CACHE);
                await safeCacheAddAll(staticCache, data.precacheAssets);
            }

            if (Array.isArray(data.precachePages) && data.precachePages.length > 0) {
                const pageCache = await caches.open(PAGE_CACHE);
                await Promise.all(
                    data.precachePages.map(async (pageUrl) => {
                        try {
                            const cacheKey = new Request(pageUrl, { credentials: 'same-origin' });
                            // Navigations refresh their own cached page. Prefetch only missing pages so
                            // a background GET cannot consume flash messages after a form submission.
                            if (await pageCache.match(cacheKey)) {
                                return;
                            }
                            const req = new Request(pageUrl, {
                                credentials: 'same-origin',
                                headers: { 'X-FG-SW-Precache': '1' },
                            });
                            const res = await fetch(req);
                            const ct = res.headers.get('content-type') || '';
                            if (res.ok && !res.redirected && ct.includes('text/html')) {
                                await pageCache.put(cacheKey, res);
                            }
                        } catch {
                            // Keep going if offline or single route fails
                        }
                    }),
                );
            }

            respond({ ok: true });
        })());
        return;
    }

    if (data.type === 'LOGOUT_CLEANUP') {
        event.waitUntil((async () => {
            await caches.delete(PAGE_CACHE);
            await caches.delete(META_CACHE);
            respond({ ok: true });
        })());
    }
});

function isStaticAsset(pathname) {
    return pathname.startsWith('/build/')
        || pathname.startsWith('/icons/')
        || pathname.startsWith('/fonts/')
        || pathname === '/manifest.webmanifest';
}

function isRangerHtmlPage(pathname) {
    if (pathname.startsWith('/ranger/offline')) {
        return false;
    }
    return pathname === '/ranger' || pathname.startsWith('/ranger/');
}

function isCitizenHtmlPage(pathname) {
    return pathname === '/citizen/laporan' || pathname === '/citizen/laporan/buat';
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

    if (url.pathname === '/sw.js' || url.pathname.startsWith('/ranger/offline')) {
        return;
    }

    if (url.pathname === '/offline') {
        event.respondWith(
            caches.match('/offline').then((cached) => cached || fetch(request)),
        );
        return;
    }

    if (isStaticAsset(url.pathname)) {
        event.respondWith(
            caches.open(STATIC_CACHE).then(async (cache) => {
                const cached = await cache.match(request);
                if (cached) {
                    return cached;
                }
                if (url.pathname.startsWith('/build/') && (await caches.has(PREVIOUS_STATIC_CACHE))) {
                    const previousCache = await caches.open(PREVIOUS_STATIC_CACHE);
                    const previous = await previousCache.match(request);
                    if (previous) {
                        return previous;
                    }
                }
                const response = await fetch(request);
                if (response && response.ok && !response.redirected) {
                    await cache.put(request, response.clone());
                }
                return response;
            }),
        );
        return;
    }

    const accept = request.headers.get('Accept') || '';
    const isHtmlNavigation = request.mode === 'navigate' || accept.includes('text/html');

    if (isHtmlNavigation && (isRangerHtmlPage(url.pathname) || isCitizenHtmlPage(url.pathname))) {
        event.respondWith(
            caches.open(PAGE_CACHE).then(async (cache) => {
                try {
                    const response = await fetch(request);
                    const ct = response.headers.get('content-type') || '';
                    if (response && response.ok && !response.redirected && ct.includes('text/html')) {
                        await cache.put(request, response.clone());
                        if (url.search && (url.pathname === '/ranger/laporan/buat' || url.pathname === '/citizen/laporan/buat')) {
                            await cache.put(new Request(url.pathname, { credentials: 'same-origin' }), response.clone());
                        }
                    }
                    return response;
                } catch {
                    const cachedExact = await cache.match(request);
                    if (cachedExact) {
                        return cachedExact;
                    }
                    if (url.pathname === '/ranger/laporan/buat' || url.pathname === '/citizen/laporan/buat') {
                        const cachedCreate = await cache.match(url.pathname, { ignoreSearch: true });
                        if (cachedCreate) {
                            return cachedCreate;
                        }
                    }
                    const fallback = await caches.match('/offline');
                    return fallback || new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain' } });
                }
            }),
        );
    }
});
