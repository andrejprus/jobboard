import { onWatcherCleanup, ref, shallowRef, watch, type WatchSource } from 'vue';

type SearchRequest<T> = {
    delay: number;
    fetch: (signal: AbortSignal, page: number) => Promise<{ items: T[]; last?: number }>;
};

/** One search owns its timer, pages and pending state until a dependency changes. */
export function useOptionSearch<T>(sources: WatchSource[], request: () => SearchRequest<T> | undefined, options: { immediate?: boolean } = {}) {
    const rows = shallowRef<T[]>([]);
    const loading = ref(false);
    const failed = ref(false);
    const hasMore = ref(false);
    let next: (() => Promise<void>) | undefined;

    watch(sources, () => {
        const search = request();
        rows.value = [];
        hasMore.value = false;
        failed.value = false;
        loading.value = Boolean(search);
        if (!search) return;

        const controller = new AbortController();
        const { signal } = controller;
        let page = 1;
        const fetchNext = async () => {
            if (signal.aborted) return;
            loading.value = true;
            failed.value = false;
            try {
                const { items, last = 1 } = await search.fetch(signal, page);
                if (signal.aborted) return;
                rows.value = page === 1 ? items : [...rows.value, ...items];
                page++;
                hasMore.value = page <= last;
                next = hasMore.value ? fetchNext : undefined;
            } catch {
                if (!signal.aborted) {
                    failed.value = true;
                    next = fetchNext;
                }
            } finally {
                if (!signal.aborted) loading.value = false;
            }
        };
        const timer = setTimeout(fetchNext, search.delay);
        onWatcherCleanup(() => {
            clearTimeout(timer);
            controller.abort();
            next = undefined;
        });
    }, { immediate: options.immediate });

    function retry() {
        if (failed.value && !loading.value) void next?.();
    }

    function loadMore() {
        if (!loading.value && !failed.value) void next?.();
    }

    return { rows, loading, failed, hasMore, loadMore, retry };
}
