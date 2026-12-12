import * as apiRoutes from '@/generated/apiRoutes';
import { candidateApi } from '@/api/candidate';
import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { CandidatePrivateProfileResponse, CandidateProfileEntryPage, CandidateProfileEntryResponse, CandidateProfileFields, WorkExperienceOrderRequest, WorkExperienceOrderResponse } from '@/types/openapi.generated';
import type { EmployerCandidateDetailResponse, EmployerCandidateInvitationJobPage, EmployerCandidateInvitationRequest, EmployerCandidateInvitationResponse } from '@/types/openapi.generated';

export const deleteAvatar = (...request: [options?: RequestOptions]) =>
    candidateApi.delete<CandidatePrivateProfileResponse>(apiRoutes.audienceCandidateProfileAvatarDelete(), ...request);

export const deleteCover = (...request: [options?: RequestOptions]) =>
    candidateApi.delete<CandidatePrivateProfileResponse>(apiRoutes.audienceCandidateProfileCoverDelete(), ...request);

export const deleteProfileEntry = (entryId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.delete(apiRoutes.audienceCandidateProfileEntriesDelete(entryId), ...request);

export const inviteCandidate = (candidateId: string | number, ...request: [input: EmployerCandidateInvitationRequest, options?: RequestOptions]) =>
    api.post<EmployerCandidateInvitationResponse>(apiRoutes.audienceEmployerCandidatesInvite(candidateId), ...request);

export const listCandidateCardResumes = (candidateId: string | number, ...request: [options?: RequestOptions]) =>
    api.get(apiRoutes.audienceEmployerCandidateResumes(candidateId), ...request);

export const listInvitationJobs = (candidateId: number, options?: RequestOptions) =>
    api.get<EmployerCandidateInvitationJobPage>(apiRoutes.audienceEmployerCandidatesInvitationJobs(candidateId), options);

export const loadEmployerCandidate = (candidateId: number, options?: RequestOptions) =>
    api.get<EmployerCandidateDetailResponse>(apiRoutes.audienceEmployerCandidatesShow(candidateId), options);

export const listProfileEntries = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateProfileEntryPage>(apiRoutes.audienceCandidateProfileEntriesIndex(), ...request);

export const loadCandidateCard = (employer: boolean, candidateId: string | number, ...request: [options?: RequestOptions]) =>
    api.get(employer ? apiRoutes.audienceEmployerCandidatesShow(candidateId) : apiRoutes.audiencePublicCandidatesShow(candidateId), ...request);

export const loadCandidateProfile = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidatePrivateProfileResponse>(apiRoutes.audienceCandidateProfileShow(), ...request);

export const reorderExperience = (...request: [input: WorkExperienceOrderRequest, options?: RequestOptions]) =>
    candidateApi.put<WorkExperienceOrderResponse>(apiRoutes.audienceCandidateProfileExperienceOrder(), ...request);

export const saveCandidateProfile = (...request: [input: CandidateProfileFields, options?: RequestOptions]) =>
    candidateApi.patch<CandidatePrivateProfileResponse>(apiRoutes.audienceCandidateProfileUpdate(), ...request);

export const storeProfileEntry = (path: `/${string}`, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.post<CandidateProfileEntryResponse>(path, ...request);

export const updateProfileEntry = (path: `/${string}`, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.patch<CandidateProfileEntryResponse>(path, ...request);

export const uploadAvatar = (...request: [input: FormData, options?: RequestOptions]) =>
    candidateApi.post<CandidatePrivateProfileResponse>(apiRoutes.audienceCandidateProfileAvatarStore(), ...request);

export const uploadCover = (...request: [input: FormData, options?: RequestOptions]) =>
    candidateApi.post<CandidatePrivateProfileResponse>(apiRoutes.audienceCandidateProfileCoverStore(), ...request);
