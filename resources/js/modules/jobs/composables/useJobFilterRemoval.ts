import { onScopeDispose, ref, watch, type Ref } from 'vue';
import { useRoute } from 'vue-router';
import { jobReferences } from '../utils/jobReferences';
import { useLanguageStore } from '@/stores/language';
import { professionFilters } from '../utils/professionGroups';
import { withoutFilter, withProfessions, selectedIds, type FilterKey, type FilterLabels, type SearchSelection } from '../utils/searchFilters';

export function useJobFilterRemoval(filters: Ref<SearchSelection>, apply: (next: SearchSelection) => Promise<unknown>, labels: Ref<FilterLabels>) {
    const route = useRoute();
    const language = useLanguageStore();
    const failed = ref(false);
    const parents: Record<string, string> = {};
    let request: AbortController | undefined;

    function rememberParents(resolved: Record<string, string>) {
        Object.assign(parents, resolved);
    }

    function cancel() {
        request?.abort();
        request = undefined;
        failed.value = false;
    }
    watch(() => route.fullPath, cancel);
    onScopeDispose(cancel);

    async function remove(key: FilterKey, value?: string) {
        cancel();
        const current = filters.value;
        if (key === 'profession_ids' && value) {
            const ids = selectedIds(current, 'profession_id');
            const group = professionFilters(ids, labels.value).find(item => item.ids.includes(value));
            if (group) return apply(withProfessions(current, ids.filter(id => !group.ids.includes(id))));
        }
        // A shared mobile link may show chips before the picker has ever mounted.
        // Removing the final child must remove its parent from the query as well.
        if ((key === 'category_ids' || key === 'subcategory_ids') && value
            && current.category_ids?.length && current.subcategory_ids?.length) {
            const missing = current.subcategory_ids.filter((id) => !Object.hasOwn(parents, id));
            if (missing.length) {
                request = new AbortController();
                const { signal } = request;
                try {
                    const rows = await jobReferences('subcategories', missing, language.current, signal);
                    if (signal.aborted) return;
                    for (const entry of rows) {
                        if (entry.category_id) parents[entry.id] = String(entry.category_id);
                    }
                    if (missing.some(id => !parents[id])) {
                        failed.value = true;
                        return;
                    }
                } catch {
                    if (!signal.aborted) failed.value = true;
                    return;
                }
            }
        }
        return apply(withoutFilter(current, key, value, parents));
    }

    return { rememberParents, remove, failed };
}
