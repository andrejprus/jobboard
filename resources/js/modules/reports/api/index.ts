import * as apiRoutes from '@/generated/apiRoutes';
import api from '@/api/client';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';

export const recruitmentReportUrl = (params: URLSearchParams) => api.getUri({ url: apiRoutes.audienceEmployerReports(), params });

export const loadRecruitmentReport = (...request: [options?: RequestOptions]) =>
    employerApi.get(apiRoutes.audienceEmployerReports(), ...request);

export const submitContentReport = (path: `/${string}`, ...request: [input?: unknown, options?: RequestOptions]) =>
    api.post(path, ...request);
