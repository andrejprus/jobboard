// Capture only work started by this activation. Concurrent controls have separate lifetimes.
let collector: Set<PromiseLike<unknown>> | undefined;

// Capture only reads started while the new route is rendering. A later
// navigation can replace the collector without inheriting the old requests.
let pageReads: Set<Promise<unknown>> | undefined;

export function collectPageReads() {
    const reads = new Set<Promise<unknown>>();
    pageReads = reads;
    return () => {
        if (pageReads === reads) pageReads = undefined;
        return reads;
    };
}

export function trackRead<T>(request: Promise<T>): Promise<T> {
    pageReads?.add(request);
    return trackRequest(request);
}

export function trackRequest<T>(request: Promise<T>): Promise<T> {
    collector?.add(request);
    return request;
}

export function trackAction<T>(run: () => T, update: (busy: boolean) => void): T {
    const parent = collector;
    const pending = new Set<PromiseLike<unknown>>();
    collector = pending;
    try {
        const value = run();
        if (value && typeof value === 'object' && 'then' in value && typeof value.then === 'function') pending.add(Promise.resolve(value));
        return value;
    } finally {
        collector = parent;
        if (pending.size) {
            update(true);
            void Promise.allSettled(pending).then(() => update(false));
        }
    }
}
