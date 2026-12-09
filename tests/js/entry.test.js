import { describe, it, expect, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import api from '@/services/api';
import { httpError } from './helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

describe('app.js entry', () => {
    it('mounts the SPA with pinia and the router into #app', async () => {
        api.get.mockImplementation(async (url) => {
            if (url === '/user') throw httpError(401);
            if (url === '/jobs') return { data: { data: [], meta: { current_page: 1, last_page: 1, total: 0 } } };
            throw new Error(`unexpected GET ${url}`);
        });
        document.body.innerHTML = '<div id="app"></div>';
        window.history.replaceState({}, '', '/');

        await import('@/app.js');
        await vi.dynamicImportSettled();
        await flushPromises();

        const root = document.querySelector('#app');
        expect(root.textContent).toContain('Job Board');
        // the home page rendered through the router, after the guard asked who is logged in
        expect(root.textContent).toContain('Find Your Dream Job Today');
        expect(api.get).toHaveBeenCalledWith('/user');
        expect(api.get).toHaveBeenCalledWith('/jobs', { params: { page: 1 } });
        expect(root.textContent).toContain('Log in');
    });
});
