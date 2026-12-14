import { trackRead, trackRequest } from './pendingAction';
import * as apiRoutes from '@/generated/apiRoutes';
import { hasUnsafeUrlCharacters } from '@/utils/url';
import axios, { AxiosHeaders } from 'axios';
import type { AxiosAdapter, AxiosRequestConfig, AxiosResponse } from 'axios';
import type { App } from 'vue';
import { ApiError, asApiError } from './errors';

export interface RequestOptions extends AxiosRequestConfig<unknown> {
    cache?: boolean;
    fresh?: boolean;
}

export type HttpResult<T> = Pick<AxiosResponse<T, unknown>, 'data' | 'status' | 'headers'>;
type Adapter = AxiosRequestConfig['adapter'];
const requestIdHeader = 'X-Request-ID';
const csrfPath = apiRoutes.sanctumCsrfCookie();
const safeMethods = new Set(['get', 'head', 'options']);
const requestIds = /^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/;
const guestAccountAction = /^\/v1\/auth\/(?:login|register(?:\/(?:candidate|employer))?|forgot-password|reset-password)$/;
const freshPrivateReads = [
    /^\/v1\/(?:public|employer)\/candidates(?:\/|$)/,
    /^\/v1\/employer\/(?:candidate-search|talent-pool)(?:\/|$)/,
    /^\/v1\/employer\/(?:dashboard|favorite-candidates|saved-searches|offers)(?:\/|$)/,
    /^\/(?:v1\/employer\/)?jobs\/[^/]+\/matches$/,
    /^\/v1\/candidate\/(?:privacy|recommendations)(?:\/|$)/,
    /^\/candidates$/,
];
const queryRuntime = () => import('./queryRuntime');

// Firefox can report an unhandled rejection when an aborted XHR hands a
// CanceledError back through Axios' nested Promise.reject. Normalize it at
// the transport boundary while keeping the original AbortSignal on the request.
// The document keeps no-referrer for verification and reset links, even after
// a Vue transition. Sanctum needs the origin on subsequent first-party reads.
const privateDocument = typeof location !== 'undefined' && /^\/(?:email\/verified|reset-password)(?:\/|$)/u.test(location.pathname);
const transport = axios.getAdapter(axios.defaults.adapter!);
const abortableTransport: AxiosAdapter = async (config) => {
    try {
        if (privateDocument && config.method === 'get' && typeof fetch === 'function') {
            return await axios.getAdapter('fetch')({
                ...config, fetchOptions: {
                    ...config.fetchOptions, mode: 'same-origin', referrerPolicy: 'same-origin', referrer: location.origin + '/',
                },
            });
        }
        return await transport(config);
    } catch (reason) {
        if (config.signal?.aborted && axios.isCancel(reason)) throw new ApiError('cancelled');
        throw reason;
    }
};

const http = axios.create({
    adapter: abortableTransport,
    baseURL: '/api',
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
    withCredentials: true,
    withXSRFToken: true,
    timeout: 25_000,
    transitional: { clarifyTimeoutError: true },
});

let sequence = 0;
let locale = '';
let principal: string | number | null = null;
let scope = 0;
let revision = 0;
let csrfStale = false;
let csrfRequest: Promise<HttpResult<unknown>> | undefined;
let verifyingSession: Promise<void> | undefined;
let onSessionExpired: (() => void) | null = null;

export const setApiLocale = (localeCode: string) => { locale = localeCode; };
export const getApiLocale = () => locale;
export const setSessionExpiredHandler = (handler: (() => void) | null) => { onSessionExpired = handler; };

export function setApiSession(id: string | number | null, force = false) {
    if (!force && principal === id) return;
    principal = id;
    const previous = scope++;
    revision = 0;
    csrfRequest = undefined;
    const changedScope = scope;
    void queryRuntime().then(({ forget, forgetSession }) => {
        if (scope === changedScope) forgetSession();
        else forget(previous);
    });
}

export async function installQuery(app: App) {
    const { install } = await queryRuntime();
    install(app);
}

function expireSession(expected: number) {
    if (principal === null || scope !== expected) return;
    setApiSession(null);
    onSessionExpired?.();
}

function hasCsrfCookie() {
    return typeof document !== 'undefined' && /(?:^|;\s*)XSRF-TOKEN=/.test(document.cookie);
}

function ensureCsrf(adapter?: Adapter) {
    if (!csrfRequest) {
        const requestScope = scope;
        const pending = http.get<unknown>(apiRoutes.sanctumCsrfCookie(), { baseURL: '', adapter }).then((response) => {
            if (requestScope === scope) csrfStale = false;
            return result(response);
        }).finally(() => {
            if (csrfRequest === pending) csrfRequest = undefined;
        });
        csrfRequest = pending;
    }
    return csrfRequest;
}

function verifyAfterCsrfFailure(adapter?: Adapter) {
    if (principal === null || verifyingSession) return;
    const requestScope = scope;
    verifyingSession = http.get(apiRoutes.legacyAuthUser(), { adapter }).then(() => undefined, (problem: unknown) => {
        const error = asApiError(problem);
        if (error.status === 401 || error.code === 'account_suspended') expireSession(requestScope);
    }).finally(() => { verifyingSession = undefined; });
}

