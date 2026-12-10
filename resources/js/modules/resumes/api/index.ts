import { candidateApi } from '@/api/candidate';
import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { CandidateResumePage, CandidateResumeResponse, ResumeAccessHistoryResponse, ResumeDraftPreview, ResumeMetadata } from '@/types/openapi.generated';

export const copyResume = (resumeId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.post<CandidateResumeResponse>(`/resumes/${resumeId}/copy`, ...request);

export const createResumeAlert = (...request: [input?: unknown, options?: RequestOptions]) =>
    api.post('/alerts', ...request);

export const deleteResume = (resumeId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.delete(`/resumes/${resumeId}`, ...request);

export const deleteResumeAlert = (alertId: string | number, ...request: [options?: RequestOptions]) =>
    api.delete(`/alerts/${alertId}`, ...request);

export const grantResumeAccess = (resumeId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.post(`/resumes/${resumeId}/grants`, ...request);

export const listResumeAlerts = (...request: [options?: RequestOptions]) =>
    api.get('/alerts', ...request);

export const listResumes = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateResumePage>('/resumes', ...request);

export const previewResume = (input: ResumeDraftPreview, signal: AbortSignal) =>
    candidateApi.post<Blob>('/resumes/preview', input, { responseType: 'blob', signal });

export const loadResumeAccessHistory = (resumeId: number, versionId: number, options?: RequestOptions) =>
    candidateApi.get<ResumeAccessHistoryResponse>(`/resumes/${resumeId}/versions/${versionId}/access-history`, options);

export const revokeResumeGrant = (resumeId: string | number, grantId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.delete(`/resumes/${resumeId}/grants/${grantId}`, ...request);

export const searchResumeGrantCompanies = (...request: [options?: RequestOptions]) =>
    candidateApi.get('/companies', ...request);

export const updateResume = (resumeId: string | number, ...request: [input: ResumeMetadata, options?: RequestOptions]) =>
    candidateApi.patch<CandidateResumeResponse>(`/resumes/${resumeId}`, ...request);

export const uploadResume = (resumeId: number | null, input: FormData | Record<string, unknown>, options?: RequestOptions) =>
    candidateApi.post<CandidateResumeResponse>(resumeId === null ? '/resumes' : `/resumes/${resumeId}/versions`, input, options);
