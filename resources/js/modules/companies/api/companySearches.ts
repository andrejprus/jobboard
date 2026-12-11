import * as apiRoutes from '@/generated/apiRoutes';
import candidateApi from '@/api/candidate';

export type SavedCompanySearch = { id: number; title: string; filters: Record<string, unknown> };

export function listCompanySearches() {
    return candidateApi.get<{ data: SavedCompanySearch[] }>(apiRoutes.audienceCandidateCompanySearchesIndex());
}

export function saveCompanySearch(title: string, filters: Record<string, string>) {
    return candidateApi.post<{ data: SavedCompanySearch }>(apiRoutes.audienceCandidateCompanySearchesStore(), { ...filters, title });
}

export function deleteCompanySearch(id: number) {
    return candidateApi.delete(apiRoutes.audienceCandidateCompanySearchesDelete(id));
}
