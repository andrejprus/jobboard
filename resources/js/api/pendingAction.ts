// Capture only work started by this activation. Concurrent controls have separate lifetimes.
let collector: Set<PromiseLike<unknown>> | undefined;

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
