import type { BulkJobActionRequest, BulkJobActionResponse, JobRecruitmentChanges, JobRecruitmentResponse, EmployerJobResponse } from '@/types/openapi.generated';
import api from '@/api/client';
import { employerApi } from '@/api/employer';
import type { JobCommand } from '@/generated/enums';
import type { RequestOptions } from '@/api/client';

export const changeJobLifecycle = (jobId: string | number, ...request: [input: { action: JobCommand; expires_at?: string }, options?: RequestOptions]) =>
    employerApi.post<EmployerJobResponse>(`/jobs/${jobId}/actions`, ...request);

export const createJobDepartment = (...request: [input: { name: string }, options?: RequestOptions]) =>
    employerApi.post('/job-form/departments', ...request);

export const createLegacyEmployerJob = (...request: [input?: unknown, options?: RequestOptions]) =>
    api.post('/v1/employer/jobs', ...request);

export const duplicateJob = (jobId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post(`/job-form/jobs/${jobId}/duplicate`, ...request);

export const listJobEditorCompanies = (...request: [options?: RequestOptions]) =>
    api.get('/v1/employer/companies', ...request);

export const loadJobEditorChoicePage = (options?: RequestOptions) =>
    employerApi.get('/job-form/options', { ...options, params: { ...options?.params, compact_taxonomy: 1 } });

export const loadLegacyEmployerJob = (jobId: string | number, ...request: [options?: RequestOptions]) =>
    api.get(`/v1/employer/jobs/${jobId}`, ...request);

export const saveMatchingRequirements = (jobId: string | number, input: JobRecruitmentChanges, options?: RequestOptions) =>
    employerApi.patch<JobRecruitmentResponse>(`/jobs/${jobId}/recruitment`, input, options);

export const updateLegacyEmployerJob = (jobId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    api.patch(`/v1/employer/jobs/${jobId}`, ...request);

export const bulkChangeJobLifecycle = (
    input: BulkJobActionRequest, options?: RequestOptions,
) => employerApi.post<BulkJobActionResponse>('/jobs/bulk-actions', input, options);
