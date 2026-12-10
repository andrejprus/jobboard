import api, { type RequestOptions } from '@/api/client';
import type { JobDiscoveryResponse } from '@/types/openapi.generated';

export function loadJobDiscovery(kind: JobDiscoveryResponse['data']['kind'], entry: string | null, page: number, options: RequestOptions) {
    return api.get<JobDiscoveryResponse>(`/v1/public/job-discovery/${kind}${entry === null ? '' : '/' + encodeURIComponent(entry)}`, {
        ...options,
        params: { page },
    });
}
