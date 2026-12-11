import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import type { TranslationAuditResponse } from '@/types/openapi.generated';

export type TranslationAuditReport = TranslationAuditResponse['data'];

export const auditApi = {
    report: (locale: string, domain: string, signal: AbortSignal) =>
        adminApi.get<TranslationAuditResponse>(apiRoutes.audienceAdminTranslationWorkspaceAudit(), { params: { locale, ...(domain && { domain }) }, signal, cache: false }),
};
