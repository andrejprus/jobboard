import api from './client';
import type { ApiEnvelope } from '@/types/api';

interface ManagedLanguage {
    code: string;
    direction?: 'ltr' | 'rtl';
    is_default?: boolean;
}

export const localizationApi = {
    languages: (page: number, signal: AbortSignal) =>
        api.get<ApiEnvelope<ManagedLanguage[]>>('/v1/public/languages', { signal, timeout: 5000, params: page === 1 ? undefined : { page } }),
    translations: (code: string, groups: string[], signal: AbortSignal) =>
        api.get<ApiEnvelope<{ groups?: string[]; entries: Record<string, string> }>>(`/v1/public/translations/${encodeURIComponent(code)}`, { signal, timeout: 5000, params: { groups } }),
};
