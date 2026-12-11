import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import type {
    PlatformThemeDraftRequest, PlatformThemePublishRequest, PlatformThemeResponse, PlatformThemeRestoreRequest,
} from '@/types/openapi.generated';

export const loadPlatformTheme = (historyPage = 1) =>
    adminApi.get<PlatformThemeResponse>(apiRoutes.audienceAdminThemesShow(), { fresh: true, params: { history_page: historyPage } });

export const savePlatformTheme = (draft: PlatformThemeDraftRequest) =>
    adminApi.patch<PlatformThemeResponse>(apiRoutes.audienceAdminThemesUpdate(), draft);

export const publishPlatformTheme = (publication: PlatformThemePublishRequest) =>
    adminApi.post<PlatformThemeResponse>(apiRoutes.audienceAdminThemesPublish(), publication);

export const restorePlatformTheme = (publication: PlatformThemeRestoreRequest) =>
    adminApi.post<PlatformThemeResponse>(apiRoutes.audienceAdminThemesRestore(), publication);
