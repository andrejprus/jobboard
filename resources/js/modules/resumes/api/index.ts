import * as apiRoutes from '@/generated/apiRoutes';
import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { EmployerSavedSearchResponse, LinkResumeAlertRequest, CandidateResumePage, CandidateResumeResponse, ResumeAccessHistoryResponse, ResumeDraftPreview, ResumeMetadata } from '@/types/openapi.generated';

export const copyResume = (resumeId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.post<CandidateResumeResponse>(apiRoutes.audienceCandidateResumesCopy(resumeId), ...request);

export const createResumeAlert = (...request: [input?: unknown, options?: RequestOptions]) =>
    api.post(apiRoutes.legacyAlertsStore(), ...request);

export const linkResumeAlert = (alert: number, company: LinkResumeAlertRequest) =>
    employerApi.put<EmployerSavedSearchResponse>(apiRoutes.audienceEmployerSavedSearchesLinkAlert(alert), company);

export const deleteResume = (resumeId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.delete(apiRoutes.audienceCandidateResumesDelete(resumeId), ...request);

export const deleteResumeAlert = (alertId: string | number, ...request: [options?: RequestOptions]) =>
    api.delete(apiRoutes.legacyAlertsDestroy(alertId), ...request);

export const grantResumeAccess = (resumeId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.post(apiRoutes.audienceCandidateResumesGrantsStore(resumeId), ...request);

export const listResumeAlerts = (...request: [options?: RequestOptions]) =>
    api.get(apiRoutes.legacyAlertsIndex(), ...request);

export const listResumes = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateResumePage>(apiRoutes.audienceCandidateResumesIndex(), ...request);

export const previewResume = (input: ResumeDraftPreview, signal: AbortSignal) =>
    candidateApi.post<Blob>(apiRoutes.audienceCandidateResumesPreview(), input, { responseType: 'blob', signal });

export const loadResumeAccessHistory = (resumeId: number, versionId: number, options?: RequestOptions) =>
    candidateApi.get<ResumeAccessHistoryResponse>(apiRoutes.audienceCandidateResumesVersionsAccessHistory(resumeId, versionId), options);

export const revokeResumeGrant = (resumeId: string | number, grantId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.delete(apiRoutes.audienceCandidateResumesGrantsDelete(resumeId, grantId), ...request);

export const searchResumeGrantCompanies = (...request: [options?: RequestOptions]) =>
    candidateApi.get(apiRoutes.audienceCandidateCompaniesIndex(), ...request);

export const updateResume = (resumeId: string | number, ...request: [input: ResumeMetadata, options?: RequestOptions]) =>
    candidateApi.patch<CandidateResumeResponse>(apiRoutes.audienceCandidateResumesUpdate(resumeId), ...request);

export const uploadResume = (resumeId: number | null, input: FormData | Record<string, unknown>, options?: RequestOptions) =>
    candidateApi.post<CandidateResumeResponse>(resumeId === null ? apiRoutes.audienceCandidateResumesStore() : apiRoutes.audienceCandidateResumesVersionsStore(resumeId), input, options);
