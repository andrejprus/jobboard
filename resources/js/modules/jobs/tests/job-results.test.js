import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { useJobResults } from '@/modules/jobs/composables/useJobResults';
import api from '@/api/client';
import { httpError, makeJob, deferred } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

describe('job results', () => {
    let store;

    beforeEach(() => {
        setActivePinia(createPinia());
        store = useJobResults();
    });

    describe('fetchJob', () => {
        it('keeps the newest vacancy when an older response finishes last', async () => {
            const first = deferred();
            const second = makeJob({ slug: 'next-job', title: 'Newest vacancy' });
            api.get.mockReturnValueOnce(first.promise).mockResolvedValueOnce({ data: { data: second } });

            const older = store.fetchJob('old-job');
            await store.fetchJob('next-job');
            first.resolve({ data: { data: makeJob({ slug: 'old-job' }) } });

            expect(await older).toBeNull();
            expect(store.job).toEqual(second);
        });

        it('loads one job by slug (URL-encoded) and returns it', async () => {
            api.get.mockResolvedValue({ data: { data: makeJob() } });
            const job = await store.fetchJob('senior-laravel-developer');
            expect(api.get).toHaveBeenCalledWith('/jobs/senior-laravel-developer');
            expect(job.title).toBe('Senior Laravel Developer');
            expect(store.job).toEqual(job);

            await store.fetchJob('a b/c');
            expect(api.get).toHaveBeenLastCalledWith('/jobs/a%20b%2Fc');
        });

        it('forgets the previous job while loading and records a 404', async () => {
            store.job = makeJob({ title: 'Old job' });
            const pending = deferred();
            api.get.mockReturnValue(pending.promise);

            const done = store.fetchJob('missing');
            expect(store.job).toBeNull();
            expect(store.loading).toBe(true);
            pending.reject(httpError(404, { message: 'No query results.' }));

            expect(await done).toBeNull();
            expect(store.errorStatus).toBe(404);
            expect(store.error).toBe('No query results.');
            expect(store.loading).toBe(false);
        });

        it('falls back to a generic message', async () => {
            api.get.mockRejectedValue(httpError(500));
            await store.fetchJob('x');
            expect(store.error).toBe('Failed to fetch job details');
        });
    });
});
