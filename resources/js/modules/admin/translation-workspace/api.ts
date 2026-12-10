import { adminApi } from '@/api/admin';
import type { RequestOptions } from '@/api/client';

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
    needs_review: number;
    approved: number;
    published: number;
    outdated: number;
    rejected: number;
    enum_missing: number;
}

export interface Overview {
    total_keys: number;
    active_languages: number;
    inactive_languages: number;
    groups: string[];
    domains: string[];
    languages: TranslationLanguage[];
}

export interface TranslationRow {
    key: string;
    locale: string;
    group: string;
    domain: string;
    source_text: string;
    text: string | null;
    status: string;
    revision: number;
    source: string | null;
    comment: string | null;
    updated_at: string | null;
    updated_by: number | null;
    reviewed_by: number | null;
    published_at: string | null;
}

export interface TranslationRevision extends TranslationRow {
    previous_text: string | null;
    previous_status: string | null;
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

export type Transition = 'review' | 'approve' | 'reject' | 'publish' | 'restore' | 'reset';

export interface ImportResult {
    valid: number;
    invalid: number;
    issues: Record<string, string[]>;
    dry_run: boolean;
    imported: number;
}

export const workspaceApi = {
    overview: (signal: AbortSignal) =>
        adminApi.get<Result<Overview>>('/translation-workspace/overview', { signal, cache: false }),
    rows: (params: Filters, signal: AbortSignal) =>
        adminApi.get<Page<TranslationRow>>('/translation-workspace', { params, signal, cache: false }),
    history: (locale: string, key: string, page: number, signal: AbortSignal) =>
        adminApi.get<Page<TranslationRevision>>('/translation-workspace/history', { params: { locale, key, page }, signal, cache: false }),
    save: (request: EditRequest & { text: string }, options: RequestOptions) =>
        adminApi.put<Result<TranslationRow>>('/translation-workspace/drafts', request, options),
    transition: (action: Transition, request: EditRequest & { restore_revision?: number }, options: RequestOptions) =>
        adminApi.post<Result<TranslationRow>>(`/translation-workspace/${action}`, request, options),
    importDrafts: (locale: string, entries: Record<string, string>, dryRun: boolean, options: RequestOptions) =>
        adminApi.post<Result<ImportResult>>('/translation-workspace/import', { locale, entries, dry_run: dryRun }, options),
    published: (locale: string, options: RequestOptions) =>
        adminApi.get<Result<{ entries: Record<string, string>; version: number }>>(`/translations/${encodeURIComponent(locale)}`, { ...options, cache: false }),
};
