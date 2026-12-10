import { candidateApi } from '@/api/candidate';
import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { CandidatePrivateProfileResponse, CandidateProfileEntryPage, CandidateProfileEntryResponse, CandidateProfileFields, WorkExperienceOrderRequest, WorkExperienceOrderResponse } from '@/types/openapi.generated';
import type { EmployerCandidateDetailResponse, EmployerCandidateInvitationJobPage, EmployerCandidateInvitationRequest, EmployerCandidateInvitationResponse } from '@/types/openapi.generated';

export const deleteAvatar = (...request: [options?: RequestOptions]) =>
    candidateApi.delete<CandidatePrivateProfileResponse>('/profile/avatar', ...request);

export const deleteProfileEntry = (entryId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.delete(`/profile/entries/${entryId}`, ...request);

export const inviteCandidate = (candidateId: string | number, ...request: [input: EmployerCandidateInvitationRequest, options?: RequestOptions]) =>
    api.post<EmployerCandidateInvitationResponse>(`/v1/employer/candidates/${candidateId}/invite`, ...request);

export const listCandidateCardResumes = (directory: `/${string}`, candidateId: string | number, ...request: [options?: RequestOptions]) =>
    api.get(`${directory}/${candidateId}/resumes`, ...request);

export const listInvitationJobs = (candidateId: number, options?: RequestOptions) =>
    api.get<EmployerCandidateInvitationJobPage>(`/v1/employer/candidates/${candidateId}/invitation-jobs`, options);

export const loadEmployerCandidate = (candidateId: number, options?: RequestOptions) =>
    api.get<EmployerCandidateDetailResponse>(`/v1/employer/candidates/${candidateId}`, options);

export const listProfileEntries = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateProfileEntryPage>('/profile/entries', ...request);

export const loadCandidateCard = (directory: `/${string}`, candidateId: string | number, ...request: [options?: RequestOptions]) =>
    api.get(`${directory}/${candidateId}`, ...request);

export const loadCandidateProfile = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidatePrivateProfileResponse>('/profile', ...request);

export const reorderExperience = (...request: [input: WorkExperienceOrderRequest, options?: RequestOptions]) =>
    candidateApi.put<WorkExperienceOrderResponse>('/profile/experience/order', ...request);

export const saveCandidateProfile = (...request: [input: CandidateProfileFields, options?: RequestOptions]) =>
    candidateApi.patch<CandidatePrivateProfileResponse>('/profile', ...request);

export const storeProfileEntry = (path: `/${string}`, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.post<CandidateProfileEntryResponse>(path, ...request);

export const updateProfileEntry = (path: `/${string}`, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.patch<CandidateProfileEntryResponse>(path, ...request);

export const uploadAvatar = (...request: [input: FormData, options?: RequestOptions]) =>
    candidateApi.post<CandidatePrivateProfileResponse>('/profile/avatar', ...request);
