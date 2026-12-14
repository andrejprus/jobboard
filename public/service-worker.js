// Retirement response for browsers that already have this script registered.
// No fetch handler and no reload of open forms.
self.addEventListener('install', event => event.waitUntil(self.skipWaiting()));
self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        try {
            await self.clients.claim();
            const names = await caches.keys();
            await Promise.all(names.filter(name => name.startsWith('jobboard-pwa-')).map(name => caches.delete(name)));
        } finally {
            await self.registration.unregister();
        }
    })());
});
