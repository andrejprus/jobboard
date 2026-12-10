import api from './client';
import type { RequestOptions } from './client';
import type { PublicReferenceEntry, PublicReferencePage } from '@/types/openapi.generated';

export type ReferenceEntry = Pick<PublicReferenceEntry, 'id' | 'registry_id' | 'code' | 'name' | 'parent_id'>;

export function loadReferencePage(kind: string, options: RequestOptions) {
    return api.get<PublicReferencePage>(`/v1/public/references/${encodeURIComponent(kind)}`, options);
}
