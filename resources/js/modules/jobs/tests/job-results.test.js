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
        it('changes taxonomy labels in place and discards a late response for the previous locale', async () => {
            const older = deferred();
            store.job = makeJob({ category: 'Health', privateField: 'removed' });
            const active = store.job;
            api.get.mockReturnValueOnce(older.promise)
                .mockResolvedValueOnce({ data: { data: makeJob({ category: 'Gesundheit' }) } });
            const delayed = store.refreshLabels(active.slug);
            await store.refreshLabels(active.slug);
            older.resolve({ data: { data: makeJob({ category: 'Santé' }) } });
            await delayed;
            expect(store.job).toBe(active);
            expect(store.job.category).toBe('Gesundheit');
            expect(store.job).not.toHaveProperty('privateField');
            expect(store.loading).toBe(false);
        });

        it('stops displaying a vacancy when the server withdraws access during translation', async () => {
            store.job = makeJob();
            api.get.mockRejectedValueOnce(httpError(404));
            await store.refreshLabels(store.job.slug);
            expect(store.job).toBeNull();
            expect(store.errorStatus).toBe(404);
        });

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
