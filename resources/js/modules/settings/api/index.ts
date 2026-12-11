import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import api, { type RequestOptions } from '@/api/client';
import type { CandidatePrivacyChanges, CandidatePrivacyResponse, SystemDatasetStatusResponse } from '@/types/openapi.generated';

export const privacyExportUrl = (id: number) => api.getUri({ url: apiRoutes.audienceCandidatePrivacyRequestsExport(id) });

export const createPrivacyRequest = (...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.post(apiRoutes.audienceCandidatePrivacyRequestsStore(), ...request);

export const listPrivacyRequests = (...request: [options?: RequestOptions]) =>
    candidateApi.get(apiRoutes.audienceCandidatePrivacyRequestsIndex(), ...request);

export const loadNotificationSettings = (...request: [options?: RequestOptions]) =>
    candidateApi.get(apiRoutes.audienceCandidateSettingsShow(), ...request);

export const loadPlatformSettings = (...request: [options?: RequestOptions]) =>
    adminApi.get(apiRoutes.audienceAdminSettingsShow(), ...request);

export const loadSystemDatasetStatus = (options?: RequestOptions) =>
    adminApi.get<SystemDatasetStatusResponse>(apiRoutes.audienceAdminSystemDataShow(), options);

export const loadPrivacySettings = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidatePrivacyResponse>(apiRoutes.audienceCandidatePrivacyShow(), ...request);

export const saveEmployerSettings = (...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch(apiRoutes.audienceEmployerSettingsUpdate(), ...request);

export const saveNotificationSettings = (...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.patch(apiRoutes.audienceCandidateSettingsUpdate(), ...request);

export const savePlatformSettings = (...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.patch(apiRoutes.audienceAdminSettingsUpdate(), ...request);

export const savePrivacySettings = (...request: [input: CandidatePrivacyChanges, options?: RequestOptions]) =>
    candidateApi.patch<CandidatePrivacyResponse>(apiRoutes.audienceCandidatePrivacyUpdate(), ...request);

export const searchPrivacyCompanies = (...request: [options?: RequestOptions]) =>
    candidateApi.get(apiRoutes.audienceCandidateCompaniesIndex(), ...request);
