import { describe, expect, it, vi } from 'vitest';
import { computed, ref } from 'vue';
import { useOccupationSelection } from '@/components/forms/useOccupationSelection';

const initial = {
    category_key: 'technology', subcategory_code: '2512', profession_code: '251203',
    specialization_id: 801, job_title: 'Engineer', skills: [2, 4],
};
const technology = {
    categories: ['technology'], subcategories: ['2512'],
    category: { id: 3, registry_id: 405 }, subcategory: { id: 98, category_id: 3 },
};

describe('shared candidate occupation selection', () => {
    it('commits both codes in one controlled model update and clears incompatible descendants only', () => {
        const emit = vi.fn();
        const selection = useOccupationSelection(computed({ get: () => initial, set: emit }));
        const picker = selection.picker('subcategory_code');
        expect(picker).toMatchObject({ category: 'technology', subcategory: '2512', display: 'subcategory',
            categoryKey: 'code', subcategoryKey: 'code' });
        selection.resolved('profession_code', { id: 500 });
        picker.onResolved(technology);
        expect(selection.parent('profession_code')).toBe(98);
        picker.onApply(technology);
        expect(emit).not.toHaveBeenCalled();
        expect(selection.parent('specialization_id')).toBe(500);
        picker.onApply({ categories: ['health'], subcategories: ['0110'],
            category: { id: 7, registry_id: 412 }, subcategory: { id: 901 } });
        expect(emit).toHaveBeenCalledExactlyOnceWith({
            ...initial, category_key: 'health', subcategory_code: '0110', profession_code: null, specialization_id: null,
        });
        expect(selection.parent('subcategory_code')).toBe(412);
        expect(selection.parent('profession_code')).toBe(901);
        expect(selection.parent('specialization_id')).toBeUndefined();
    });

    it('uses the parent registry ID when only the category remains, then allows unfiltered lookup', () => {
        const model = ref({ ...initial });
        const selection = useOccupationSelection(model);
        selection.picker('subcategory_code').onApply({ ...technology, subcategories: [], subcategory: undefined });
        expect(model.value).toMatchObject({ category_key: 'technology', subcategory_code: null, profession_code: null });
        expect(selection.parent('profession_code')).toBe(405);
        selection.picker('category_key').onApply({ categories: [], subcategories: [] });
        expect(model.value.category_key).toBeNull();
        expect(selection.parent('profession_code')).toBeUndefined();
    });
});
