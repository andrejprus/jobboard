import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import { candidateApi } from '@/api/candidate';
import type { ApiEnvelope } from '@/types/api';
import type { ApplicationSubmissionResponse, CandidateJobSearchPage, JobCardStatesResponse, SavedJobSearchPage, SavedJobSearchResponse } from '@/types/openapi.generated';

export type CandidateDiscoveryMode = 'recommendations' | 'favorites' | 'saved-matches';

export const addFavorite = (jobId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.put<ApiEnvelope<{ is_favorite: boolean }>>(`/favorites/${jobId}`, ...request);

export const deleteSavedSearch = (searchId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.delete(`/saved-searches/${searchId}`, ...request);

export const listJobCardStates = (jobIds: number[], options?: RequestOptions) =>
    candidateApi.get<JobCardStatesResponse>('/jobs/card-states', { ...options, params: { job_ids: jobIds } });

export const listDiscoveryJobs = (mode: 'jobs' | CandidateDiscoveryMode, ...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateJobSearchPage>(`/${mode}`, ...request);

export const listSavedSearches = (...request: [options?: RequestOptions]) =>
    candidateApi.get<SavedJobSearchPage>('/saved-searches', ...request);

export const loadApplicationForJob = (...request: [options?: RequestOptions]) =>
    api.get('/v1/candidate/applications', ...request);

export const removeFavorite = (jobId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.delete<ApiEnvelope<{ is_favorite: boolean }>>(`/favorites/${jobId}`, ...request);

export const saveSearch = (...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.post<SavedJobSearchResponse>('/saved-searches', ...request);

export const updateSavedSearch = (id: number, filters: Record<string, unknown>) =>
    candidateApi.put<SavedJobSearchResponse>(`/saved-searches/${id}`, filters);

export const submitApplication = (jobId: string | number, ...request: [input: FormData, options?: RequestOptions]) =>
    api.post<ApplicationSubmissionResponse>(`/v1/candidate/jobs/${jobId}/apply`, ...request);
