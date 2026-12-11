import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AxiosError } from 'axios';
import { createApp } from 'vue';
import { useQueryClient } from '@tanstack/vue-query';
import api, { installQuery, setApiSession, setSessionExpiredHandler } from '@/api/client';
import { ApiError, readFailure } from '@/api/errors';
import { useUploadProgress } from '@/composables/useUploadProgress';
import { validationErrors } from '@/components/forms/validationErrors';

const response = (config, data = { data: [] }) => ({ data, status: 200, statusText: 'OK', headers: {}, config });
const defer = () => Promise.withResolvers();

function fail(config, status, data = {}, headers = {}) {
    return Promise.reject(new AxiosError('Request failed', 'ERR_BAD_REQUEST', config, undefined, {
        data, status, statusText: '', headers, config,
    }));
}

describe('API transport and TanStack server state', () => {
    it('distinguishes transient reads from denials even when the browser is offline', () => {
        expect(readFailure(new ApiError('network'), false)).toEqual({ state: 'offline', retain: true });
        expect(readFailure(new ApiError('http', 503), true)).toEqual({ state: 'error', retain: true });
        expect(readFailure({ response: { status: 403 } }, false)).toEqual({ state: 'forbidden', retain: false });
        expect(readFailure(new ApiError('http', 404), true)).toEqual({ state: 'not-found', retain: false });
        expect(readFailure(new ApiError('http', 422), true)).toEqual({ state: 'error', retain: false });
    });

    it('reports transferred bytes when the total is known and resets on the next upload', async () => {
        const progress = useUploadProgress();
        const pending = defer();
        let report;
        const started = progress.send((onProgress) => {
            report = onProgress;
            return pending.promise;
        });
        expect(progress.active.value).toBe(true);
        report({ loaded: 2 });
        expect(progress.percent.value).toBeUndefined();
        report({ loaded: 2, total: 8 });
        expect(progress.percent.value).toBe(25);
        pending.resolve();
        await started;
        expect(progress.active.value).toBe(false);
        report({ loaded: 8, total: 8 });
        expect(progress.percent.value).toBe(25);
        await progress.send(async () => expect(progress.percent.value).toBeUndefined());
    });

    beforeEach(() => {
        setApiSession(null);
        setApiSession(42);
        document.cookie = 'XSRF-TOKEN=fixture; path=/';
    });
    afterEach(() => {
        setSessionExpiredHandler(null);
        setApiSession(null);
        document.cookie = 'XSRF-TOKEN=; Max-Age=0; path=/';
    });

    it('coalesces reads for the same scope and keeps another reader alive after one cancels', async () => {
        const pending = defer();
        const started = defer();
        const a = new AbortController();
        const b = new AbortController();
        const adapter = vi.fn(async (config) => {
            started.resolve(config);
            await pending.promise;
            return response(config, { data: ['fixture'] });
        });
        const first = api.get('/v1/employer/jobs', { params: { company_id: 1, page: 2 }, adapter, signal: a.signal });
        const cancelled = expect(first).rejects.toMatchObject({ kind: 'cancelled' });
        const second = api.get('/v1/employer/jobs', { params: { page: 2, company_id: 1 }, adapter, signal: b.signal });
        const config = await started.promise;
        a.abort();
        await cancelled;
        expect(config.signal.aborted).toBe(false);
        pending.resolve();
        await expect(second).resolves.toMatchObject({ data: { data: ['fixture'] } });
        expect(adapter).toHaveBeenCalledTimes(1);
        await api.get('/v1/employer/jobs', { params: { company_id: 2, page: 2 }, adapter });
        expect(adapter).toHaveBeenCalledTimes(2);
    });

    it('refreshes stale reads after writes, stays private across sessions and assigns a request ID', async () => {
        const adapter = vi.fn(async (config) => response(config));
        await api.get('/v1/candidate/resumes', { adapter });
        await api.get('/v1/candidate/resumes', { adapter });
        expect(adapter).toHaveBeenCalledTimes(1);
        const [request] = adapter.mock.calls[0];
        expect(request.headers.get('X-Request-ID')).toMatch(/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}$/);
        expect(request.timeout).toBeGreaterThan(0);
        await api.patch('/v1/candidate/resumes/27', { name: 'Updated' }, { adapter });
        await api.get('/v1/candidate/resumes', { adapter });
        setApiSession(43);
        await api.get('/v1/candidate/resumes', { adapter });
        expect(adapter).toHaveBeenCalledTimes(4);
    });

    it('drops direct query data and discards private responses that arrive after sign-out', async () => {
        const app = createApp({});
        await installQuery(app);
        const queries = app.runWithContext(() => useQueryClient());
        const privateKey = ['candidate', 'profile'];
        queries.setQueryData(privateKey, { notes: 'Session fixture' });

        const pending = defer();
        const started = defer();
        const read = api.get('/v1/candidate/resumes', {
            cache: false,
            adapter: (config) => {
                started.resolve();
                return pending.promise.then(() => response(config, { data: ['Private fixture'] }));
            },
        });
        const cancelled = expect(read).rejects.toMatchObject({ kind: 'cancelled' });
        await started.promise;
        setApiSession(null, true);
        pending.resolve();
        await cancelled;
        await vi.waitFor(() => expect(queries.getQueryData(privateKey)).toBeUndefined());
    });

    it('normalizes the versioned 422 envelope and never retries a write', async () => {
        const adapter = vi.fn((config) => fail(config, 422, {
            error: { code: 'validation_failed', message: 'Please correct the form', details: { 'form.title': ['Required'] } },
        }, { 'x-request-id': 'validated-42' }));
        try {
            await api.post('/v1/employer/job-form/drafts', { form: { title: 'Untouched' } }, { adapter });
            throw new Error('Expected validation failure');
        } catch (error) {
            expect(error).toMatchObject({ status: 422, requestId: 'validated-42', kind: 'http', code: 'validation_failed' });
            expect(validationErrors(error)).toEqual({ 'form.title': ['Required'] });
        }
        expect(adapter).toHaveBeenCalledTimes(1);
    });

    it('signals an expired signed-in session once and does not retry the protected read', async () => {
        const expired = vi.fn();
        setSessionExpiredHandler(expired);
        const adapter = vi.fn((config) => fail(config, 401));
        await expect(api.get('/v1/candidate/resumes', { adapter })).rejects.toMatchObject({ status: 401 });
        expect(expired).toHaveBeenCalledTimes(1);
        expect(adapter).toHaveBeenCalledTimes(1);
    });

    it('treats a 401 from session management as an expired session', async () => {
        const expired = vi.fn();
        setSessionExpiredHandler(expired);
        await expect(api.get('/v1/auth/sessions', { adapter: (config) => fail(config, 401) })).rejects.toMatchObject({ status: 401 });
        expect(expired).toHaveBeenCalledTimes(1);
    });

    it('reestablishes CSRF before an explicit retry and keeps a still-valid session', async () => {
        const expired = vi.fn();
        setSessionExpiredHandler(expired);
        let writes = 0;
        const adapter = vi.fn((config) => {
            if (config.method === 'patch' && ++writes === 1) return fail(config, 419, { message: 'Expired CSRF token' });
            return Promise.resolve(response(config));
        });

        const fields = { title: 'The original draft' };
        await expect(api.patch('/v1/candidate/resumes/27', fields, { adapter })).rejects.toMatchObject({ status: 419 });
        await vi.waitFor(() => expect(adapter.mock.calls.some(([config]) => config.url === '/user')).toBe(true));
        expect(writes).toBe(1);
        expect(expired).not.toHaveBeenCalled();
        await api.patch('/v1/candidate/resumes/27', fields, { adapter });
        expect(writes).toBe(2);
        expect(adapter.mock.calls.map(([config]) => config.url)).toEqual([
            '/v1/candidate/resumes/27', '/user', '/sanctum/csrf-cookie', '/v1/candidate/resumes/27',
        ]);
    });

    it('keeps a slow pre-mutation read separate from a refresh after a successful mutation', async () => {
        const start = defer();
        const old = defer();
        let reads = 0;
        const adapter = vi.fn((config) => {
            if (config.method === 'get' && ++reads === 1) {
                start.resolve();
                return old.promise.then(() => response(config, { data: ['old'] }));
            }
            return Promise.resolve(response(config, { data: ['new'] }));
        });
        const read = api.get('/v1/candidate/resumes', { adapter });
        await start.promise;
        await api.patch('/v1/candidate/resumes/27', { name: 'New' }, { adapter });
        await expect(api.get('/v1/candidate/resumes', { adapter })).resolves.toMatchObject({ data: { data: ['new'] } });
        old.resolve();
        await read;
        await expect(api.get('/v1/candidate/resumes', { adapter })).resolves.toMatchObject({ data: { data: ['new'] } });
        expect(reads).toBe(2);
    });

    it('does not let edits to an imperative view mutate the shared cache', async () => {
        const adapter = vi.fn(async (config) => response(config, { data: { digest: 'daily' } }));
        const first = await api.get('/v1/employer/settings', { adapter });
        first.data.data.digest = 'off';
        const second = await api.get('/v1/employer/settings', { adapter });
        expect(second.data.data.digest).toBe('daily');
        expect(adapter).toHaveBeenCalledTimes(1);
    });

    it('re-reads candidate discovery and profile access instead of serving previously visible data', async () => {
        let visible = true;
        const adapter = vi.fn(async (config) => response(config, { data: visible ? ['visible'] : [] }));
        const paths = ['/v1/public/candidates/10', '/v1/employer/candidates/10/resumes', '/v1/employer/candidate-search',
            '/v1/employer/jobs/1/matches', '/v1/employer/talent-pool/4', '/v1/candidate/recommendations'];

        for (const path of paths) await expect(api.get(path, { adapter })).resolves.toMatchObject({ data: { data: ['visible'] } });
        visible = false;
        for (const path of paths) await expect(api.get(path, { adapter })).resolves.toMatchObject({ data: { data: [] } });
        expect(adapter).toHaveBeenCalledTimes(paths.length * 2);
    });
});
