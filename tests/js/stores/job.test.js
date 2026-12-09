import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { useJobStore } from '@/stores/job';
import api from '@/services/api';
import { httpError, networkError, makeJob, deferred } from '../helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

describe('job store', () => {
    let store;

    beforeEach(() => {
        setActivePinia(createPinia());
        store = useJobStore();
    });

    describe('fetchJobs', () => {
        it('keeps the most recent catalogue filter when requests finish out of order', async () => {
            const slow = deferred();
            const current = [makeJob({ title: 'Newest result' })];
            const meta = { current_page: 1, last_page: 1, total: 1 };
            api.get.mockReturnValueOnce(slow.promise).mockResolvedValueOnce({ data: { data: current, meta } });

            const old = store.fetchJobs({ search: 'previous' });
            await store.fetchJobs({ search: 'current' });
            slow.resolve({ data: { data: [makeJob({ title: 'Previous result' })], meta } });
            await old;

            expect(store.jobs).toEqual(current);
        });

        it('loads a page of jobs with the filters and stores the pagination', async () => {
            const pending = deferred();
            api.get.mockReturnValue(pending.promise);

            const done = store.fetchJobs({ search: 'php', category_id: 2, page: 3 });
            expect(store.loading).toBe(true);
            pending.resolve({ data: { data: [makeJob()], meta: { current_page: 3, last_page: 5, total: 41 } } });
            await done;

            expect(api.get).toHaveBeenCalledWith('/jobs', { params: { page: 3, search: 'php', category_id: 2 } });
            expect(store.jobs).toHaveLength(1);
            expect(store.pagination).toEqual({ currentPage: 3, lastPage: 5, total: 41 });
            expect(store.loading).toBe(false);
            expect(store.error).toBeNull();
        });

        it('defaults to the current page', async () => {
            api.get.mockResolvedValue({ data: { data: [], meta: { current_page: 1, last_page: 1, total: 0 } } });
            await store.fetchJobs();
            expect(api.get).toHaveBeenCalledWith('/jobs', { params: { page: 1 } });
        });

        it('keeps an error message and status when loading fails', async () => {
            const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
            api.get.mockRejectedValue(httpError(500, {}));
            await store.fetchJobs();
            expect(store.error).toBe('Failed to fetch jobs');
            expect(store.errorStatus).toBe(500);
            expect(store.loading).toBe(false);
            expect(consoleError).toHaveBeenCalled();

            api.get.mockRejectedValue(networkError());
            await store.fetchJobs();
            expect(store.errorStatus).toBeNull();
            expect(store.error).toContain('Could not reach the server');
        });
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

    describe('createJob', () => {
        it('posts the job and returns the created resource', async () => {
            api.post.mockResolvedValue({ data: { data: makeJob({ slug: 'new-job' }) } });
            const job = await store.createJob({ title: 'New job' });
            expect(api.post).toHaveBeenCalledWith('/jobs', { title: 'New job' });
            expect(job.slug).toBe('new-job');
            expect(store.loading).toBe(false);
        });

        it('rethrows failures for the form and keeps the message', async () => {
            const error = httpError(422, { message: 'The title field is required.', errors: { title: ['The title field is required.'] } });
            api.post.mockRejectedValue(error);
            await expect(store.createJob({})).rejects.toBe(error);
            expect(store.error).toBe('The title field is required.');
            expect(store.errorStatus).toBe(422);

            api.post.mockRejectedValue(httpError(500));
            await expect(store.createJob({})).rejects.toThrow();
            expect(store.error).toBe('Failed to create job');
        });
    });
});
