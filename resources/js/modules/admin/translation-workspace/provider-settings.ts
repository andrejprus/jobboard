import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import type { TranslationProviderSettingsInput, TranslationProviderSettingsResponse } from '@/types/openapi.generated';

export type ProviderSettings = TranslationProviderSettingsResponse['data'];

export const providerSettingsApi = {
    get: (signal: AbortSignal) => adminApi.get<TranslationProviderSettingsResponse>(apiRoutes.audienceAdminTranslationWorkspaceProviderSettingsDeeplShow(), { signal, cache: false }),
    update: (settings: TranslationProviderSettingsInput, signal: AbortSignal) => adminApi.put<TranslationProviderSettingsResponse>(apiRoutes.audienceAdminTranslationWorkspaceProviderSettingsDeeplUpdate(), settings, { signal }),
    remove: (signal: AbortSignal) => adminApi.delete<TranslationProviderSettingsResponse>(apiRoutes.audienceAdminTranslationWorkspaceProviderSettingsDeeplRemove(), { signal }),
    restoreEnvironment: (signal: AbortSignal) => adminApi.post<TranslationProviderSettingsResponse>(apiRoutes.audienceAdminTranslationWorkspaceProviderSettingsDeeplRestoreEnvironment(), undefined, { signal }),
};
