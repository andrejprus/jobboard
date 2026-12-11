import { adminApi } from '@/api/admin';
import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';
import type { CandidatePrivacyChanges, CandidatePrivacyResponse, SystemDatasetStatusResponse } from '@/types/openapi.generated';

export const createPrivacyRequest = (...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.post('/privacy/requests', ...request);

export const listPrivacyRequests = (...request: [options?: RequestOptions]) =>
    candidateApi.get('/privacy/requests', ...request);

export const loadNotificationSettings = (...request: [options?: RequestOptions]) =>
    candidateApi.get('/settings', ...request);

export const loadPlatformSettings = (...request: [options?: RequestOptions]) =>
    adminApi.get('/settings', ...request);

export const loadSystemDatasetStatus = (options?: RequestOptions) =>
    adminApi.get<SystemDatasetStatusResponse>('/system-data', options);

export const loadPrivacySettings = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidatePrivacyResponse>('/privacy', ...request);

export const saveEmployerSettings = (...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch('/settings', ...request);

export const saveNotificationSettings = (...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.patch('/settings', ...request);

export const savePlatformSettings = (...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.patch('/settings', ...request);

export const savePrivacySettings = (...request: [input: CandidatePrivacyChanges, options?: RequestOptions]) =>
    candidateApi.patch<CandidatePrivacyResponse>('/privacy', ...request);

export const searchPrivacyCompanies = (...request: [options?: RequestOptions]) =>
    candidateApi.get('/companies', ...request);
