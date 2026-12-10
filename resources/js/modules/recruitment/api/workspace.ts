import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';
import type {
    EmployerAddCandidateSearchListMembers, EmployerCandidateSearchListResponse, EmployerCreateCandidateSearchList,
    EmployerFavoriteCandidatesPage, EmployerSavedSearchRequest, EmployerSavedSearchResponse,
} from '@/types/openapi.generated';

export const saveCandidateFavorite = (candidate: number, options?: RequestOptions) =>
    employerApi.put(`/favorite-candidates/${candidate}`, undefined, options);

export const removeCandidateFavorite = (candidate: number, options?: RequestOptions) =>
    employerApi.delete(`/favorite-candidates/${candidate}`, options);

export const saveCandidateSearch = (input: EmployerSavedSearchRequest, options?: RequestOptions) =>
    employerApi.post<EmployerSavedSearchResponse>('/saved-searches', input, options);

export const loadSavedCandidateSearch = (search: string, options?: RequestOptions) =>
    employerApi.get<EmployerSavedSearchResponse>(`/saved-searches/${search}`, options);

export const removeSavedCandidateSearch = (search: number, options?: RequestOptions) =>
    employerApi.delete(`/saved-searches/${search}`, options);

export const findCompanyCandidates = (options?: RequestOptions) =>
    employerApi.get<EmployerFavoriteCandidatesPage>('/candidate-search', options);

export const createCandidateList = (input: EmployerCreateCandidateSearchList, options?: RequestOptions) =>
    employerApi.post<EmployerCandidateSearchListResponse>('/candidate-lists', input, options);

export const deleteCandidateList = (list: number, options?: RequestOptions) =>
    employerApi.delete(`/candidate-lists/${list}`, options);

export const addCandidateListMembers = (list: number, input: EmployerAddCandidateSearchListMembers, options?: RequestOptions) =>
    employerApi.put(`/candidate-lists/${list}/candidates`, input, options);

export const removeCandidateListMember = (list: number, candidate: number, options?: RequestOptions) =>
    employerApi.delete(`/candidate-lists/${list}/candidates/${candidate}`, options);
