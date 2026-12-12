import * as apiRoutes from '@/generated/apiRoutes';
import api from './client';
import type { LocaleDirection } from '@/generated/enums';
import type { ApiEnvelope } from '@/types/api';

export interface ManagedLanguage {
    code: string;
    name: string;
    native_name?: string;
    direction?: LocaleDirection;
    is_default?: boolean;
}

interface TranslationGroupRevision {
    group: string;
    revision: string;
}

export const localizationApi = {
    languages: (page: number, signal: AbortSignal) =>
        api.get<ApiEnvelope<ManagedLanguage[]>>(apiRoutes.audiencePublicLanguagesIndex(), { signal, timeout: 5000, params: page === 1 ? undefined : { page } }),
    translations: (code: string, groups: string[], signal: AbortSignal, fresh = false) =>
        api.get<ApiEnvelope<{ groups?: string[]; disabled_icons?: string[]; entries: Record<string, string>; group_revisions?: TranslationGroupRevision[]; plural_locales?: Record<string, string> }>>(apiRoutes.audiencePublicTranslationsShow(code), { signal, timeout: 5000, params: { groups }, fresh }),
    manifest: (code: string, groups: string[], signal: AbortSignal) =>
        api.get<ApiEnvelope<{ groups: TranslationGroupRevision[] }>>(apiRoutes.audiencePublicTranslationsManifest(code), { signal, timeout: 5000, params: { groups }, fresh: true }),
};
