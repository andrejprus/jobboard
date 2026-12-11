import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import type { RequestOptions } from '@/api/client';
import type { PlatformQualityResponse } from '@/types/openapi.generated';

export const loadPlatformQuality = (options?: RequestOptions) =>
    adminApi.get<PlatformQualityResponse>(apiRoutes.audienceAdminPlatformQualityShow(), { ...options, cache: false });
