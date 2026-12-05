const CACHE_NAME = 'noteapp-shell-v1';
const OFFLINE_URL = '/offline';
const HOME_URL = '/home';
const APP_ASSET_PATH = '/build/assets/';

async function cachePage(cache, url, cacheKey) {
    const response = await fetch(url, { credentials: 'include' });
    if (!response.ok || response.redirected) {
        throw new Error('Unable to cache the authenticated app page.');
    }

    await cache.put(cacheKey || url, response.clone());
    const html = await response.text();
    const assets = new Set();
    const assetPattern = /(?:src|href)="([^"]*\/build\/assets\/[^"]+)"/g;
    let match;
    while ((match = assetPattern.exec(html)) !== null) {
        assets.add(new URL(match[1], self.location.origin).href);
    }
    await Promise.all(Array.from(assets).map(async function (asset) {
        if (await cache.match(asset)) {
            return;
        }
        const assetResponse = await fetch(asset, { credentials: 'same-origin' });
        if (assetResponse.ok) {
            await cache.put(asset, assetResponse);
        }
    }));
}

self.addEventListener('install', function (event) {
    event.waitUntil((async function () {
        const cache = await caches.open(CACHE_NAME);
        await cachePage(cache, HOME_URL + '?offline-cache=1', HOME_URL);
        await cachePage(cache, OFFLINE_URL);
        const manifest = await fetch('/manifest.webmanifest');
        if (manifest.ok) {
            await cache.put('/manifest.webmanifest', manifest);
        }
    })());
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil((async function () {
        const keys = await caches.keys();
        await Promise.all(keys.filter(function (key) {
            return key.startsWith('noteapp-shell-') && key !== CACHE_NAME;
        }).map(function (key) {
            return caches.delete(key);
        }));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', function (event) {
    const request = event.request;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (request.method === 'POST' && (url.pathname === '/logout' || url.pathname === '/login')) {
        event.respondWith(fetch(request).then(async function (response) {
            if (response.ok) {
                const cache = await caches.open(CACHE_NAME);
                await cache.delete(HOME_URL);
                await cache.delete(OFFLINE_URL);
            }
            return response;
        }));
        return;
    }

    if (request.method !== 'GET') {
        return;
    }

    if (request.mode === 'navigate' && (url.pathname === '/home' || url.pathname === '/' || url.pathname === OFFLINE_URL)) {
        event.respondWith((async function () {
            try {
                const response = await fetch(request);
                if (url.pathname === HOME_URL && response.ok && !response.redirected) {
                    event.waitUntil((async function () {
                        const cache = await caches.open(CACHE_NAME);
                        await cachePage(cache, HOME_URL + '?offline-cache=1', HOME_URL);
                    })().catch(function (error) {
                        console.error('Unable to refresh the offline home cache.', error);
                    }));
                } else if (url.pathname === OFFLINE_URL && response.ok && !response.redirected) {
                    const cache = await caches.open(CACHE_NAME);
                    await cache.put(OFFLINE_URL, response.clone());
                }
                return response;
            } catch (error) {
                const cache = await caches.open(CACHE_NAME);
                const homePage = url.pathname !== OFFLINE_URL ? await cache.match(HOME_URL) : null;
                if (homePage) {
                    return homePage;
                }
                const offlinePage = await cache.match(OFFLINE_URL);
                if (offlinePage) {
                    return offlinePage;
                }
                throw error;
            }
        })());
        return;
    }

    if (url.pathname.startsWith(APP_ASSET_PATH)) {
        event.respondWith((async function () {
            const cache = await caches.open(CACHE_NAME);
            const cached = await cache.match(request);
            if (cached) {
                return cached;
            }
            const response = await fetch(request);
            if (response.ok) {
                await cache.put(request, response.clone());
            }
            return response;
        })());
    }
});
