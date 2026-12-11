import * as apiRoutes from '@/generated/apiRoutes';
import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { ApiEnvelope } from '@/types/api';
import type { PublicJob, PublicJobPage, SimilarJobsResponse } from '@/types/openapi.generated';
import type { SearchParams } from '../utils/searchFilters';

export const publicJobs = {
    list: (params: SearchParams, options?: RequestOptions) => api.get<PublicJobPage>(apiRoutes.legacyJobsIndex(), { params, ...options }),
    similar: (slug: string, options?: RequestOptions) => api.get<SimilarJobsResponse>(apiRoutes.audiencePublicJobsSimilar(slug), options),
    preview: (slug: string, options?: RequestOptions) => api.get<ApiEnvelope<PublicJob>>(apiRoutes.audiencePublicJobsShow(slug), options),
    detail: (slug: string, ...request: [options?: RequestOptions]) => api.get<ApiEnvelope<PublicJob>>(apiRoutes.legacyJobsShow(slug), ...request),
};
