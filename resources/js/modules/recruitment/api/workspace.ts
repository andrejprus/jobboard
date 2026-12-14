import * as apiRoutes from '@/generated/apiRoutes';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';
import type {
    EmployerAddCandidateSearchListMembers, EmployerCandidateSearchListResponse, EmployerCreateCandidateSearchList,
    EmployerCandidateSearchPage, EmployerSavedSearchRequest, EmployerSavedSearchResponse, RenameCandidateSearchInput,
} from '@/types/openapi.generated';

export const saveCandidateFavorite = (candidate: number, options?: RequestOptions) =>
    employerApi.put(apiRoutes.audienceEmployerFavoriteCandidatesStore(candidate), undefined, options);

export const removeCandidateFavorite = (candidate: number, options?: RequestOptions) =>
    employerApi.delete(apiRoutes.audienceEmployerFavoriteCandidatesDestroy(candidate), options);

export const saveCandidateSearch = (input: EmployerSavedSearchRequest, options?: RequestOptions) =>
    employerApi.post<EmployerSavedSearchResponse>(apiRoutes.audienceEmployerSavedSearchesStore(), input, options);

export const loadSavedCandidateSearch = (search: string, options?: RequestOptions) =>
    employerApi.get<EmployerSavedSearchResponse>(apiRoutes.audienceEmployerSavedSearchesShow(search), options);

export const renameSavedCandidateSearch = (search: number, input: RenameCandidateSearchInput, options?: RequestOptions) =>
    employerApi.patch<EmployerSavedSearchResponse>(apiRoutes.audienceEmployerSavedSearchesRename(search), input, options);

export const removeSavedCandidateSearch = (search: number, options?: RequestOptions) =>
    employerApi.delete(apiRoutes.audienceEmployerSavedSearchesDestroy(search), options);

export const findCompanyCandidates = (options?: RequestOptions) =>
    employerApi.get<EmployerCandidateSearchPage>(apiRoutes.audienceEmployerCandidateSearch(), options);

export const createCandidateList = (input: EmployerCreateCandidateSearchList, options?: RequestOptions) =>
    employerApi.post<EmployerCandidateSearchListResponse>(apiRoutes.audienceEmployerCandidateListsStore(), input, options);

export const deleteCandidateList = (list: number, options?: RequestOptions) =>
    employerApi.delete(apiRoutes.audienceEmployerCandidateListsDestroy(list), options);

export const addCandidateListMembers = (list: number, input: EmployerAddCandidateSearchListMembers, options?: RequestOptions) =>
    employerApi.put(apiRoutes.audienceEmployerCandidateListsMembersStore(list), input, options);

export const removeCandidateListMember = (list: number, candidate: number, options?: RequestOptions) =>
    employerApi.delete(apiRoutes.audienceEmployerCandidateListsMembersDestroy(list, candidate), options);
