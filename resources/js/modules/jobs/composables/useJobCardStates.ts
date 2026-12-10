import { computed, onScopeDispose, ref, shallowRef, watch } from 'vue';
import { useRoute } from 'vue-router';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { JobCardState } from '@/types/openapi.generated';

export function useJobCardStates(jobIds: () => number[]) {
    const auth = useAuthStore();
    const route = useRoute();
    const { text: t } = useLanguageStore();
    const viewer = computed(() => {
        const user = auth.user as { id: number } | null;
        return auth.isSeeker && auth.can('applications.own') ? user?.id ?? null : null;
    });
    const ids = computed(() => jobIds().join(','));
    const login = computed(() => auth.isAuthenticated ? undefined : { name: 'login', query: { redirect: route.fullPath } });
    const states = shallowRef(new Map<number, JobCardState>());
    const pending = ref(false);
    const busy = ref<number | null>(null);
    const stateError = ref('');
    const favoriteError = ref('');
    const retry = ref(0);
    let active = true;
    onScopeDispose(() => { active = false; });

    watch([ids, viewer, retry], async ([list, account, attempt], _, onCleanup) => {
        states.value = new Map();
        stateError.value = '';
        favoriteError.value = '';
        pending.value = Boolean(list && account);
        if (!list || !account) return;

        const controller = new AbortController();
        onCleanup(() => controller.abort());
        try {
            const { listJobCardStates } = await import('../api/candidateJobs');
            if (controller.signal.aborted) return;
            const response = await listJobCardStates(list.split(',').map(Number), { signal: controller.signal, fresh: attempt > 0 });
            if (!controller.signal.aborted) states.value = new Map(response.data.map((state) => [state.id, state]));
        } catch (reason) {
            if (!controller.signal.aborted) stateError.value = errorMessage(reason, t('jobs.card.stateFailed'));
        } finally {
            if (!controller.signal.aborted) pending.value = false;
        }
    }, { immediate: true });

    async function toggleFavorite(id: number) {
        const previous = states.value.get(id);
        const account = viewer.value;
        if (busy.value !== null || !previous || !account) return;
        busy.value = id;
        favoriteError.value = '';
        try {
            const { addFavorite, removeFavorite } = await import('../api/candidateJobs');
            if (!active || viewer.value !== account) return;
            const response = previous.is_favorite ? await removeFavorite(id) : await addFavorite(id);
            if (!active || viewer.value !== account) return;
            const current = states.value.get(id);
            const saved = response.data.is_favorite;
            if (current) states.value = new Map(states.value).set(id, { ...current, is_favorite: saved });
            return saved;
        } catch (reason) {
            if (active && viewer.value === account) favoriteError.value = errorMessage(reason, t('jobs.search.favoriteFailed'));
        } finally {
            busy.value = null;
        }
    }
    return { viewer, login, states, pending, busy, stateError, favoriteError, retry, toggleFavorite };
}
