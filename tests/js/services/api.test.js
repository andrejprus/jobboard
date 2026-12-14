import { describe, it, expect, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import api from '@/api/client';
import { employerApi } from '@/api/employer';
import { safeWebUrl } from '@/components/forms/safeWebUrl';
import { audienceEmployerJobsShow, audiencePublicJobDiscoveryShow, sanctumCsrfCookie } from '@/generated/apiRoutes';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';

// Runs requests through the real axios instance with a capturing adapter (no network).
async function capture(send) {
    let seen;
    const adapter = async (config) => {
        seen = config;
        return { data: {}, status: 200, statusText: 'OK', headers: {}, config };
    };
    await send(adapter);
    return seen;
}

describe('services/api', () => {
    it('rejects raw control characters, spaces and backslashes before URL normalization', async () => {
        const adapter = vi.fn();
        for (const delimiter of ['\0', '\t', '\n', '\r', '\x1f', ' ', '\\']) {
            const path = '/jobs' + delimiter + '1';
            await expect(api.get(path, { adapter, cache: false })).rejects.toMatchObject({ code: 'invalid_request_url' });
            expect(safeWebUrl('https://example.test' + path)).toBeNull();
        }
        expect(adapter).not.toHaveBeenCalled();
        expect(safeWebUrl('https://example.test/jobs\x7f1')).toBeNull();
        expect(safeWebUrl('https://example.test/jobs%201')).toBe('https://example.test/jobs%201');
        expect(await capture((adapter) => api.get('/jobs%201', { adapter, cache: false }))).toMatchObject({ url: '/jobs%201' });
    });

    it('is configured for Sanctum SPA cookie auth on the same origin', () => {
        expect(api.defaults.baseURL).toBe('/api');
        expect(api.defaults.withCredentials).toBe(true);
        expect(api.defaults.withXSRFToken).toBe(true);
        expect(api.defaults.headers.Accept).toBe('application/json');
        expect(api.defaults.headers['X-Requested-With']).toBe('XMLHttpRequest');
        expect(api.defaults.headers.Authorization).toBeUndefined();
        expect(api.defaults.headers.common.Authorization).toBeUndefined();
    });

    it('regression: the api client sends FormData as multipart, not JSON', async () => {
        const form = new FormData();
        const file = new File(['%PDF-1.4'], 'cv.pdf', { type: 'application/pdf' });
        form.append('resume', file);
        form.append('cover_letter', 'Hello');

        const config = await capture((adapter) => api.post('/jobs/1/apply', form, { adapter }));

        // with the old forced "Content-Type: application/json" axios turned this into a JSON string
        expect(config.data).toBeInstanceOf(FormData);
        expect(config.data.get('resume')).toBe(file);
        expect(String(config.headers['Content-Type'] ?? '')).not.toContain('application/json');
        expect(config.url).toBe('/jobs/1/apply');
        expect(config.baseURL).toBe('/api');
    });

    it('resolves named API paths in cabinet requests and download links', async () => {
        const config = await capture((adapter) => employerApi.get(audienceEmployerJobsShow(15), {
            params: { company_id: 7 }, cache: false, adapter,
        }));
        expect(api.getUri(config)).toBe('/api/v1/employer/jobs/15?company_id=7');
        const discovery = audiencePublicJobDiscoveryShow('categories', 'R&D / C++');
        expect(api.getUri({ url: discovery })).toBe('/api/v1/public/job-discovery/categories/R%26D%20%2F%20C%2B%2B');
        expect(api.getUri({ url: sanctumCsrfCookie(), baseURL: '' })).toBe('/sanctum/csrf-cookie');
    });

    it('sends plain objects as JSON', async () => {
        const config = await capture((adapter) => api.post('/alerts', { name: 'PHP' }, { adapter }));
        expect(config.data).toBe('{"name":"PHP"}');
        expect(config.headers['Content-Type']).toContain('application/json');
    });

    it('encodes query params (C#, C++, R&D) instead of pasting them into the URL', async () => {
        const config = await capture((adapter) => api.get('/skills', { params: { query: 'C++ & C#' }, adapter }));
        expect(api.getUri(config)).toBe('/api/skills?query=C%2B%2B+%26+C%23');
    });

    describe('errorMessage', () => {
        it('uses the message sent by the server', () => {
            expect(errorMessage({ response: { status: 403, data: { message: 'Only employers.' } } }, 'fallback')).toBe('Only employers.');
        });

        it('falls back when the server sent no message', () => {
            setActivePinia(createPinia());
            expect(errorMessage({ response: { status: 500, data: {} } }, 'Failed to load.')).toBe('Failed to load.');
            expect(errorMessage({ response: { status: 500 } })).toBe('Something went wrong. Please try again.');
        });

        it('reports a network failure when there is no response', () => {
            setActivePinia(createPinia());
            expect(errorMessage(new Error('Network Error'), 'x')).toBe('Could not reach the server. Check your connection and try again.');
            expect(errorMessage(undefined)).toContain('Could not reach the server');
        });

        it('uses the active language for the network fallback', async () => {
            setActivePinia(createPinia());
            const message = 'Impossible de joindre le serveur. Vérifiez votre connexion et réessayez.';
            const get = vi.spyOn(api, 'get').mockResolvedValueOnce({ data: { data: [{ code: 'fr', is_default: true }] } })
                .mockResolvedValueOnce({ data: { data: { groups: ['errors'], entries: { 'errors.networkUnavailable': message } } } });
            try {
                await useLanguageStore().prepare(['errors']);
                expect(errorMessage(new Error('Network Error'))).toBe(message);
            } finally {
                get.mockRestore();
            }
        });
    });
});
