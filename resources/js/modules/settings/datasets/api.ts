import { adminApi } from '@/api/admin';
import type { RequestOptions } from '@/api/client';
import type { SystemDatasetSyncRequest, SystemDatasetSyncResponse } from '@/types/openapi.generated';

export const previewSettingsDataset = (options?: RequestOptions) =>
    adminApi.get<SystemDatasetSyncResponse>('/system-data/settings/preview', options);

export const syncSettingsDataset = (input: SystemDatasetSyncRequest) =>
    adminApi.post<SystemDatasetSyncResponse>('/system-data/settings/sync', input);
