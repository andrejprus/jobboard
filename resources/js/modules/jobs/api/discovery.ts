import * as apiRoutes from '@/generated/apiRoutes';
import api, { type RequestOptions } from '@/api/client';
import type { JobDiscoveryResponse, TaxonomyEntryResponse, PublicReferencePage } from '@/types/openapi.generated';

export function loadJobDiscovery(kind: JobDiscoveryResponse['data']['kind'], entry: string | null, page: number, options: RequestOptions) {
    return api.get<JobDiscoveryResponse>(entry === null ? apiRoutes.audiencePublicJobDiscoveryIndex(kind) : apiRoutes.audiencePublicJobDiscoveryShow(kind, entry), {
        ...options,
        params: { page },
    });
}

export type ProfessionList = 'specializations' | 'related';

export function loadProfessionProfile(profession: number, options: RequestOptions) {
    return api.get<TaxonomyEntryResponse>(apiRoutes.taxonomyProfessionsShow(profession), options);
}

export function loadProfessionList(list: ProfessionList, profession: number, options: RequestOptions) {
    const route = list === 'specializations' ? apiRoutes.taxonomyProfessionsSpecializations : apiRoutes.taxonomyProfessionsRelated;
    return api.get<PublicReferencePage>(route(profession), options);
}
