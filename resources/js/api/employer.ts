import * as apiRoutes from '@/generated/apiRoutes';
import { scopedApi } from './scoped';

export const BASE = '/v1/employer';

export const employerApi = {
    ...scopedApi(BASE),
    dashboard: (params: Record<string, unknown> = {}) => employerApi.get(apiRoutes.audienceEmployerDashboard(), { params }),
};

export default employerApi;
