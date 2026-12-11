import { hashKey, QueryClient, VueQueryPlugin } from '@tanstack/vue-query';
import type { QueryKey } from '@tanstack/vue-query';
import type { App } from 'vue';
import { ApiError } from './errors';

const client = new QueryClient({
    defaultOptions: {
        queries: {
            retry: false,
            staleTime: 15_000,
            gcTime: 120_000,
            networkMode: 'always',
            refetchOnWindowFocus: false,
        },
        mutations: { retry: false, networkMode: 'always' },
    },
});

const readers = new Map<string, number>();

export function install(app: App) {
    app.use(VueQueryPlugin, { queryClient: client });
}

export async function read<T>(key: QueryKey, load: (signal: AbortSignal) => Promise<T>, signal?: AbortSignal, fresh = false): Promise<T> {
    if (signal?.aborted) throw new ApiError('cancelled');
    const hash = hashKey(key);
    readers.set(hash, (readers.get(hash) ?? 0) + 1);
    let cancel: (() => void) | undefined;

    const pending = client.fetchQuery({ queryKey: key, queryFn: ({ signal: request }) => load(request), ...(fresh ? { staleTime: 0 } : {}) });
    try {
        if (!signal) return await pending;
        const aborted = new Promise<never>((_, reject) => {
            cancel = () => reject(new ApiError('cancelled'));
            signal.addEventListener('abort', cancel, { once: true });
            if (signal.aborted) cancel();
        });
        return await Promise.race([pending, aborted]);
    } finally {
        if (cancel) signal?.removeEventListener('abort', cancel);
        const remaining = (readers.get(hash) ?? 1) - 1;
        if (remaining > 0) {
            readers.set(hash, remaining);
        } else {
            readers.delete(hash);
            if (signal?.aborted) void client.cancelQueries({ queryKey: key, exact: true });
        }
    }
}

export function write<T>(perform: () => Promise<T>): Promise<T> {
    return client.getMutationCache().build<T, unknown, void, unknown>(client, {
        mutationFn: perform, retry: false, networkMode: 'always', gcTime: 0,
    }).execute();
}

export function invalidate(scope: number) {
    return client.invalidateQueries({ queryKey: ['api', scope], refetchType: 'none' });
}

export function forget(scope: number) {
    const filters = { queryKey: ['api', scope] };
    void client.cancelQueries(filters);
    client.removeQueries(filters);
}

export function forgetSession() {
    void client.cancelQueries();
    client.clear();
}
