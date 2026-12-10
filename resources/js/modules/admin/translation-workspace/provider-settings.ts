import { adminApi } from '@/api/admin';
import { TranslationProvider } from '@/generated/enums';
import type { TranslationProviderSettingsInput, TranslationProviderSettingsResponse } from '@/types/openapi.generated';

export type ProviderSettings = TranslationProviderSettingsResponse['data'];

const path = `/translation-workspace/provider-settings/${TranslationProvider.DeepL}` as const;

export const providerSettingsApi = {
    get: (signal: AbortSignal) => adminApi.get<TranslationProviderSettingsResponse>(path, { signal, cache: false }),
    update: (settings: TranslationProviderSettingsInput, signal: AbortSignal) => adminApi.put<TranslationProviderSettingsResponse>(path, settings, { signal }),
    remove: (signal: AbortSignal) => adminApi.delete<TranslationProviderSettingsResponse>(path, { signal }),
    restoreEnvironment: (signal: AbortSignal) => adminApi.post<TranslationProviderSettingsResponse>(`${path}/restore-environment`, undefined, { signal }),
};
