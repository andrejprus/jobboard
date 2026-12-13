import { computed, onWatcherCleanup, ref, shallowRef, watch, type Ref } from 'vue';
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router';
import { loadReferencePage } from '@/api/references';
import { readFailure } from '@/api/errors';
import { validationErrors } from '@/components/forms/validationErrors';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { PageMeta } from '@/types/api';
import type { PartnerVacancy, PublicJob, UztVacancy } from '@/types/openapi.generated';
import { publicJobs } from '../api/publicJobs';
import { activeFilterLabels, taxonomyFields, type FilterLabels, type SearchSelection } from '../utils/searchFilters';

type Listing = PublicJob & { is_favorite?: boolean };

async function resolveCodes(
    references: (typeof taxonomyFields)[number][],
    selection: SearchSelection,
    locale: string,
    options: { signal: AbortSignal; fresh?: boolean },
): Promise<LocationQueryRaw | null> {
    const changes = await Promise.all(references.map(async ({ alias, kind, primary }) => {
        const code = selection[alias];
        const { data } = await loadReferencePage(kind, { ...options, params: { codes: [code], locale, per_page: 1 } });
        const match = data.data.find((entry) => entry.code === code);
        if (!match || (selection[primary] && selection[primary] !== String(match.id))) return null;
        return { [alias]: undefined, [primary]: String(match.id) };
    }));
    // Conflicting codes must reach server validation as entered.
    return changes.every(Boolean) ? Object.assign({}, ...changes) : null;
}

export function useJobSearchResults(
    filters: Ref<SearchSelection>,
    page: Ref<number>,
    candidate: () => boolean | undefined,
    pageQuery: (page: number) => LocationQueryRaw,
) {
    const router = useRouter();
    const route = useRoute();
    const language = useLanguageStore();
    const jobs = shallowRef<Listing[]>([]);
    const partners = shallowRef<PartnerVacancy[]>([]);
    const external = shallowRef<UztVacancy[]>([]);
    const meta = shallowRef<PageMeta>({});
    const loading = ref(true);
    const error = ref('');
    const errorState = ref('error');
    const fieldErrors = shallowRef<ReturnType<typeof validationErrors>>({});
    const fieldMessages = computed(() => [...new Set(Object.values(fieldErrors.value).flat())]);
    const labels = shallowRef<FilterLabels>({});
    const attempt = ref(0);

    function updateLabels(resolved: FilterLabels) {
        const next = activeFilterLabels(filters.value, resolved, labels.value);
        const previous = labels.value;
        if (Object.keys(next).length !== Object.keys(previous).length ||
            Object.entries(next).some(([key, value]) => previous[key as keyof FilterLabels] !== value)) {
            labels.value = next;
        }
    }

    watch([filters, page, candidate, () => language.current, attempt], async (current, previous) => {
        const [selection, currentPage, personal, locale, revision] = current;
        const [, , previousCandidate, previousLocale, previousRevision] = previous;
        const controller = new AbortController();
        const { signal } = controller;
        onWatcherCleanup(() => controller.abort());
        if (previousLocale !== locale || previousCandidate !== personal) labels.value = {};
        else updateLabels({});
        loading.value = true;
        error.value = '';
        errorState.value = 'error';
        fieldErrors.value = {};

        try {
            const options = { signal, ...(revision && revision !== previousRevision ? { fresh: true } : {}) };
            const references = taxonomyFields.filter(({ alias }) => selection[alias]);
            if (references.length) {
                const changes = await resolveCodes(references, selection, locale, options);
                if (signal.aborted) return;
                if (changes) {
                    await router.replace({ name: route.name, query: { ...route.query, ...changes }, hash: route.hash });
                    return;
                }
            }

            const params = { ...selection, page: currentPage };
            const response = personal
                ? await (await import('../api/candidateJobs')).listDiscoveryJobs('jobs', { params, ...options })
                : (await publicJobs.list(params, options)).data;
            if (signal.aborted) return;
            const lastPage = Math.max(response.meta?.last_page ?? 1, response.uzt?.last_page ?? 1, response.partners?.last_page ?? 1);
            if (currentPage > lastPage) {
                await router.replace({ name: route.name, query: pageQuery(lastPage) });
                return;
            }
            if (response.filter_labels) {
                updateLabels(Object.fromEntries(response.filter_labels.map(({ field, value, label }) => [`${field}:${value}`, label])));
            }
            jobs.value = response.data;
            partners.value = response.partners?.data ?? [];
            external.value = response.uzt?.data ?? [];
            meta.value = {
                ...response.meta,
                total: (response.meta?.total ?? 0) + (response.uzt?.total ?? 0) + (response.partners?.total ?? 0),
                last_page: lastPage,
            };
        } catch (reason) {
            if (signal.aborted) return;
            jobs.value = [];
            partners.value = [];
            external.value = [];
            meta.value = {};
            error.value = errorMessage(reason, language.text('jobs.store.listFailed'));
            errorState.value = readFailure(reason).state;
            fieldErrors.value = validationErrors(reason);
        } finally {
            if (!signal.aborted) loading.value = false;
        }
    }, { immediate: true });

    return { jobs, partners, external, meta, labels, updateLabels, loading, error, errorState, fieldErrors, fieldMessages, retry: () => attempt.value++ };
}
