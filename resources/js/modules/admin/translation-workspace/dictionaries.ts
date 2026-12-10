import { adminApi } from '@/api/admin';
import type { RequestOptions } from '@/api/client';
import { DictionaryTranslationField } from '@/generated/enums';
import type { EditRequest, Transition, TranslationRevision, TranslationRow, workspaceApi } from './api';

interface Response<T> {
    data: T;
}

interface Page<T> extends Response<T[]> {
    meta: { current_page: number; last_page: number; total: number };
}

export type DictionaryField = DictionaryTranslationField;
type NameField = typeof DictionaryTranslationField.Name;
type DictionaryFields = Record<NameField, TranslationRow> & Partial<Record<Exclude<DictionaryField, NameField>, TranslationRow>>;

interface DictionaryKind {
    id: string;
    fields: DictionaryField[];
}

export interface DictionaryLocale {
    code: string;
    name: string;
    is_default: boolean;
}

interface DictionaryMetadata {
    kinds: DictionaryKind[];
    locales: DictionaryLocale[];
}

export interface DictionaryEntry {
    id: number;
    code: string;
    name: string;
    parent_id: number | null;
    parent_kind: string | null;
    fields: DictionaryFields;
}

export interface DictionaryTarget {
    kind: string;
    entry: number;
    field: DictionaryField;
}

export interface TranslationEditorAdapter {
    history: typeof workspaceApi.history;
    save: (...args: Parameters<typeof workspaceApi.save>) => Promise<Response<TranslationRevision | TranslationRow>>;
    transition: (...args: Parameters<typeof workspaceApi.transition>) => Promise<Response<TranslationRevision | TranslationRow>>;
}

type DictionaryEdit = Omit<EditRequest, 'key'>;

const path = '/translation-workspace/dictionaries';
const kindPath = (kind: string) => `${path}/${encodeURIComponent(kind)}` as const;
const fieldPath = ({ kind, entry, field }: DictionaryTarget) => `${kindPath(kind)}/${entry}/${field}` as const;

export const dictionaryTranslationApi = {
    metadata: (signal: AbortSignal) => adminApi.get<Response<DictionaryMetadata>>(path, { signal, cache: false }),
    entries: (kind: string, params: { locale: string; q?: string; page: number }, signal: AbortSignal) =>
        adminApi.get<Page<DictionaryEntry>>(kindPath(kind), { params, signal, cache: false }),
    history: (target: DictionaryTarget, locale: string, page: number, signal: AbortSignal) =>
        adminApi.get<Page<TranslationRevision>>(`${fieldPath(target)}/history`, { params: { locale, page }, signal, cache: false }),
    save: (target: DictionaryTarget, request: DictionaryEdit & { text: string }, options: RequestOptions) =>
        adminApi.put<Response<TranslationRow>>(fieldPath(target), request, options),
    transition: (target: DictionaryTarget, action: Transition, request: DictionaryEdit & { restore_revision?: number }, options: RequestOptions) =>
        adminApi.post<Response<TranslationRow>>(`${fieldPath(target)}/${action}`, request, options),
};

export const dictionaryFieldLabels: Record<DictionaryField, string> = {
    [DictionaryTranslationField.Name]: 'common.ui.name',
    [DictionaryTranslationField.Description]: 'candidate.profile.description',
};
