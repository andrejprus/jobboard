import { inject } from 'vue';
import { matchedRouteKey, onBeforeRouteUpdate } from 'vue-router';
import { useConfirmation } from '@/composables/useConfirmation';
import { useDraftGuard } from '@/composables/useDraftGuard';

// The profile reuses the same route when a different editor replaces this one.
export function useCandidateEditor(changed: () => boolean, busy: () => boolean) {
    const prompts = useConfirmation();
    const { canLeave } = useDraftGuard(changed, busy, prompts);
    if (inject(matchedRouteKey, null)?.value) {
        onBeforeRouteUpdate((to, from) => {
            if (from.name !== 'candidate.profile') return true;
            return (to.query.section ?? 'identity') === (from.query.section ?? 'identity') || canLeave();
        });
    }

    return { ...prompts, canLeave };
}
