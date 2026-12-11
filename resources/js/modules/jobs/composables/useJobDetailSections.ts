import { shallowRef, watch } from 'vue';
import { loadJobDetailSections } from '@/modules/settings/sections/api';

export function useJobDetailSections(slug: () => string | undefined) {
    const order = shallowRef<readonly string[]>();
    const loading = shallowRef(false);

    watch(slug, async (current, _, onCleanup) => {
        order.value = undefined;
        loading.value = Boolean(current);
        if (!current) return;

        const request = new AbortController();
        onCleanup(() => request.abort());
        try {
            const response = await loadJobDetailSections({ signal: request.signal, fresh: true, timeout: 4_000 });
            if (!request.signal.aborted) order.value = response.data.data.sections;
        } catch {
            // A failed configuration request uses the standard section order.
        } finally {
            if (!request.signal.aborted) loading.value = false;
        }
    }, { immediate: true });

    return { order, loading };
}
