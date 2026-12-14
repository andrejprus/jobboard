import * as apiRoutes from '@/generated/apiRoutes';
import type { AdminApplicationDetailResponse, AdminDashboardResponse, AdminReferencePage, AdminUserExportInput, ContactMessagePage, ContactMessageResponse, PlatformContentDraftInput,
    PlatformContentRevisionPage, PlatformContentRevisionResponse, PlatformContentTransitionInput } from '@/types/openapi.generated';
import { adminApi } from '@/api/admin';
import type { RequestOptions } from '@/api/client';

export const accessPrivateRecordResource = (path: `/${string}`, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.post(path, ...request);

export const createReferenceEntry = (kind: string, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.post(apiRoutes.audienceAdminReferencesStore(kind), ...request);

export const downloadVerificationFile = (companyId: string | number, id: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.post(apiRoutes.audienceAdminCompaniesVerificationDocumentsDownload(companyId, id), ...request);

export const exportUsers = (input: AdminUserExportInput, options?: RequestOptions) =>
    adminApi.post<Blob>(apiRoutes.audienceAdminUsersExport(), input, options);

export const listCatalog = (path: `/${string}`, ...request: [options?: RequestOptions]) =>
    adminApi.get(path, ...request);

export const listContent = (...request: [options?: RequestOptions]) =>
    adminApi.get(apiRoutes.audienceAdminContentIndex(), ...request);

export const listManagedLanguages = (...request: [options?: RequestOptions]) =>
    adminApi.get(apiRoutes.audienceAdminLanguagesIndex(), ...request);

export const listReferenceEntries = (kind: string, ...request: [options?: RequestOptions]) =>
    adminApi.get<AdminReferencePage>(apiRoutes.audienceAdminReferencesIndex(kind), ...request);

export const listReferenceGroups = (...request: [options?: RequestOptions]) =>
    adminApi.get(apiRoutes.audienceAdminReferencesKinds(), ...request);

export const listSecurityEvents = (...request: [options?: RequestOptions]) =>
    adminApi.get(apiRoutes.audienceAdminSecurityIndex(), ...request);

export const loadAdminDashboard = (...request: [options?: RequestOptions]) =>
    adminApi.get<AdminDashboardResponse>(apiRoutes.audienceAdminDashboard(), ...request);

export const loadAdminApplication = (id: number, options?: RequestOptions) =>
    adminApi.get<AdminApplicationDetailResponse>(apiRoutes.audienceAdminApplicationsShow(id), { ...options, cache: false });

export const loadAdminRecord = (path: `/${string}`, ...request: [options?: RequestOptions]) =>
    adminApi.get(path, ...request);

export const loadBackupStatus = (...request: [options?: RequestOptions]) =>
    adminApi.get(apiRoutes.audienceAdminBackup(), ...request);

type DashboardOption = { id: number; name: string };
type DashboardOptions = { data: { categories: DashboardOption[]; companies: DashboardOption[] } };

export const loadDashboardFilters = (...request: [options?: RequestOptions]) =>
    adminApi.get<DashboardOptions>(apiRoutes.audienceAdminDashboardFilters(), ...request);

export const loadMonitoring = (...request: [options?: RequestOptions]) =>
    adminApi.get(apiRoutes.audienceAdminMonitoring(), ...request);

export const loadTranslation = (locale: string, ...request: [options?: RequestOptions]) =>
    adminApi.get(apiRoutes.audienceAdminTranslationsShow(locale), ...request);

export const publishTranslation = (locale: string, ...request: [input: { entries: Record<string, string> }, options?: RequestOptions]) =>
    adminApi.put(apiRoutes.audienceAdminTranslationsImport(locale), ...request);

export const contentRevisions = (slug: string, locale: string, options?: RequestOptions) =>
    adminApi.get<PlatformContentRevisionPage>(apiRoutes.audienceAdminContentRevisions(slug, locale), { ...options, cache: false });

export const saveContentDraft = (slug: string, locale: string, input: PlatformContentDraftInput, options?: RequestOptions) =>
    adminApi.put<PlatformContentRevisionResponse>(apiRoutes.audienceAdminContentDraft(slug, locale), input, options);

export const transitionContent = (slug: string, locale: string, operation: string, input: PlatformContentTransitionInput, options?: RequestOptions) =>
    adminApi.post<PlatformContentRevisionResponse>(apiRoutes.audienceAdminContentTransition(slug, locale, operation), input, options);

export const saveManagedLanguage = (locale: string, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.put(apiRoutes.audienceAdminLanguagesUpdate(locale), ...request);

export const saveTranslatorGrant = (userId: number, input: { locales: string[]; domains: string[] }) =>
    adminApi.put(apiRoutes.audienceAdminTranslationGrantsUpdate(userId), input);

export const updateAdminRecord = (path: `/${string}`, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.patch(path, ...request);

export const updatePrivacyRequest = (id: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.patch(apiRoutes.audienceAdminPrivacyRequestsUpdate(id), ...request);

export const updateReferenceEntry = (kind: string, id: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    adminApi.patch(apiRoutes.audienceAdminReferencesUpdate(kind, id), ...request);

export function listContactMessages(options: RequestOptions) {
    return adminApi.get<ContactMessagePage>(apiRoutes.audienceAdminContactMessagesIndex(), { ...options, cache: false });
}

export function reopenContactMessage(id: number, options: RequestOptions) {
    return adminApi.patch<ContactMessageResponse>(apiRoutes.audienceAdminContactMessagesReopen(id), undefined, options);
}

export function resolveContactMessage(id: number, options: RequestOptions) {
    return adminApi.patch<ContactMessageResponse>(apiRoutes.audienceAdminContactMessagesResolve(id), undefined, options);
}

export const downloadCompanyDocument = (companyId: string | number, id: number, justification: string) =>
    adminApi.post(apiRoutes.audienceAdminCompanyDocumentsDownload(companyId, id), { justification }, { responseType: 'blob' });

export const inspectCompanyQuality = (options?: RequestOptions) => adminApi.get(apiRoutes.audienceAdminCompaniesQuality(), options);
