import * as apiRoutes from '@/generated/apiRoutes';
import { scopedApi } from './scoped';

export const BASE = '/v1/admin';

export const adminApi = {
    ...scopedApi(BASE),
    dashboard: (params: Record<string, unknown> = {}) => adminApi.get(apiRoutes.audienceAdminDashboard(), { params }),
};

export default adminApi;
