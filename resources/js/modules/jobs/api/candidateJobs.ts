import * as apiRoutes from '@/generated/apiRoutes';
import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import { candidateApi } from '@/api/candidate';
import type { ApiEnvelope } from '@/types/api';
import type { ApplicationSubmissionResponse, CandidateJobSearchPage, JobCardStatesResponse, RenameSavedSearchInput, SavedJobSearchPage, SavedJobSearchResponse } from '@/types/openapi.generated';

export type CandidateDiscoveryMode = 'recommendations' | 'favorites' | 'saved-matches';

export const addFavorite = (jobId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.put<ApiEnvelope<{ is_favorite: boolean }>>(apiRoutes.audienceCandidateFavoritesStore(jobId), ...request);

export const renameSavedSearch = (id: number, input: RenameSavedSearchInput) =>
    candidateApi.patch<SavedJobSearchResponse>(apiRoutes.audienceCandidateSavedSearchesRename(id), input);

export const deleteSavedSearch = (searchId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.delete(apiRoutes.audienceCandidateSavedSearchesDelete(searchId), ...request);

export const listJobCardStates = (jobIds: number[], options?: RequestOptions) =>
    candidateApi.get<JobCardStatesResponse>(apiRoutes.audienceCandidateJobsCardStates(), { ...options, params: { job_ids: jobIds } });

const discoveryRoutes = {
    jobs: apiRoutes.audienceCandidateJobs,
    recommendations: apiRoutes.audienceCandidateRecommendationsIndex,
    favorites: apiRoutes.audienceCandidateFavoritesIndex,
    'saved-matches': apiRoutes.audienceCandidateSavedMatchesIndex,
};

export const listDiscoveryJobs = (mode: 'jobs' | CandidateDiscoveryMode, ...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateJobSearchPage>(discoveryRoutes[mode](), ...request);

export const listSavedSearches = (...request: [options?: RequestOptions]) =>
    candidateApi.get<SavedJobSearchPage>(apiRoutes.audienceCandidateSavedSearchesIndex(), ...request);

export const loadApplicationForJob = (...request: [options?: RequestOptions]) =>
    api.get(apiRoutes.audienceCandidateApplicationsIndex(), ...request);

export const removeFavorite = (jobId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.delete<ApiEnvelope<{ is_favorite: boolean }>>(apiRoutes.audienceCandidateFavoritesDelete(jobId), ...request);

export const saveSearch = (...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.post<SavedJobSearchResponse>(apiRoutes.audienceCandidateSavedSearchesStore(), ...request);

export const updateSavedSearch = (id: number, filters: Record<string, unknown>) =>
    candidateApi.put<SavedJobSearchResponse>(apiRoutes.audienceCandidateSavedSearchesUpdate(id), filters);

export const submitApplication = (jobId: string | number, ...request: [input: FormData, options?: RequestOptions]) =>
    api.post<ApplicationSubmissionResponse>(apiRoutes.audienceCandidateApply(jobId), ...request);
