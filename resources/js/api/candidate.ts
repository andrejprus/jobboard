import * as apiRoutes from '@/generated/apiRoutes';
import { scopedApi } from './scoped';
import type { CandidateDashboardResponse } from '@/types/openapi.generated';

export const BASE = '/v1/candidate';

export const candidateApi = {
    ...scopedApi(BASE),
    dashboard: (params: Record<string, unknown> = {}) => candidateApi.get<CandidateDashboardResponse>(apiRoutes.audienceCandidateDashboard(), { params }),
};

export default candidateApi;
