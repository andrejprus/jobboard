import { ref, shallowRef, watch } from 'vue';
import { fetchGeography } from '../api';

export function useGeographyPage({ path, scope, locale, query, debounce = 250, perPage = 25 }) {
    const records = shallowRef([]);
    const loading = ref(false);
    const error = ref(false);
    const page = ref(1);
    const lastPage = ref(1);
    const revision = ref(0);

    watch([path, scope, locale, query], () => { page.value = 1; }, { flush: 'sync' });

    watch([path, scope, locale, query, page, revision], ([url, audience, language, term, number], previous, onCleanup) => {
        records.value = [];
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
                const result = await fetchGeography(audience, url, {
                    signal, params: { q: term || undefined, page: number, per_page: perPage, locale: language },
                });
                if (signal.aborted) return;
                if (!Array.isArray(result?.data)) {
                    error.value = true;
                    return;
                }
                records.value = result.data;
                lastPage.value = result.meta?.last_page ?? 1;
            } catch {
                if (!signal.aborted) error.value = true;
            } finally {
                if (!signal.aborted) loading.value = false;
            }
        }

        const queryChanged = previous.length > 0 && url === previous[0] && term !== previous[3];
        const timer = queryChanged ? setTimeout(load, debounce) : null;
        onCleanup(() => {
            if (timer !== null) clearTimeout(timer);
            controller.abort();
        });

        if (timer === null) load();
    }, { immediate: true });

    return { records, loading, error, page, lastPage, reload: () => { revision.value += 1; } };
}
