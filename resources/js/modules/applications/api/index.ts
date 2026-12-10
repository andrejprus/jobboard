import type { CandidateApplicationDetailResponse, CandidateApplicationPage, CandidateApplicationResponse, EmployerApplicationDetailResponse, EmployerApplicationPage, EmployerApplicationResponse } from '@/types/openapi.generated';
import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';

export const addApplicationNote = (applicationId: string | number, ...request: [input: { body_document: unknown }, options?: RequestOptions]) =>
    employerApi.post(`/applications/${applicationId}/notes`, ...request);

export const assignApplication = (applicationId: string | number, ...request: [input: { assigned_to: number | null }, options?: RequestOptions]) =>
    employerApi.patch(`/applications/${applicationId}/assignment`, ...request);

export const listCandidateApplications = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateApplicationPage>('/applications', ...request);

export const listEmployerApplications = (options?: RequestOptions) => employerApi.get<EmployerApplicationPage>('/applications', options);

export const loadCandidateApplication = (applicationId: number, options?: RequestOptions) =>
    candidateApi.get<CandidateApplicationDetailResponse>(`/applications/${applicationId}`, options);

export const loadEmployerApplication = (applicationId: string | number, options?: RequestOptions) =>
    employerApi.get<EmployerApplicationDetailResponse>(`/applications/${applicationId}`, options);

export const markApplicationViewed = (applicationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch(`/applications/${applicationId}/viewed`, ...request);

export const moveApplication = (applicationId: string | number, ...request: [input: { stage_key: string; closing_reason?: string | null; closing_reason_code?: string }, options?: RequestOptions]) =>
    employerApi.patch<EmployerApplicationResponse>(`/applications/${applicationId}/stage`, ...request);

export const withdrawApplication = (applicationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.patch<CandidateApplicationResponse>(`/applications/${applicationId}/withdraw`, ...request);
