import * as apiRoutes from '@/generated/apiRoutes';
import api from './client';
import type { RequestOptions } from './client';
import type { OccupationRecommendationsResponse, PublicReferenceEntry, PublicReferencePage } from '@/types/openapi.generated';

export type ReferenceEntry = Pick<PublicReferenceEntry, 'id' | 'registry_id' | 'code' | 'name' | 'parent_id'>;

export function loadReferencePage(kind: string, options: RequestOptions) {
    return api.get<PublicReferencePage>(apiRoutes.audiencePublicReferencesIndex(kind), options);
}

export function loadOccupationRecommendations(profession: number, options: RequestOptions) {
    return api.get<OccupationRecommendationsResponse>(apiRoutes.audiencePublicReferencesProfessionsRecommendations(profession), options);
}
