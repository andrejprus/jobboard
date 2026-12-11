import { onBeforeUnmount, ref, shallowRef } from 'vue';
import { errorMessage } from '@/localization/apiErrors';
import { readFailure } from '@/api/errors';

/**
 * @template Data
 * @template Meta
 * @param {(signal: AbortSignal) => Promise<{ data: Data, meta?: Meta }>} read
 */
export function useAdminQuery(read) {
    /** @type {import('vue').ShallowRef<Data|null>} */
    const data = shallowRef(null);
    /** @type {import('vue').ShallowRef<Meta|null>} */
    const meta = shallowRef(null);
    const loading = ref(false);
    const error = ref('');
    const errorState = ref('error');
    let request;

    async function load() {
        request?.abort();
        const active = request = new AbortController();
        loading.value = true;
        error.value = '';
        errorState.value = 'error';

        try {
            const response = await read(active.signal);
            if (!active.signal.aborted) {
                data.value = response.data;
                meta.value = response.meta ?? null;
            }
        } catch (failure) {
            if (!active.signal.aborted) {
                const issue = readFailure(failure);
                errorState.value = issue.state;
                if (!issue.retain) {
                    data.value = null;
                    meta.value = null;
                }
                error.value = errorMessage(failure);
            }
        } finally {
            if (request === active) loading.value = false;
        }
    }

    onBeforeUnmount(() => request?.abort());

    return { data, meta, loading, error, errorState, load };
}
