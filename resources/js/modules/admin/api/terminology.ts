import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import type { TranslationDomain } from '@/generated/enums';

interface Result<T> { data: T }
export interface Locale { code: string; name: string; available_as_target: boolean }
export interface TermInput {
    source_locale: string;
    target_locale: string;
    source_term: string;
    preferred_translation: string;
    context: string;
    notes: string;
    alternatives: string[];
    forbidden: string[];
    is_required: boolean;
}
export type Term = Omit<TermInput, 'notes'> & { id: number; notes: string | null };
export interface TermPage extends Result<Term[]> { meta: { current_page: number; last_page: number; total: number } }
export interface MemorySearch {
    target_locale: string;
    source_text: string;
    domain: TranslationDomain | null;
    include_similar?: boolean;
}
interface MemoryText {
    key: string;
    domain: TranslationDomain;
    source_text: string;
    target_text: string;
}
export type MemoryRow = MemoryText & ({ match?: never; score?: never } | { match: 'exact' | 'similar'; score: number });

export const terminologyApi = {
    languages: (signal: AbortSignal) => adminApi.get<Result<Locale[]>>(apiRoutes.audienceAdminTranslationTerminologyLanguages(), { signal, cache: false }),
    glossary: (params: { target_locale: string; q?: string; source_key?: string; page: number }, signal: AbortSignal) =>
        adminApi.get<TermPage>(apiRoutes.audienceAdminTranslationTerminologyGlossary(), { params, signal, cache: false }),
    memory: (input: MemorySearch, signal: AbortSignal) =>
        adminApi.post<Result<MemoryRow[]>>(apiRoutes.audienceAdminTranslationTerminologyMemory(), input, { signal }),
    save: (input: TermInput, id: number | null) => id === null
        ? adminApi.post<Result<Term>>(apiRoutes.audienceAdminTranslationTerminologyStore(), input)
        : adminApi.patch<Result<Term>>(apiRoutes.audienceAdminTranslationTerminologyUpdate(id), input),
    remove: (id: number) => adminApi.delete(apiRoutes.audienceAdminTranslationTerminologyDestroy(id)),
};
