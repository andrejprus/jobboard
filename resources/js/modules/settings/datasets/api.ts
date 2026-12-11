import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import type { RequestOptions } from '@/api/client';
import type { SystemDatasetSyncRequest, SystemDatasetSyncResponse } from '@/types/openapi.generated';

export const previewSettingsDataset = (options?: RequestOptions) =>
    adminApi.get<SystemDatasetSyncResponse>(apiRoutes.audienceAdminSystemDataPreview('settings'), options);

export const syncSettingsDataset = (input: SystemDatasetSyncRequest) =>
    adminApi.post<SystemDatasetSyncResponse>(apiRoutes.audienceAdminSystemDataSync('settings'), input);
