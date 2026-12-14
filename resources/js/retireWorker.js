// Trigger the retirement response for existing installations only. If browser
// storage is blocked, neither cleanup path may delay or prevent navigation.
async function updateLegacyWorker() {
    const registration = await navigator.serviceWorker?.getRegistration('/');
    if (!registration || registration.scope !== location.origin + '/') return;
    const workers = [registration.active, registration.waiting, registration.installing].filter(Boolean);
    if (!workers.length || workers.some(worker => worker.scriptURL !== location.origin + '/service-worker.js')) return;
    await registration.update();
}

async function removeLegacyCaches() {
    const storage = window.caches;
    if (!storage) return;
    const names = await storage.keys();
    await Promise.all(names.filter(name => name.startsWith('jobboard-pwa-')).map(name => storage.delete(name)));
}

export async function retireWorker() {
    await Promise.allSettled([updateLegacyWorker(), removeLegacyCaches()]);
}
