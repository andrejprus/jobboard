import { isAxiosError } from 'axios';

type ErrorKind = 'http' | 'network' | 'timeout' | 'cancelled';
type Fields = Record<string, string[]>;

function object(value: unknown): Record<string, unknown> | undefined {
    return value !== null && typeof value === 'object' && !Array.isArray(value) ? Object.fromEntries(Object.entries(value)) : undefined;
}

function text(value: unknown): string | undefined {
    return typeof value === 'string' && value.trim() ? value : undefined;
}

function fields(value: unknown): Fields {
    return Object.fromEntries(Object.entries(object(value) ?? {}).flatMap(([field, messages]) => {
        const notes = (Array.isArray(messages) ? messages : [messages]).filter((item): item is string => text(item) !== undefined);
        return notes.length ? [[field, notes]] : [];
    }));
}

function problem(body: unknown) {
    const data = object(body);
    const error = object(data?.error);
    return {
        data,
        message: text(data?.message) ?? text(error?.message),
        code: text(error?.code),
        errors: fields(data?.errors ?? error?.details),
    };
}

export class ApiError extends Error {
    constructor(
        readonly kind: ErrorKind,
        readonly status: number | undefined = undefined,
        readonly code: string | undefined = undefined,
        readonly requestId: string | undefined = undefined,
        message?: string,
        readonly validation: Fields = {},
        readonly response?: { status: number; data: Record<string, unknown> },
    ) {
        super(message ?? code ?? kind);
        this.name = 'ApiError';
    }
}

export function asApiError(error: unknown): ApiError {
    if (error instanceof ApiError) return error;
    if (error instanceof DOMException && error.name === 'AbortError') return new ApiError('cancelled');
    if (!isAxiosError<unknown, unknown>(error)) return new ApiError('network');
    const configHeaders = error.config?.headers;
    const fallbackId = text(configHeaders?.get('X-Request-ID'));
    if (error.code === 'ERR_CANCELED') return new ApiError('cancelled', undefined, error.code, fallbackId);
    if (!error.response) {
        const timeout = error.code === 'ETIMEDOUT' || error.code === 'ECONNABORTED';
        return new ApiError(timeout ? 'timeout' : 'network', undefined, error.code, fallbackId);
    }
    const { status, headers } = error.response;
    const { data, message, code, errors } = problem(error.response.data);
    const requestId = text(headers['x-request-id']) ?? fallbackId;
    const validation = status === 422 ? errors : {};
    return new ApiError('http', status, text(headers['x-error-code']) ?? code, requestId, message, validation, {
        status,
        data: { ...data, ...(message ? { message } : {}), ...(status === 422 ? { errors: validation } : {}) },
    });
}

export function apiValidationErrors(error: unknown): Fields {
    if (error instanceof ApiError) return error.validation;
    const response = object(object(error)?.response);
    return response?.status === 422 ? problem(response.data).errors : {};
}

export function readFailure(error: unknown, online = typeof navigator === 'undefined' || navigator.onLine) {
    const response = object(object(error)?.response);
    const status = error instanceof ApiError ? error.status : response?.status;
    if (status === 401 || status === 403) return { state: 'forbidden', retain: false } as const;
    if (status === 404 || status === 410) return { state: 'not-found', retain: false } as const;
    if (status === undefined && !online) return { state: 'offline', retain: true } as const;
    const transient = error instanceof ApiError
        ? error.kind === 'network' || error.kind === 'timeout'
        : isAxiosError(error) && !error.response && error.code !== 'ERR_CANCELED';
    const retain = transient || status === 408 || status === 429 || (typeof status === 'number' && status >= 500);
    return { state: 'error', retain } as const;
}
