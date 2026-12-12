import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import { employerApi } from '@/api/employer';
import { loadReferencePage } from '@/api/references';
import type { ProfessionReviewInput, ProfessionSuggestionInput, ProfessionSuggestionPage, ProfessionSuggestionResponse } from '@/types/openapi.generated';

export const submitProfessionSuggestion = (companyId: number, input: ProfessionSuggestionInput, signal: AbortSignal) =>
    employerApi.post<ProfessionSuggestionResponse>(apiRoutes.audienceEmployerProfessionSuggestionsStore(), input, {
        params: { company_id: companyId }, signal,
    });

export const lookupSuggestedProfession = (name: string, locale: string, signal: AbortSignal) =>
    loadReferencePage('professions', { params: { q: name, locale, per_page: 5 }, signal });

export const listProfessionSuggestions = (status: string, page: number, signal: AbortSignal) =>
    adminApi.get<ProfessionSuggestionPage>(apiRoutes.audienceAdminProfessionSuggestionsIndex(), {
        params: { status, page }, signal, cache: false,
    });

export const reviewProfessionSuggestion = (id: number, input: ProfessionReviewInput, signal: AbortSignal) =>
    adminApi.patch<ProfessionSuggestionResponse>(apiRoutes.audienceAdminProfessionSuggestionsUpdate(id), input, { signal });
