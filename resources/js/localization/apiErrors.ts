import { useLanguageStore } from '@/stores/language';
import type { ApiErrorResponse } from '@/types/api';
import { ApiError } from '@/api/errors';

export function errorMessage(error: unknown, fallback?: string): string {
    const response = error && typeof error === 'object' && 'response' in error ? error.response : undefined;
    const data = response && typeof response === 'object' && 'data' in response ? response.data : undefined;
    const body = data && typeof data === 'object' ? data as ApiErrorResponse : undefined;
    const message = body?.message ?? body?.error?.message;
    if (typeof message === 'string' && message) return message;
    if (response && fallback) return fallback;

    const { text } = useLanguageStore();
    if (error instanceof ApiError && error.kind === 'timeout') return text('errors.timeout');
    return response ? text('errors.genericFailure') : text('errors.networkUnavailable');
}
