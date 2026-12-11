import { describe, it, expect, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import api from '@/api/client';
import { httpError } from './helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

describe('app.js entry', () => {
    it('mounts the SPA with pinia and the router into #app', async () => {
        api.get.mockImplementation(async (url) => {
            if (url === '/user') throw httpError(401);
            if (url === '/v1/public/home') return { data: { data: { total_jobs: 0, latest_jobs: [], categories: [], companies: [], cities: [] } } };
            if (url.startsWith('/v1/public/references/')) return { data: { data: [] } };
            throw new Error(`unexpected GET ${url}`);
        });
        document.body.innerHTML = '<div id="app"></div>';
        window.history.replaceState({}, '', '/');

        await import('@/app.js');
        await vi.dynamicImportSettled();
        await flushPromises();

        const root = document.querySelector('#app');
        expect(root.textContent).toContain('Portal Fixture');
        // the home page rendered through the router, after the guard asked who is logged in
        expect(root.textContent).toContain('Find your next job');
        expect(api.get).toHaveBeenCalledWith('/user');
        expect(api.get).toHaveBeenCalledWith('/v1/public/home', { signal: expect.any(AbortSignal), fresh: false });
        expect(root.textContent).toContain('Log in');
    });
});
