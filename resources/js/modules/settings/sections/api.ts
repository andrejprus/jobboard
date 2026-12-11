import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { JobDetailSectionLayout, JobDetailSectionsResponse, PublicJobDetailSectionsResponse } from '@/types/openapi.generated';

const editorPath = '/v1/admin/page-sections/job-details';

export const loadJobDetailSections = (options?: RequestOptions) =>
    api.get<PublicJobDetailSectionsResponse>('/v1/config/pages/job-details', options);

export const loadJobDetailSectionLayout = (options?: RequestOptions) =>
    api.get<JobDetailSectionsResponse>(editorPath, options);

export const publishJobDetailSectionLayout = (layout: JobDetailSectionLayout, options?: RequestOptions) =>
    api.patch<JobDetailSectionsResponse>(editorPath, layout, options);
