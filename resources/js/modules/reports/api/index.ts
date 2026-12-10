import api from '@/api/client';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';

export const loadRecruitmentReport = (...request: [options?: RequestOptions]) =>
    employerApi.get('/reports', ...request);

export const submitContentReport = (path: `/${string}`, ...request: [input?: unknown, options?: RequestOptions]) =>
    api.post(path, ...request);
