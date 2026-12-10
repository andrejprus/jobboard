import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { ApiEnvelope } from '@/types/api';
import type { PublicJob, PublicJobPage, SimilarJobsResponse } from '@/types/openapi.generated';
import type { SearchParams } from '../utils/searchFilters';

export const publicJobs = {
    list: (params: SearchParams, options?: RequestOptions) => api.get<PublicJobPage>('/jobs', { params, ...options }),
    similar: (slug: string, options?: RequestOptions) => api.get<SimilarJobsResponse>(`/v1/public/jobs/${encodeURIComponent(slug)}/similar`, options),
    preview: (slug: string, options?: RequestOptions) => api.get<ApiEnvelope<PublicJob>>(`/v1/public/jobs/${encodeURIComponent(slug)}`, options),
    detail: (slug: string, ...request: [options?: RequestOptions]) => api.get<ApiEnvelope<PublicJob>>(`/jobs/${encodeURIComponent(slug)}`, ...request),
};
