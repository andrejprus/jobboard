import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import type { RequestOptions } from '@/api/client';
import type { IconName } from '@/components/icons/registry';
import type { TranslationDomain, TranslationExchangeFormat, TranslationSource, TranslationStatus, TranslationTransition } from '@/generated/enums';

interface Result<T> {
    data: T;
}

interface Page<T> extends Result<T[]> {
    meta: { current_page: number; last_page: number; total: number };
}

export interface TranslationLanguage {
    code: string;
    name: string;
    active: boolean;
    is_default: boolean;
    total: number;
    translated: number;
    missing: number;
    draft: number;
    machine_translated: number;
    needs_review: number;
    approved: number;
    published: number;
    outdated: number;
    rejected: number;
    enum_missing: number;
    coverage: Record<string, { total: number; translated: number }>;
}

export interface Overview {
    total_keys: number;
    active_languages: number;
    inactive_languages: number;
    groups: string[];
    domains: TranslationDomain[];
    languages: TranslationLanguage[];
}

export interface TranslationRow {
    key: string;
    locale: string;
    group: string;
    domain: TranslationDomain;
    namespace?: string | null;
    source_locale?: string | null;
    source_text: string;
    source_hash?: string;
    message_format?: string;
    usage_locations?: { file: string; line: number; kind: string }[];
    reference_status?: string;
    text: string | null;
    published_text: string | null;
    status: TranslationStatus;
    revision: number;
    source: TranslationSource | null;
    comment: string | null;
    updated_at: string | null;
    updated_by: number | null;
    reviewed_by: number | null;
    published_at: string | null;
}

export interface TranslationRevision extends Omit<TranslationRow, 'group' | 'domain' | 'source_text' | 'published_text'> {
    previous_text: string | null;
    previous_status: TranslationStatus | null;
    author?: { id: number; name: string; avatar_url?: string } | null;
}

export interface EnumGroup {
    group: string;
    module: string;
    class: string;
}

interface EnumCase {
    name: string;
    value: string | number;
    translation_key: string;
    description_key: string | null;
    color: string;
    icon: IconName | null;
    public: boolean;
    label: string | null;
    description: string | null;
    status: TranslationStatus;
    missing_languages: string[];
    translated_languages: number;
    total_languages: number;
}

interface EnumGroupDetails extends EnumGroup {
    cases: EnumCase[];
}

export interface Filters {
    locale: string;
    q?: string;
    domain?: string;
    group?: string;
    status?: string;
    page?: number;
    per_page?: number;
}

export interface EditRequest {
    locale: string;
    key: string;
    expected_revision: number;
    comment?: string;
}

export interface CsvColumnMapping {
    keyColumn: string;
    textColumn: string;
}

export type Transition = TranslationTransition;
export type BulkTransition = Exclude<Transition, typeof TranslationTransition.Restore>;

export interface ImportResult {
    valid: number;
    invalid: number;
    issues: Record<string, string[]>;
    dry_run: boolean;
    imported: number;
}

export const workspaceApi = {
    overview: (signal: AbortSignal) =>
        adminApi.get<Result<Overview>>(apiRoutes.audienceAdminTranslationWorkspaceOverview(), { signal, cache: false }),
    enumGroups: (locale: string, signal: AbortSignal) =>
        adminApi.get<Result<EnumGroup[]>>(apiRoutes.audienceAdminTranslationWorkspaceEnumsIndex(), { params: { locale }, signal, cache: false }),
    enumCases: (locale: string, group: string, signal: AbortSignal) =>
        adminApi.get<Result<EnumGroupDetails>>(apiRoutes.audienceAdminTranslationWorkspaceEnumsShow(group), { params: { locale }, signal, cache: false }),
    rows: (params: Filters, signal: AbortSignal) =>
        adminApi.get<Page<TranslationRow>>(apiRoutes.audienceAdminTranslationWorkspaceIndex(), { params, signal, cache: false }),
    history: (locale: string, key: string, page: number, signal: AbortSignal) =>
        adminApi.get<Page<TranslationRevision>>(apiRoutes.audienceAdminTranslationWorkspaceHistory(), { params: { locale, key, page }, signal, cache: false }),
    save: (request: EditRequest & { text: string }, options: RequestOptions) =>
        adminApi.put<Result<TranslationRevision>>(apiRoutes.audienceAdminTranslationWorkspaceDraft(), request, options),
    transition: (action: Transition, request: EditRequest & { restore_revision?: number }, options: RequestOptions) =>
        adminApi.post<Result<TranslationRevision>>(apiRoutes.audienceAdminTranslationWorkspaceTransition(action), request, options),
    bulk: (locale: string, transition: BulkTransition, items: Omit<EditRequest, 'locale' | 'comment'>[], options: RequestOptions) =>
        adminApi.post<Result<TranslationRevision[]>>(apiRoutes.audienceAdminTranslationWorkspaceBulk(), { locale, transition, items }, options),
    importDrafts: (locale: string, entries: Record<string, string>, dryRun: boolean, options: RequestOptions) =>
        adminApi.post<Result<ImportResult>>(apiRoutes.audienceAdminTranslationWorkspaceImport(), { locale, entries, dry_run: dryRun }, options),
    importFile(locale: string, format: TranslationExchangeFormat, file: File, dryRun: boolean, options: RequestOptions, columns?: CsvColumnMapping) {
        const body = new FormData();
        body.set('locale', locale);
        body.set('format', format);
        body.set('file', file);
        body.set('dry_run', dryRun ? '1' : '0');
        if (columns) {
            body.set('key_column', columns.keyColumn);
            body.set('text_column', columns.textColumn);
        }
        return adminApi.post<Result<ImportResult>>(apiRoutes.audienceAdminTranslationWorkspaceExchangeImport(), body, options);
    },
    published: (locale: string, options: RequestOptions) =>
        adminApi.get<Result<{ entries: Record<string, string>; version: number }>>(apiRoutes.audienceAdminTranslationWorkspaceExport(), {
            ...options, params: { locale }, cache: false,
        }),
    exportFile: (locale: string, format: TranslationExchangeFormat, group: string, options: RequestOptions) =>
        adminApi.get<Blob>(apiRoutes.audienceAdminTranslationWorkspaceExchangeExport(), {
            ...options, params: { locale, format, ...(group && { group }) }, responseType: 'blob', cache: false,
        }),
};
