import * as apiRoutes from '@/generated/apiRoutes';
import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { JobDetailSectionLayout, JobDetailSectionsResponse, PublicJobDetailSectionsResponse } from '@/types/openapi.generated';

export const loadJobDetailSections = (options?: RequestOptions) =>
    api.get<PublicJobDetailSectionsResponse>(apiRoutes.configPagesJobDetails(), options);

export const loadJobDetailSectionLayout = (options?: RequestOptions) =>
    api.get<JobDetailSectionsResponse>(apiRoutes.audienceAdminPageSectionsJobDetailsShow(), options);

export const publishJobDetailSectionLayout = (layout: JobDetailSectionLayout, options?: RequestOptions) =>
    api.patch<JobDetailSectionsResponse>(apiRoutes.audienceAdminPageSectionsJobDetailsUpdate(), layout, options);
