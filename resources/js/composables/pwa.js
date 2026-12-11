import { shallowRef } from 'vue';

const supportsPwa = typeof window !== 'undefined'
    && import.meta.env.PROD && window.isSecureContext && 'serviceWorker' in navigator;
export const installPrompt = shallowRef(null);
export const pwaReady = shallowRef(false);
export const connectionOffline = shallowRef(typeof navigator !== 'undefined' && !navigator.onLine);

export async function checkConnection(signal) {
    const url = document.querySelector('meta[name="pwa-connection-url"]')?.content;
    if (!url) return false;
    const response = await fetch(url, { method: 'HEAD', credentials: 'omit', cache: 'no-store', signal });
    return response.ok;
}

export function startPwa() {
    const updateConnection = () => { connectionOffline.value = !navigator.onLine; };
    window.addEventListener('offline', updateConnection);
    window.addEventListener('online', updateConnection);
    if (!supportsPwa) return;
    const updateWorker = () => { pwaReady.value = Boolean(navigator.serviceWorker.controller); };
    navigator.serviceWorker.addEventListener('controllerchange', updateWorker);
    updateWorker();
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        installPrompt.value = event;
    });
    window.addEventListener('appinstalled', () => { installPrompt.value = null; });

    const register = () => {
        const run = () => void navigator.serviceWorker.register('/service-worker.js').catch(() => undefined);
        if ('requestIdleCallback' in window) window.requestIdleCallback(run, { timeout: 2000 });
        else window.setTimeout(run, 1000);
    };
    if (document.readyState === 'complete') register();
    else window.addEventListener('load', register, { once: true });
}

export async function installPwa() {
    const prompt = installPrompt.value;
    if (!prompt) return;
    installPrompt.value = null;
    await prompt.prompt().catch(() => undefined);
}
