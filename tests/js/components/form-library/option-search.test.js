import { effectScope, nextTick, ref } from 'vue';
import { afterEach, expect, it, vi } from 'vitest';
import { useOptionSearch } from '@/components/forms/useOptionSearch';

let scope;
function setup(fetch) {
    vi.useFakeTimers();
    const term = ref('');
    scope = effectScope();
    const search = scope.run(() => useOptionSearch([term], () => term.value ? { delay: 150, fetch } : undefined));
    return { term, ...search };
}

afterEach(() => {
    scope.stop();
    vi.useRealTimers();
});

it('cancels the old lookup when typing resumes and ignores stale responses', async () => {
    let finish;
    const fetch = vi.fn()
        .mockImplementationOnce(() => new Promise(resolve => { finish = resolve; }))
        .mockResolvedValueOnce({ items: ['Kaunas'] });
    const { term, rows, loading } = setup(fetch);
    term.value = 'V';
    await nextTick();
    term.value = 'Vil';
    await nextTick();
    await vi.advanceTimersByTimeAsync(150);
    expect(fetch).toHaveBeenCalledTimes(1);
    term.value = 'Kau';
    await nextTick();
    expect(fetch.mock.calls[0][0].aborted).toBe(true);
    finish({ items: ['Vilnius'] });
    await nextTick();
    expect(rows.value).toEqual([]);
    expect(loading.value).toBe(true);
    await vi.advanceTimersByTimeAsync(150);
    expect(rows.value).toEqual(['Kaunas']);
    expect(loading.value).toBe(false);
});

it('requests each page once and drops the cursor on close', async () => {
    const fetch = vi.fn(async (_signal, page) => ({ items: [page], last: 2 }));
    const { term, rows, loadMore } = setup(fetch);
    term.value = 'LT';
    await nextTick();
    await vi.advanceTimersByTimeAsync(150);
    loadMore();
    loadMore();
    await nextTick();
    loadMore();
    expect(fetch.mock.calls.map(([, page]) => page)).toEqual([1, 2]);
    expect(rows.value).toEqual([1, 2]);
    term.value = '';
    await nextTick();
    loadMore();
    expect(rows.value).toEqual([]);
    expect(fetch).toHaveBeenCalledTimes(2);
});

it('clears errors on a new search and cancels pending work on disposal', async () => {
    const fetch = vi.fn().mockRejectedValueOnce(new Error('Fixture'));
    const { term, failed, loading } = setup(fetch);
    term.value = 'failure';
    await nextTick();
    await vi.advanceTimersByTimeAsync(150);
    expect(failed.value).toBe(true);
    expect(loading.value).toBe(false);
    term.value = 'retry';
    await nextTick();
    expect(failed.value).toBe(false);
    scope.stop();
    await vi.advanceTimersByTimeAsync(150);
    expect(fetch).toHaveBeenCalledTimes(1);
});

it('loads the initial choices and retries only the failed page without duplicate requests', async () => {
    vi.useFakeTimers();
    const term = ref('');
    scope = effectScope();
    const fetch = vi.fn()
        .mockResolvedValueOnce({ items: ['Developer'], last: 2 })
        .mockRejectedValueOnce(new Error('Unavailable'))
        .mockResolvedValueOnce({ items: ['Engineer'], last: 2 });
    const search = scope.run(() => useOptionSearch([term], () => ({ delay: 0, fetch }), { immediate: true }));
    await vi.advanceTimersByTimeAsync(0);
    expect(search.hasMore.value).toBe(true);
    search.loadMore();
    await nextTick();
    expect(search.failed.value).toBe(true);
    expect(search.rows.value).toEqual(['Developer']);
    search.retry();
    search.retry();
    await nextTick();
    expect(search.rows.value).toEqual(['Developer', 'Engineer']);
    expect(search.failed.value).toBe(false);
    expect(search.hasMore.value).toBe(false);
    expect(fetch.mock.calls.map(([, page]) => page)).toEqual([1, 2, 2]);
});
