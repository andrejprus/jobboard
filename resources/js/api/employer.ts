import { scopedApi } from './scoped';

export const BASE = '/v1/employer';

export const employerApi = {
    ...scopedApi(BASE),
    dashboard: (params: Record<string, unknown> = {}) => employerApi.get('/dashboard', { params }),
};

export default employerApi;
