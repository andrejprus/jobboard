import * as apiRoutes from '@/generated/apiRoutes';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';

export const createTalentPool = (...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post(apiRoutes.audienceEmployerTalentPoolStore(), ...request);

export const removeTalentPoolMember = (poolId: string | number, applicationId: string | number, ...request: [options?: RequestOptions]) =>
    employerApi.delete(apiRoutes.audienceEmployerTalentPoolEntriesDelete(poolId, applicationId), ...request);

export const saveTalentPoolMember = (poolId: string | number, applicationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.put(apiRoutes.audienceEmployerTalentPoolEntriesSave(poolId, applicationId), ...request);
