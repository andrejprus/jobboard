import { onBeforeUnmount, ref, shallowRef } from 'vue';
import { errorMessage } from '@/localization/apiErrors';

export function useAdminQuery(read) {
    const data = shallowRef(null);
    const meta = shallowRef(null);
    const loading = ref(false);
    const error = ref('');
    let request;

    async function load() {
        request?.abort();
        const active = request = new AbortController();
        loading.value = true;
        error.value = '';

        try {
            const response = await read(active.signal);
            if (!active.signal.aborted) {
                data.value = response.data;
                meta.value = response.meta ?? null;
            }
        } catch (failure) {
            if (!active.signal.aborted) error.value = errorMessage(failure);
        } finally {
            if (request === active) loading.value = false;
        }
    }

    onBeforeUnmount(() => request?.abort());

    return { data, meta, loading, error, load };
}
