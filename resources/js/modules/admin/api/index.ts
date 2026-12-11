import type { AdminApplicationDetailResponse, AdminDashboardResponse, AdminReferencePage, AdminUserExportInput, ContactMessagePage, ContactMessageResponse, PlatformContentDraftInput,
    PlatformContentRevisionPage, PlatformContentRevisionResponse, PlatformContentTransitionInput } from '@/types/openapi.generated';
import { adminApi } from '@/api/admin';
import type { RequestOptions } from '@/api/client';

export const accessPrivateRecordResource = (recordPath: `/${string}`, resourceName: string, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.post(`${recordPath}/${resourceName}`, ...request);

export const createReferenceEntry = (kind: string, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.post(`/references/${kind}`, ...request);

export const downloadVerificationFile = (recordPath: `/${string}`, id: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.post(`${recordPath}/verification-documents/${id}`, ...request);

export const executePrivacyDeletion = (path: `/${string}`, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.post(path, ...request);

export const exportUsers = (input: AdminUserExportInput, options?: RequestOptions) =>
    adminApi.post<Blob>('/users/export', input, options);

export const listCatalog = (path: `/${string}`, ...request: [options?: RequestOptions]) =>
    adminApi.get(path, ...request);

export const listContent = (...request: [options?: RequestOptions]) =>
    adminApi.get('/content', ...request);

export const listManagedLanguages = (...request: [options?: RequestOptions]) =>
    adminApi.get('/languages', ...request);

export const listReferenceEntries = (kind: string, ...request: [options?: RequestOptions]) =>
    adminApi.get<AdminReferencePage>(`/references/${kind}`, ...request);

export const listReferenceGroups = (...request: [options?: RequestOptions]) =>
    adminApi.get('/references', ...request);

export const listSecurityEvents = (...request: [options?: RequestOptions]) =>
    adminApi.get('/security', ...request);

export const loadAdminDashboard = (...request: [options?: RequestOptions]) =>
    adminApi.get<AdminDashboardResponse>('/dashboard', ...request);

export const loadAdminApplication = (id: number, options?: RequestOptions) =>
    adminApi.get<AdminApplicationDetailResponse>(`/applications/${id}`, { ...options, cache: false });

export const loadAdminRecord = (path: `/${string}`, ...request: [options?: RequestOptions]) =>
    adminApi.get(path, ...request);

export const loadBackupStatus = (...request: [options?: RequestOptions]) =>
    adminApi.get('/backup', ...request);

export const loadDashboardFilters = (...request: [options?: RequestOptions]) =>
    adminApi.get('/dashboard-filters', ...request);

export const loadMonitoring = (...request: [options?: RequestOptions]) =>
    adminApi.get('/monitoring', ...request);

export const loadTranslation = (locale: string, ...request: [options?: RequestOptions]) =>
    adminApi.get(`/translations/${locale}`, ...request);

export const publishTranslation = (locale: string, ...request: [input: { entries: Record<string, string> }, options?: RequestOptions]) =>
    adminApi.put(`/translations/${locale}`, ...request);

export const contentRevisions = (slug: string, locale: string, options?: RequestOptions) =>
    adminApi.get<PlatformContentRevisionPage>(`/content/${encodeURIComponent(slug)}/${encodeURIComponent(locale)}/revisions`, { ...options, cache: false });

export const saveContentDraft = (slug: string, locale: string, input: PlatformContentDraftInput, options?: RequestOptions) =>
    adminApi.put<PlatformContentRevisionResponse>(`/content/${encodeURIComponent(slug)}/${encodeURIComponent(locale)}/draft`, input, options);

export const transitionContent = (slug: string, locale: string, operation: string, input: PlatformContentTransitionInput, options?: RequestOptions) =>
    adminApi.post<PlatformContentRevisionResponse>(`/content/${encodeURIComponent(slug)}/${encodeURIComponent(locale)}/revisions/${encodeURIComponent(operation)}`, input, options);

export const saveManagedLanguage = (locale: string, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.put(`/languages/${locale}`, ...request);

export const saveTranslatorGrant = (userId: number, input: { locales: string[]; domains: string[] }) =>
    adminApi.put(`/translation-grants/${userId}`, input);

export const updateAdminRecord = (path: `/${string}`, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.patch(path, ...request);

export const updatePrivacyRequest = (id: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.patch(`/privacy-requests/${id}`, ...request);

export const updateReferenceEntry = (kind: string, id: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.patch(`/references/${kind}/${id}`, ...request);

export function listContactMessages(options: RequestOptions) {
    return adminApi.get<ContactMessagePage>('/contact-messages', { ...options, cache: false });
}

export function resolveContactMessage(id: number, options: RequestOptions) {
    return adminApi.patch<ContactMessageResponse>(`/contact-messages/${id}/resolve`, undefined, options);
}

export const downloadCompanyDocument = (recordPath: `/${string}`, id: number, justification: string) =>
    adminApi.post(`${recordPath}/documents/${id}`, { justification }, { responseType: 'blob' });

export const inspectCompanyQuality = (options?: RequestOptions) => adminApi.get('/companies/quality', options);
