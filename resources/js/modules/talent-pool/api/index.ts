import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';

export const createTalentPool = (...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post('/talent-pool', ...request);

export const removeTalentPoolMember = (poolId: string | number, applicationId: string | number, ...request: [options?: RequestOptions]) =>
    employerApi.delete(`/talent-pool/${poolId}/applications/${applicationId}`, ...request);

export const saveTalentPoolMember = (poolId: string | number, applicationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.put(`/talent-pool/${poolId}/applications/${applicationId}`, ...request);
