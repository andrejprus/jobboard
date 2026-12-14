import { computed, ref, shallowRef, toValue, watch } from 'vue';
import { fetchGeography } from '../api';

export function useGeographyPage({ path, scope, locale, query, filters = () => undefined, debounce = 250, perPage = 25, append = false }) {
    const records = shallowRef([]);
    const loading = ref(false);
    const error = ref(false);
    const page = ref(1);
    const lastPage = ref(1);
    const total = ref(0);
    const revision = ref(0);

    const hasMore = computed(() => page.value < lastPage.value);
    function loadMore() {
        if (hasMore.value && !loading.value && !error.value) page.value++;
    }

    const request = computed(() => ({
        url: toValue(path), audience: toValue(scope), language: toValue(locale),
        term: toValue(query), extra: toValue(filters), number: page.value, size: toValue(perPage),
    }));
    watch([path, scope, locale, query, filters], () => { page.value = 1; }, { flush: 'sync' });

    watch([request, revision], ([current], [previous], onCleanup) => {
        const { url, audience, language, term, extra, number, size } = current;
        // A refresh of the same view keeps mounted child branches, their pages and focus.
        if (previous !== current && (!append || number === 1)) {
            records.value = [];
            total.value = 0;
            lastPage.value = 1;
        }
        error.value = false;
        if (!url) {
            loading.value = false;
            lastPage.value = 1;
            return;
        }

        const controller = new AbortController();
        const { signal } = controller;
        loading.value = true;

        async function load() {
            try {
                const result = await fetchGeography(url, {
                    signal, ...(audience === 'admin' && { cache: false }),
                    params: { ...extra, q: term || undefined, page: number, per_page: size, locale: language },
                });
                if (signal.aborted) return;
                if (!Array.isArray(result?.data)) {
                    error.value = true;
                    return;
                }
                lastPage.value = result.meta?.last_page ?? 1;
                if (number > lastPage.value) {
                    page.value = append ? 1 : lastPage.value;
                    return;
                }
                total.value = result.meta?.total ?? result.data.length;
                records.value = append && number > 1
                    ? [...new Map([...records.value, ...result.data].map(row => [row.id ?? row.code, row])).values()]
                    : result.data;
            } catch {
                if (!signal.aborted) error.value = true;
            } finally {
                if (!signal.aborted) loading.value = false;
            }
        }

        const queryChanged = previous && url === previous.url && term !== previous.term;
        const timer = queryChanged ? setTimeout(load, debounce) : null;
        onCleanup(() => {
            if (timer !== null) clearTimeout(timer);
            controller.abort();
        });

        if (timer === null) load();
    }, { immediate: true });

    return { records, loading, error, page, lastPage, total, hasMore, loadMore, reload: () => { revision.value += 1; } };
}
