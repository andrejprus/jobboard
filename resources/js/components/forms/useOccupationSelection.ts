import { ref, type Ref } from 'vue';
import type { PublicReferenceEntry } from '@/types/openapi.generated';

export const occupationFields = {
    category_key: { label: 'common.ui.professional-category', lookup: 'categories' },
    subcategory_code: { label: 'common.ui.subcategory', lookup: 'subcategories' },
    profession_code: { label: 'candidate.profile.professionCatalogLabel', lookup: 'professions' },
    specialization_id: { label: 'candidate.profile.catalogSpecialization', lookup: 'positions' },
} as const;

export function useOccupationSelection(model: Ref<Record<string, unknown>>) {
    const category = ref<number>();
    const branch = ref<number>();
    const profession = ref<number>();

    function resolved(name: string, entry?: PublicReferenceEntry) {
        if (name === 'category_key') category.value = entry?.registry_id ?? undefined;
        if (name === 'subcategory_code') branch.value = entry?.id;
        if (name === 'profession_code') profession.value = entry?.id;
    }

    function parent(name: string) {
        if (name === 'subcategory_code') return category.value;
        if (name === 'profession_code') return branch.value ?? category.value;
        if (name === 'specialization_id') return profession.value;
    }

    function select(name: string, entry?: PublicReferenceEntry) {
        const previous = model.value;
        const code = (name.endsWith('_id') ? entry?.id : entry?.code) ?? null;
        const sameRecord = previous[name] === code;
        const path = name === 'profession_code' && entry ? {
            category_key: entry.category_key ?? null,
            subcategory_code: entry.subcategory_code ?? null,
        } : undefined;
        if (sameRecord && (!path || (previous.category_key === path.category_key && previous.subcategory_code === path.subcategory_code))) return;
        const next: Record<string, unknown> = { ...previous, [name]: code };
        if (!sameRecord && ['category_key', 'subcategory_code', 'profession_code'].includes(name) && previous.specialization_id != null) {
            next.specialization_id = null;
        }
        if (name === 'category_key') {
            branch.value = undefined;
            profession.value = undefined;
            next.subcategory_code = null;
            next.profession_code = null;
        } else if (name === 'subcategory_code') {
            profession.value = undefined;
            next.profession_code = null;
            if (entry?.category_key) next.category_key = entry.category_key;
        } else if (path) {
            if (previous.category_key !== path.category_key) category.value = undefined;
            branch.value = entry?.subcategory_id;
            Object.assign(next, path);
        }
        resolved(name, entry);
        model.value = next;
    }

    return { select, parent, resolved };
}
