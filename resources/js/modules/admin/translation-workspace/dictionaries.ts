import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import type { RequestOptions } from '@/api/client';
import { DictionaryTranslationField } from '@/generated/enums';
import type { DictionaryTranslationDraftInput, DictionaryTranslationEntry, DictionaryTranslationHistoryPage,
    DictionaryTranslationLocale, DictionaryTranslationOptionsResponse, DictionaryTranslationPage, DictionaryTranslationResponse,
    DictionaryTranslationTransitionInput } from '@/types/openapi.generated';
import type { Transition, TranslationRevision, TranslationRow, workspaceApi } from './api';

interface Response<T> {
    data: T;
}

export type DictionaryField = DictionaryTranslationField;
export type DictionaryLocale = DictionaryTranslationLocale;
export type DictionaryEntry = DictionaryTranslationEntry;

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

export const dictionaryTranslationApi = {
    metadata: (signal: AbortSignal) => adminApi.get<DictionaryTranslationOptionsResponse>(apiRoutes.audienceAdminTranslationWorkspaceDictionariesOptions(), { signal, cache: false }),
    entries: (kind: string, params: { locale: string; q?: string; page: number }, signal: AbortSignal) =>
        adminApi.get<DictionaryTranslationPage>(apiRoutes.audienceAdminTranslationWorkspaceDictionariesIndex(kind), { params, signal, cache: false }),
    history: (target: DictionaryTarget, locale: string, page: number, signal: AbortSignal) =>
        adminApi.get<DictionaryTranslationHistoryPage>(apiRoutes.audienceAdminTranslationWorkspaceDictionariesHistory(target.kind, target.entry, target.field), { params: { locale, page }, signal, cache: false }),
    save: (target: DictionaryTarget, request: DictionaryTranslationDraftInput, options: RequestOptions) =>
        adminApi.put<DictionaryTranslationResponse>(apiRoutes.audienceAdminTranslationWorkspaceDictionariesDraft(target.kind, target.entry, target.field), request, options),
    transition: (target: DictionaryTarget, action: Transition, request: DictionaryTranslationTransitionInput, options: RequestOptions) =>
        adminApi.post<DictionaryTranslationResponse>(apiRoutes.audienceAdminTranslationWorkspaceDictionariesTransition(target.kind, target.entry, target.field, action), request, options),
};

export const dictionaryFieldLabels: Record<DictionaryField, string> = {
    [DictionaryTranslationField.Name]: 'enums.dictionary_translation_field.name.label',
    [DictionaryTranslationField.Description]: 'enums.dictionary_translation_field.description.label',
};
