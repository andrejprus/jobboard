import type { BulkJobActionRequest, BulkJobActionResponse, JobRecruitmentChanges, JobRecruitmentResponse, ApplicationSubmissionResponse, CandidateJobSearchPage, EmployerJobResponse, JobCardStatesResponse, SavedJobSearchPage, SavedJobSearchResponse } from '@/types/openapi.generated';
import { candidateApi } from '@/api/candidate';
import api from '@/api/client';
import { employerApi } from '@/api/employer';
import type { JobCommand } from '@/generated/enums';
import type { ApiEnvelope } from '@/types/api';
import type { RequestOptions } from '@/api/client';

export const addFavorite = (jobId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.put<ApiEnvelope<{ is_favorite: boolean }>>(`/favorites/${jobId}`, ...request);

export const changeJobLifecycle = (jobId: string | number, ...request: [input: { action: JobCommand; expires_at?: string }, options?: RequestOptions]) =>
    employerApi.post<EmployerJobResponse>(`/jobs/${jobId}/actions`, ...request);

export const createJobDepartment = (...request: [input: { name: string }, options?: RequestOptions]) =>
    employerApi.post('/job-form/departments', ...request);

export const createLegacyEmployerJob = (...request: [input?: unknown, options?: RequestOptions]) =>
    api.post('/v1/employer/jobs', ...request);

export const deleteSavedSearch = (searchId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.delete(`/saved-searches/${searchId}`, ...request);

export const duplicateJob = (jobId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post(`/job-form/jobs/${jobId}/duplicate`, ...request);

export const listJobCardStates = (jobIds: number[], options?: RequestOptions) =>
    candidateApi.get<JobCardStatesResponse>('/jobs/card-states', { ...options, params: { job_ids: jobIds } });

export type CandidateDiscoveryMode = 'recommendations' | 'favorites' | 'saved-matches';

export const listDiscoveryJobs = (mode: 'jobs' | CandidateDiscoveryMode, ...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateJobSearchPage>(`/${mode}`, ...request);

export const listJobEditorCompanies = (...request: [options?: RequestOptions]) =>
    api.get('/v1/employer/companies', ...request);

export const listSavedSearches = (...request: [options?: RequestOptions]) =>
    candidateApi.get<SavedJobSearchPage>('/saved-searches', ...request);

export const loadApplicationForJob = (...request: [options?: RequestOptions]) =>
    api.get('/v1/candidate/applications', ...request);

export const loadJobEditorChoicePage = (...request: [options?: RequestOptions]) =>
    employerApi.get('/job-form/options', ...request);

export const loadLegacyEmployerJob = (jobId: string | number, ...request: [options?: RequestOptions]) =>
    api.get(`/v1/employer/jobs/${jobId}`, ...request);

export const removeFavorite = (jobId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.delete<ApiEnvelope<{ is_favorite: boolean }>>(`/favorites/${jobId}`, ...request);

export const saveMatchingRequirements = (jobId: string | number, input: JobRecruitmentChanges, options?: RequestOptions) =>
    employerApi.patch<JobRecruitmentResponse>(`/jobs/${jobId}/recruitment`, input, options);

export const saveSearch = (...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.post<SavedJobSearchResponse>('/saved-searches', ...request);

export const submitApplication = (jobId: string | number, ...request: [input: FormData, options?: RequestOptions]) =>
    api.post<ApplicationSubmissionResponse>(`/v1/candidate/jobs/${jobId}/apply`, ...request);

export const updateLegacyEmployerJob = (jobId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    api.patch(`/v1/employer/jobs/${jobId}`, ...request);

export const bulkChangeJobLifecycle = (
    input: BulkJobActionRequest, options?: RequestOptions,
) => employerApi.post<BulkJobActionResponse>('/jobs/bulk-actions', input, options);
