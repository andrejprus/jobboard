import { afterEach, expect, it, vi } from 'vitest';
import { retireWorker } from '@/retireWorker';

afterEach(() => vi.unstubAllGlobals());

it('requests retirement of only the previous JobBoard worker and removes abandoned versions of its cache', async () => {
    const update = vi.fn();
    const legacy = { scope: location.origin + '/', active: { scriptURL: location.origin + '/service-worker.js' }, update };
    const getRegistration = vi.fn().mockResolvedValueOnce(legacy)
        .mockResolvedValueOnce({ ...legacy, waiting: { scriptURL: location.origin + '/new-worker.js' } })
        .mockResolvedValueOnce({ ...legacy, scope: location.origin + '/elsewhere/' });
    const register = vi.fn();
    vi.stubGlobal('navigator', { serviceWorker: { getRegistration, register } });
    const remove = vi.fn();
    vi.stubGlobal('caches', { keys: vi.fn().mockResolvedValueOnce(['jobboard-pwa-v3', 'unrelated', 'jobboard-pwa-v6']).mockResolvedValue([]), delete: remove });
    for (let visit = 0; visit < 4; visit++) await retireWorker();
    expect(update).toHaveBeenCalledOnce();
    expect(register).not.toHaveBeenCalled();
    expect(remove.mock.calls).toEqual([['jobboard-pwa-v3'], ['jobboard-pwa-v6']]);
});

it('tolerates blocked browser storage and failed worker updates', async () => {
    vi.stubGlobal('navigator', { serviceWorker: { getRegistration: vi.fn().mockRejectedValue(new Error('blocked')) } });
    vi.stubGlobal('caches', { keys: vi.fn().mockRejectedValue(new Error('blocked')) });
    await expect(retireWorker()).resolves.toBeUndefined();
});
