/*
 * Nuqta POS: offline service worker for the cashier screen (scope /pos/).
 *
 *  - Built assets (/build/*) are immutable (hashed names): cache first.
 *    On install the whole Vite manifest is cached, so lazy chunks work offline.
 *  - Cashier pages (/pos/registers/{id}): network first; the last good copy
 *    is served when the server cannot be reached.
 *  - Product images: served from cache, refreshed in the background.
 *  - Everything else (JSON calls, Inertia visits, posts) goes to the network:
 *    the screen keeps its own outbox in IndexedDB.
 */
const VERSION = new URL(self.location).searchParams.get('v') || '1';
const ASSETS = `pos-assets-${VERSION}`;
const PAGES = 'pos-pages';
const IMAGES = 'pos-images';
const NETWORK_TIMEOUT = 4000;

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(ASSETS);
        try {
            const manifest = await (await fetch('/build/manifest.json', { cache: 'no-store' })).json();
            const files = new Set();
            for (const entry of Object.values(manifest)) {
                files.add(`/build/${entry.file}`);
                (entry.css ?? []).forEach((f) => files.add(`/build/${f}`));
                (entry.assets ?? []).forEach((f) => files.add(`/build/${f}`));
            }
            await cache.addAll([...files]);
        } catch {
            // Without the manifest the assets are cached as they are used.
        }
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        for (const key of await caches.keys()) {
            if (key.startsWith('pos-assets-') && key !== ASSETS) await caches.delete(key);
        }
        await self.clients.claim();
    })());
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'cache-page' && isPosPage(new URL(event.data.url))) {
        event.waitUntil(savePage(event.data.url));
    }
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    if (url.pathname.startsWith('/build/')) {
        event.respondWith(cacheFirst(request, ASSETS));
    } else if (url.pathname.startsWith('/storage/products/')) {
        event.respondWith(staleWhileRevalidate(request, IMAGES));
    } else if (request.mode === 'navigate' && url.pathname.startsWith('/pos')) {
        event.respondWith(page(request));
    }
});

function isPosPage(url) {
    return /^\/pos\/registers\/\d+\/?$/.test(url.pathname);
}

async function cacheFirst(request, name) {
    const hit = await caches.match(request);
    if (hit) return hit;
    const response = await fetch(request);
    if (response.ok) (await caches.open(name)).put(request, response.clone());
    return response;
}

async function staleWhileRevalidate(request, name) {
    const cache = await caches.open(name);
    const hit = await cache.match(request);
    const fresh = fetch(request).then((response) => {
        if (response.ok) cache.put(request, response.clone());
        return response;
    }).catch(() => hit);
    return hit ?? fresh;
}

async function savePage(url) {
    try {
        const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
        if (response.ok && !response.redirected) await (await caches.open(PAGES)).put(new URL(url).pathname, response);
    } catch {
        // offline: keep the old copy
    }
}

async function page(request) {
    const url = new URL(request.url);
    try {
        const response = await withTimeout(fetch(request), NETWORK_TIMEOUT);
        // Only a real cashier page is kept (not the login page after a redirect).
        if (response.ok && !response.redirected && isPosPage(url)) {
            (await caches.open(PAGES)).put(url.pathname, response.clone());
        }
        return response;
    } catch {
        const cache = await caches.open(PAGES);
        const hit = (await cache.match(url.pathname)) ?? (await cache.match(request.url)) ?? (await lastPage(cache));
        return hit ?? new Response(OFFLINE_HTML, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
    }
}

/** Offline on /pos (the register picker): open the last cashier page this device used. */
async function lastPage(cache) {
    const keys = await cache.keys();
    return keys.length ? cache.match(keys[keys.length - 1]) : null;
}

function withTimeout(promise, ms) {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('timeout')), ms);
        promise.then((v) => { clearTimeout(timer); resolve(v); }, (e) => { clearTimeout(timer); reject(e); });
    });
}

const OFFLINE_HTML = `<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Nuqta POS</title><body style="font-family:system-ui;display:grid;place-items:center;height:100vh;margin:0;background:#f4f5f7;color:#1f2937">
<div style="text-align:center"><h1 style="font-size:1.25rem">لا يوجد اتصال بالخادم</h1><p>افتح شاشة الكاشير مرة واحدة وأنت متصل حتى تعمل بدون إنترنت.</p>
<p style="color:#6b7280">No connection. Open the cashier screen once while online so it can work offline.</p>
<button onclick="location.reload()" style="padding:.6rem 1.2rem;border-radius:.5rem;border:0;background:#4f46e5;color:#fff">إعادة المحاولة</button></div></body></html>`;
