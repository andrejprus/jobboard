const cacheName = 'jobboard-pwa-v6';
const fallbackPage = '/pwa/offline';
const jobsPage = '/pwa/jobs';
const offlineAssets = new Map([
    ['/pwa/wayfinder.svg', 'image/svg+xml'],
    ['/pwa/medeo.css', 'text/css'],
    ['/pwa/fonts/MedeoSans.woff2', 'font/woff2'],
    ['/pwa/fonts/MedeoSans-Italic.woff2', 'font/woff2'],
    ['/pwa/fonts/MedeoMono.woff2', 'font/woff2'],
    ['/pwa/offline.css', 'text/css'],
    ['/pwa/offline.js', 'javascript'],
]);

function fromOrigin(path) {
    return fetch(path, { credentials: 'omit', cache: 'no-store', redirect: 'error' });
}

function isOfflinePage(response, kind) {
    const policy = response.headers.get('Cache-Control') ?? '';
    return response.status === 200 && !response.redirected && response.type === 'basic'
        && response.headers.get('Content-Type')?.startsWith('text/html')
        && response.headers.get('X-JobBoard-Pwa') === kind
        && /\bpublic\b/u.test(policy) && !/\b(?:private|no-store)\b/u.test(policy);
}

function validJobs(response) {
    return response && isOfflinePage(response, 'jobs-v1')
        && Date.parse(response.headers.get('X-JobBoard-Snapshot-Expiry') ?? '') > Date.now();
}

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(cacheName);
        const fallback = await fromOrigin(fallbackPage);
        if (!isOfflinePage(fallback, 'offline-v1')) throw new Error('Public offline page unavailable.');
        for (const [path, type] of offlineAssets) {
            const response = await fromOrigin(path);
            if (!response.ok || response.type !== 'basic' || !response.headers.get('Content-Type')?.includes(type)) {
                throw new Error('Offline asset unavailable.');
            }
            await cache.put(path, response);
        }
        await cache.put(fallbackPage, fallback);
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(cacheName);
        for (const previousCache of ['jobboard-pwa-v5', 'jobboard-pwa-v4', 'jobboard-pwa-v3']) {
            if (await cache.match(jobsPage)) break;
            const previous = await caches.match(jobsPage, { cacheName: previousCache });
            if (validJobs(previous)) await cache.put(jobsPage, previous);
        }
        for (const key of await caches.keys()) {
            if (key.startsWith('jobboard-pwa-') && key !== cacheName) await caches.delete(key);
        }
        await self.clients.claim();
    })());
});

async function savedJobs() {
    const cache = await caches.open(cacheName);
    const response = await cache.match(jobsPage);
    if (!response) return undefined;
    if (Date.parse(response.headers.get('X-JobBoard-Snapshot-Expiry') ?? '') > Date.now()) return response;
    await cache.delete(jobsPage);
    return undefined;
}

async function offlineResponse(showJobs) {
    return (showJobs ? await savedJobs() : undefined)
        ?? (await (await caches.open(cacheName)).match(fallbackPage))
        ?? Response.error();
}

async function navigate(request, url) {
    const explicitSnapshot = url.pathname === jobsPage && !url.search;
    try {
        if (!explicitSnapshot) return await fetch(request, { cache: 'no-store' });

        const response = await fromOrigin(jobsPage);
        if (validJobs(response)) {
            try {
                await (await caches.open(cacheName)).put(jobsPage, response.clone());
            } catch {
                // Storage can be full or disabled. The network response is still available.
            }
        }
        return response;
    } catch {
        return offlineResponse(explicitSnapshot || url.pathname === '/' || url.pathname === '/jobs');
    }
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;

    if (!url.search && offlineAssets.has(url.pathname)) {
        event.respondWith((async () => (await (await caches.open(cacheName)).match(url.pathname)) ?? fetch(request))());
    } else if (request.mode === 'navigate' && !/^\/(?:api|sanctum|storage)(?:\/|$)/u.test(url.pathname)) {
        event.respondWith(navigate(request, url));
    }
});
