import * as apiRoutes from '@/generated/apiRoutes';
import api, { type RequestOptions } from '@/api/client';
import type { JobDiscoveryResponse } from '@/types/openapi.generated';

export function loadJobDiscovery(kind: JobDiscoveryResponse['data']['kind'], entry: string | null, page: number, options: RequestOptions) {
    return api.get<JobDiscoveryResponse>(entry === null ? apiRoutes.audiencePublicJobDiscoveryIndex(kind) : apiRoutes.audiencePublicJobDiscoveryShow(kind, entry), {
        ...options,
        params: { page },
    });
}
