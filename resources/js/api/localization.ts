import api from './client';
import type { ApiEnvelope } from '@/types/api';

interface ManagedLanguage {
    code: string;
    direction?: 'ltr' | 'rtl';
    is_default?: boolean;
}

interface TranslationGroupRevision {
    group: string;
    revision: string;
}

export const localizationApi = {
    languages: (page: number, signal: AbortSignal) =>
        api.get<ApiEnvelope<ManagedLanguage[]>>('/v1/public/languages', { signal, timeout: 5000, params: page === 1 ? undefined : { page } }),
    translations: (code: string, groups: string[], signal: AbortSignal, fresh = false) =>
        api.get<ApiEnvelope<{ groups?: string[]; entries: Record<string, string>; group_revisions?: TranslationGroupRevision[] }>>(`/v1/public/translations/${encodeURIComponent(code)}`, { signal, timeout: 5000, params: { groups }, fresh }),
    manifest: (code: string, groups: string[], signal: AbortSignal) =>
        api.get<ApiEnvelope<{ groups: TranslationGroupRevision[] }>>(`/v1/public/translations-manifest/${encodeURIComponent(code)}`, { signal, timeout: 5000, params: { groups }, fresh: true }),
};