http.interceptors.request.use(async (config) => {
    const requestScope = scope;
    const url = config.url ?? '';
    if (!/^\/(?!\/)/.test(url) || hasUnsafeUrlCharacters(url) || (config.baseURL !== '/api' && !(url === csrfPath && config.baseURL === ''))) {
        throw new ApiError('network', undefined, 'invalid_request_url');
    }

    const suppliedId = config.headers.get(requestIdHeader);
    if (typeof suppliedId !== 'string' || !requestIds.test(suppliedId)) {
        const id = globalThis.crypto?.randomUUID?.() ?? `web-${Date.now().toString(36)}-${(++sequence).toString(36)}`;
        config.headers.set(requestIdHeader, id);
    }
    if (locale && !config.headers.has('Accept-Language')) config.headers.set('Accept-Language', locale);
    if (!safeMethods.has(config.method ?? 'get') && (csrfStale || !hasCsrfCookie())) await ensureCsrf(config.adapter);
    if (requestScope !== scope) throw new ApiError('cancelled');
    return config;
});

function result<T>(response: AxiosResponse<T, unknown>): HttpResult<T> {
    return { data: response.data, headers: response.headers, status: response.status };
}

function requestError(error: unknown, url: string, context: number, adapter?: Adapter): never {
    const problem = asApiError(error);
    if (context === scope) {
        if (problem.status === 419) {
            csrfStale = true;
            if (url !== apiRoutes.legacyAuthUser()) verifyAfterCsrfFailure(adapter);
        }
        if ((problem.status === 401 || problem.code === 'account_suspended')
            && url !== apiRoutes.legacyAuthUser() && !guestAccountAction.test(url)) expireSession(context);
    }
    throw problem;
}

async function get<T = unknown>(url: string, options: RequestOptions = {}): Promise<HttpResult<T>> {
    const address = url.split('?')[0];
    const requestScope = scope;
    const { cache, fresh, signal, ...config } = options;
    const requestLocale = locale;
    const headers = new AxiosHeaders();
    for (const [name, value] of Object.entries(config.headers ?? {})) {
        if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean' || value === null) headers.set(name, value);
        else if (Array.isArray(value) && value.every((part) => typeof part === 'string')) headers.set(name, value);
    }
    if (requestLocale && !headers.has('Accept-Language')) headers.set('Accept-Language', requestLocale);
    if (address === csrfPath && config.baseURL === '') {
        try {
            return await ensureCsrf(config.adapter) as HttpResult<T>;
        } catch (error) {
            return requestError(error, address, requestScope, config.adapter);
        }
    }
    async function send(requestSignal?: AxiosRequestConfig['signal']) {
        try {
            const response = await http.get<T, AxiosResponse<T, unknown>, unknown>(url, { ...config, headers, signal: requestSignal });
            if (requestScope !== scope) throw new ApiError('cancelled');
            return result(response);
        } catch (error) {
            return requestError(error, address, requestScope, config.adapter);
        }
    }

    if (cache === false || freshPrivateReads.some((pattern) => pattern.test(address)) || address === csrfPath || address === apiRoutes.legacyAuthUser()
        || address.startsWith('/v1/public/translations/') || address === apiRoutes.audiencePublicLanguagesIndex()
        || (config.responseType && config.responseType !== 'json')) return send(signal);

    const key = ['api', requestScope, revision, requestLocale, url, config.params ?? null, headers.toJSON()];
    const { read } = await queryRuntime();
    if (scope !== requestScope) throw new ApiError('cancelled');
    const response = await read(key, send, signal instanceof AbortSignal ? signal : undefined,
        fresh ?? (/\/(?:messages|notifications)(?:\/|$)/.test(address) || address.startsWith('/conversations')));
    if (scope !== requestScope) throw new ApiError('cancelled');
    return { ...response, data: structuredClone(response.data) };
}

async function mutate<T>(method: 'post' | 'put' | 'patch' | 'delete', url: string, data?: unknown, config: RequestOptions = {}): Promise<HttpResult<T>> {
    const requestScope = scope;
    const { write, invalidate } = await queryRuntime();
    if (scope !== requestScope || config.signal?.aborted) throw new ApiError('cancelled');

    return write(async () => {
        try {
            const timeout = config.timeout ?? (data instanceof FormData || config.responseType === 'blob' ? 120_000 : http.defaults.timeout);
            const response = await http.request<T, AxiosResponse<T, unknown>, unknown>({ ...config, timeout, data, method, url });
            if (scope !== requestScope) throw new ApiError('cancelled');
            revision += 1;
            await invalidate(requestScope);
            if (scope !== requestScope) throw new ApiError('cancelled');
            return result(response);
        } catch (error) {
            return requestError(error, url.split('?')[0], requestScope, config.adapter);
        }
    });
}

const api = {
    defaults: http.defaults,
    getUri: http.getUri.bind(http),
    get: <T = unknown>(url: string, options?: RequestOptions) => trackRead(get<T>(url, options)),
    post: <T = unknown>(url: string, data?: unknown, config?: RequestOptions) => trackRequest(mutate<T>('post', url, data, config)),
    put: <T = unknown>(url: string, data?: unknown, config?: RequestOptions) => trackRequest(mutate<T>('put', url, data, config)),
    patch: <T = unknown>(url: string, data?: unknown, config?: RequestOptions) => trackRequest(mutate<T>('patch', url, data, config)),
    delete: <T = unknown>(url: string, config?: RequestOptions) => trackRequest(mutate<T>('delete', url, config?.data, config)),
};

export default api;
