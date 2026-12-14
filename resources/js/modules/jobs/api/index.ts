import * as apiRoutes from '@/generated/apiRoutes';
import type { BulkJobActionRequest, BulkJobActionResponse, JobRecruitmentChanges, JobRecruitmentResponse, EmployerJobManagementPage, EmployerJobResponse } from '@/types/openapi.generated';
import api from '@/api/client';
import { employerApi } from '@/api/employer';
import type { JobCommand } from '@/generated/enums';
import type { RequestOptions } from '@/api/client';

export const changeJobLifecycle = (jobId: string | number, ...request: [input: { action: JobCommand; expires_at?: string }, options?: RequestOptions]) =>
    employerApi.post<EmployerJobResponse>(apiRoutes.audienceEmployerJobsAction(jobId), ...request);

export const createJobDepartment = (...request: [input: { name: string }, options?: RequestOptions]) =>
    employerApi.post(apiRoutes.audienceEmployerJobFormDepartmentsStore(), ...request);

export const createLegacyEmployerJob = (...request: [input?: unknown, options?: RequestOptions]) =>
    api.post(apiRoutes.audienceEmployerJobsStore(), ...request);

export const duplicateJob = (jobId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post(apiRoutes.audienceEmployerJobFormJobsDuplicate(jobId), ...request);

export const listEmployerJobs = (options?: RequestOptions) =>
    employerApi.get<EmployerJobManagementPage>(apiRoutes.audienceEmployerJobsIndex(), { ...options, params: { ...options?.params, view: 'management' } });

export const listJobEditorCompanies = (...request: [options?: RequestOptions]) =>
    api.get(apiRoutes.audienceEmployerCompanies(), ...request);

export const loadJobEditorChoicePage = (options?: RequestOptions) =>
    employerApi.get(apiRoutes.audienceEmployerJobFormOptions(), { ...options, params: { ...options?.params, compact_taxonomy: 1 } });

export const loadLegacyEmployerJob = (jobId: string | number, ...request: [options?: RequestOptions]) =>
    api.get(apiRoutes.audienceEmployerJobsShow(jobId), ...request);

export const saveMatchingRequirements = (jobId: string | number, input: JobRecruitmentChanges, options?: RequestOptions) =>
    employerApi.patch<JobRecruitmentResponse>(apiRoutes.audienceEmployerJobsRecruitmentUpdate(jobId), input, options);

export const updateLegacyEmployerJob = (jobId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    api.patch(apiRoutes.audienceEmployerJobsUpdate(jobId), ...request);

export const bulkChangeJobLifecycle = (
    input: BulkJobActionRequest, options?: RequestOptions,
) => employerApi.post<BulkJobActionResponse>(apiRoutes.audienceEmployerJobsBulkActions(), input, options);
