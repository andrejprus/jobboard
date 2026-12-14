import { inject, watch } from 'vue';
import { matchedRouteKey, onBeforeRouteLeave } from 'vue-router';
import { useLanguageStore } from '@/stores/language';
import { useConfirmation } from './useConfirmation';

export function useDraftGuard(
    changed: () => boolean,
    busy: () => boolean,
    dialog = useConfirmation(),
    prompt?: Parameters<typeof dialog.ask>[0],
) {
    const { text: t } = useLanguageStore();
    // Each active editor must be able to remove only its own unload listener.
    function beforeUnload(event: BeforeUnloadEvent) {
        event.preventDefault();
        event.returnValue = '';
    }

    async function canLeave() {
        if (busy()) return false;
        if (!changed()) return true;
        const discard = await dialog.ask(prompt ?? (() => ({
            title: t('confirmation.discardTitle'),
            description: t('confirmation.discardDescription'),
            confirmLabel: t('confirmation.discard'),
            confirmIcon: 'delete',
        })));
        return discard && !busy();
    }

    if (inject(matchedRouteKey, null)?.value) onBeforeRouteLeave(canLeave);
    watch(() => busy() || changed(), (protect, _, cleanup) => {
        if (!protect || typeof window === 'undefined') return;
        window.addEventListener('beforeunload', beforeUnload);
        cleanup(() => window.removeEventListener('beforeunload', beforeUnload));
    }, { immediate: true });

    return { confirmation: dialog.confirmation, canLeave };
}
