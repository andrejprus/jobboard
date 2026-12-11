import * as apiRoutes from '@/generated/apiRoutes';
import type { CandidateApplicationDetailResponse, CandidateApplicationPage, CandidateApplicationResponse, EmployerApplicationDetailResponse, EmployerApplicationPage, EmployerApplicationResponse } from '@/types/openapi.generated';
import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';

export const addApplicationNote = (applicationId: string | number, ...request: [input: { body_document: unknown }, options?: RequestOptions]) =>
    employerApi.post(apiRoutes.audienceEmployerApplicationsNotesStore(applicationId), ...request);

export const assignApplication = (applicationId: string | number, ...request: [input: { assigned_to: number | null }, options?: RequestOptions]) =>
    employerApi.patch(apiRoutes.audienceEmployerApplicationsAssign(applicationId), ...request);

export const listCandidateApplications = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateApplicationPage>(apiRoutes.audienceCandidateApplicationsIndex(), ...request);

export const listEmployerApplications = (options?: RequestOptions) => employerApi.get<EmployerApplicationPage>(apiRoutes.audienceEmployerApplicationsIndex(), options);

export const loadCandidateApplication = (applicationId: number, options?: RequestOptions) =>
    candidateApi.get<CandidateApplicationDetailResponse>(apiRoutes.audienceCandidateApplicationsShow(applicationId), options);

export const loadEmployerApplication = (applicationId: string | number, options?: RequestOptions) =>
    employerApi.get<EmployerApplicationDetailResponse>(apiRoutes.audienceEmployerApplicationsShow(applicationId), options);

export const markApplicationViewed = (applicationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch(apiRoutes.audienceEmployerApplicationsViewed(applicationId), ...request);

export const moveApplication = (applicationId: string | number, ...request: [input: { stage_key: string; closing_reason?: string | null; closing_reason_code?: string }, options?: RequestOptions]) =>
    employerApi.patch<EmployerApplicationResponse>(apiRoutes.audienceEmployerApplicationsMove(applicationId), ...request);

export const withdrawApplication = (applicationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.patch<CandidateApplicationResponse>(apiRoutes.audienceCandidateApplicationsWithdraw(applicationId), ...request);
