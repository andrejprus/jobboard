import { shallowRef } from 'vue';

export const installPrompt = shallowRef(null);

export function listenForInstallPrompt() {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        installPrompt.value = event;
    });
    window.addEventListener('appinstalled', () => { installPrompt.value = null; });
}

export async function installPwa() {
    const prompt = installPrompt.value;
    if (!prompt) return;
    installPrompt.value = null;
    await prompt.prompt().catch(() => undefined);
}
