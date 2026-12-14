import { useLanguageStore } from '@/stores/language';

export const managedCollections = ['offices', 'departments', 'contacts', 'company_social_links', 'catalog_selections', 'hiring_stages', 'certifications'];

export function removedCompanyRows(previous, next, t = useLanguageStore().text) {
    const removed = [];
    for (const key of managedCollections) {
        if (!Array.isArray(previous?.[key]) || !Array.isArray(next?.[key])) continue;
        const remaining = new Set(next[key].map(row => row?.id));
        previous[key].forEach((row, index) => {
            if (!row?.id || remaining.has(row.id)) return;
            const label = row.name || row.title || row.label || row.contact_person || row.value || row.url || String(index + 1);
            removed.push(t('company.manager.section.' + key) + ' · ' + label);
        });
    }
    return removed;
}
