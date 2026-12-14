import { professionLabel } from '@/components/forms/professionCategories';
import { loadReferencePage } from '@/api/references';
import type { PublicReferenceEntry } from '@/types/openapi.generated';

// Keep each URL within the reference endpoint's page size while resolving the entire selection.
const pageSize = 20;

export async function jobReferences(kind: 'certifications' | 'professions' | 'skills' | 'subcategories', selection: (number | string)[], locale: string, signal: AbortSignal) {
    const rows: PublicReferenceEntry[] = [];
    const unique = [...new Set(selection)];
    for (let offset = 0; offset < unique.length && !signal.aborted; offset += pageSize) {
        const ids = unique.slice(offset, offset + pageSize);
        const { data } = await loadReferencePage(kind, { signal, params: { ids, locale, per_page: ids.length } });
        for (const entry of data.data) {
            rows.push(kind === 'professions' ? { ...entry, name: professionLabel(entry.name, locale) } : entry);
        }
    }
    return rows;
}
