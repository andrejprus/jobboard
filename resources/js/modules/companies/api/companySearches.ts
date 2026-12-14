import * as apiRoutes from '@/generated/apiRoutes';
import type { RenameSavedSearchInput, SavedJobSearchPage, SavedJobSearchResponse } from '@/types/openapi.generated';
import candidateApi from '@/api/candidate';

export type SavedCompanySearch = { id: number; title: string; filters: Record<string, unknown> };

export function listCompanySearches(page: number, signal: AbortSignal) {
    return candidateApi.get<SavedJobSearchPage>(apiRoutes.audienceCandidateCompanySearchesIndex(), { params: { page }, fresh: true, signal });
}

export function saveCompanySearch(title: string, filters: Record<string, string>) {
    return candidateApi.post<{ data: SavedCompanySearch }>(apiRoutes.audienceCandidateCompanySearchesStore(), { ...filters, title });
}

export function renameCompanySearch(id: number, input: RenameSavedSearchInput) {
    return candidateApi.patch<SavedJobSearchResponse>(apiRoutes.audienceCandidateCompanySearchesRename(id), input);
}

export function deleteCompanySearch(id: number) {
    return candidateApi.delete(apiRoutes.audienceCandidateCompanySearchesDelete(id));
}
