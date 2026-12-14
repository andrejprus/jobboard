import * as apiRoutes from '@/generated/apiRoutes';
import api from './client';
import type { RequestOptions } from './client';
import type { OccupationRecommendationsResponse, PublicReferenceEntry, PublicReferencePage } from '@/types/openapi.generated';

export type ReferenceEntry = Pick<PublicReferenceEntry, 'id' | 'registry_id' | 'code' | 'name' | 'parent_id'>;

export function loadReferencePage(kind: string, options: RequestOptions) {
    return api.get<PublicReferencePage>(apiRoutes.audiencePublicReferencesIndex(kind), options);
}

export interface ProfessionScope {
    category_ids?: readonly (string | number)[];
    subcategory_ids?: readonly (string | number)[];
}

type NameSource =
    | { kind: 'professions'; scope?: ProfessionScope }
    | { kind: 'positions'; parentId?: number }
    | { kind: 'certifications' };

export async function searchReferenceNames(query: string, locale: string, signal: AbortSignal, source: NameSource) {
    // The catalog endpoint accepts a shorter term than a free-form title.
    if (signal.aborted || Array.from(query).length > 100) return [];
    const filters = source.kind === 'professions' ? { group_names: 1, ...source.scope }
        : source.kind === 'positions' && source.parentId ? { parent_id: source.parentId, include_narrower: 1 } : {};
    const { data } = await loadReferencePage(source.kind, {
        params: { locale, q: query, ...filters }, signal,
    });
    return signal.aborted ? [] : data.data.map(entry => entry.name);
}

export function loadOccupationRecommendations(profession: number, options: RequestOptions) {
    return api.get<OccupationRecommendationsResponse>(apiRoutes.audiencePublicReferencesProfessionsRecommendations(profession), options);
}
