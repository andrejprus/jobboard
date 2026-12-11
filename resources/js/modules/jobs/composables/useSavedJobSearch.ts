import { computed, ref, shallowRef, watch, type Ref } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import type { SavedJobSearch } from '@/types/openapi.generated';
import { searchSelection, searchSignature, type SearchSelection } from '../utils/searchFilters';

export function useSavedJobSearch(candidate: () => boolean, draft: Ref<SearchSelection>) {
    const route = useRoute();
    const auth = useAuthStore();
    const records = shallowRef<SavedJobSearch[]>([]);
    const original = shallowRef<SearchSelection>({});
    const pending = ref(false);
    const failed = ref(false);
    const attempt = ref(0);
    const owner = computed(() => candidate() && auth.isSeeker ? (auth.user as { id: number } | null)?.id : null);

    watch([() => route.path, () => route.query.saved_search_id, owner], () => {
        original.value = searchSelection(route.query);
    }, { immediate: true });

    watch([owner, attempt], async ([userId], _, onCleanup) => {
        records.value = [];
        failed.value = false;
        pending.value = Boolean(userId);
        if (!userId) return;
        const controller = new AbortController();
        onCleanup(() => controller.abort());
        try {
            const { listSavedSearches } = await import('../api/candidateJobs');
            const all: SavedJobSearch[] = [];
            let page = 1;
            let lastPage: number;
            do {
                const response = await listSavedSearches({ params: { page }, signal: controller.signal, fresh: true });
                all.push(...response.data);
                lastPage = response.meta.last_page;
                page++;
            } while (page <= lastPage);
            if (!controller.signal.aborted) records.value = all;
        } catch {
            if (!controller.signal.aborted) failed.value = true;
        } finally {
            if (!controller.signal.aborted) pending.value = false;
        }
    }, { immediate: true });

    const active = computed(() => {
        if (!owner.value) return;
        const id = route.query.saved_search_id;
        if (id !== undefined) return records.value.find((row) => String(row.id) === id);
        // Older links carry only filters. Two identical named searches need an explicit choice.
        if (!Object.keys(original.value).length) return;
        const initial = searchSignature(original.value);
        const matches = records.value.filter((row) => searchSignature(row.filters) === initial);
        return matches.length === 1 ? matches[0] : undefined;
    });
    const changed = computed(() => Boolean(owner.value) && searchSignature(draft.value)
        !== searchSignature(active.value?.filters ?? original.value));

    function remember(record: SavedJobSearch) {
        records.value = [...records.value.filter(({ id }) => id !== record.id), record];
    }

    return { active, changed, pending, failed, remember, retry: () => attempt.value++ };
}
