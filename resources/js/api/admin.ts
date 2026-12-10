import { scopedApi } from './scoped';

export const BASE = '/v1/admin';

export const adminApi = {
    ...scopedApi(BASE),
    dashboard: (params: Record<string, unknown> = {}) => adminApi.get('/dashboard', { params }),
};

export default adminApi;
