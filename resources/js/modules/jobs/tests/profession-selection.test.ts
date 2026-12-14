import { describe, expect, it } from 'vitest';
import { parseQuery, stringifyQuery } from 'vue-router';
import { professionGroups } from '../utils/professionGroups';
import { JobSearchSort } from '@/generated/enums';
import {
    activeFilterLabels, savedSearchLocation, savedSearchSelection, searchQuery, searchSelection, searchSignature,
    selectedIds, withOccupations, withProfessions, withoutFilter, type SearchSelection,
} from '../utils/searchFilters';

const restored = (selection: SearchSelection) => searchSelection(parseQuery(stringifyQuery(searchQuery(selection))));

describe('profession search selection', () => {
    it('groups resolved translations only and keeps unknown ids independent', () => {
        const names = ['advokatas', 'Advokatas', 'Café', 'CAFE\u0301', 'Cafe', 'Cafe+'];
        const groups = professionGroups(['0', '1', '2', '3', '4', '5', '6', '7'], id => names[Number(id)]);
        expect(groups.map(group => group.ids)).toEqual([['0', '1'], ['2', '3'], ['4'], ['5'], ['6'], ['7']]);
        expect(groups[0].label).toBe('Advokatas');
        expect(professionGroups(['0', '1'], id => ['Advocate', 'lawyer'][Number(id)])).toHaveLength(2);
    });

    it('keeps the selected country and category independent of the number of professions', () => {
        const filters = searchSelection(parseQuery('country_code=SE&category_id=1'));
        const single = withProfessions(filters, [' 12 ', '', '12']);
        expect(single).toStrictEqual({ country_code: 'SE', category_id: '1', profession_id: '12' });
        expect(restored(single)).toStrictEqual(single);

        const several = withProfessions(single, ['12', '14', ' 12 ']);
        expect(several).toStrictEqual({ country_code: 'SE', category_id: '1', profession_ids: ['12', '14'] });
        expect(searchQuery(several)).toStrictEqual({ country_code: 'SE', category_id: '1', 'profession_ids[]': ['12', '14'] });
        expect(restored(several)).toStrictEqual(several);
        expect(withProfessions(several, [])).toStrictEqual(filters);
        expect(withProfessions({}, ['14'])).toStrictEqual({ profession_id: '14' });
        expect(single.profession_id).toBe('12');
    });

    it('keeps all deliberate groups and unrelated options when replacing older IDs and a catalog code', () => {
        const base: SearchSelection = {
            country_code: 'SE', region_id: '35', category_ids: ['1', '4'], subcategory_ids: ['22', '8'],
            q: 'Engineer', skills: ['23'], only_new: '1', sort: JobSearchSort.SalaryDesc,
        };
        const initial = { ...base, profession_id: '12', profession_ids: ['14', '12'], profession_code: '011002', specialization_id: '33' };
        expect(selectedIds(initial, 'profession_id')).toEqual(['14', '12']);
        expect(withProfessions(initial, ['18'])).toStrictEqual({ ...base, profession_id: '18' });
        expect(withProfessions(initial, ['14', '16'])).toStrictEqual({ ...base, profession_ids: ['14', '16'] });
        expect(withProfessions(initial, [])).toStrictEqual(base);
        expect(initial.profession_code).toBe('011002');
        expect(initial.profession_ids).toEqual(['14', '12']);
    });

    it('only keeps the specialization when the same single profession is confirmed', () => {
        const initial = { profession_id: '12', specialization_id: '33' };
        expect(withProfessions(initial, ['12', '12'])).toStrictEqual(initial);
        expect(withProfessions(initial, ['13'])).toStrictEqual({ profession_id: '13' });
        expect(withProfessions(initial, ['12', '14'])).toStrictEqual({ profession_ids: ['12', '14'] });
        expect(withProfessions(initial, [])).toStrictEqual({});
        expect(withProfessions({ profession_code: '011002', specialization_id: '33' }, ['12'])).toStrictEqual({ profession_id: '12' });
    });

    it('reads repeated and bracketed URL keys without changing old codes into numeric IDs', () => {
        const filters = searchSelection(parseQuery('profession_id=12&profession_id=14&profession_ids[]=15&profession_id[]=17&profession_ids[]=12'));
        expect(selectedIds(filters, 'profession_id')).toEqual(['15', '12', '14', '17']);
        expect(restored(filters)).toStrictEqual(filters);
        const legacy = searchSelection(parseQuery('profession_code=011002&profession_ids[]=14&country_code=SE'));
        expect(legacy).toStrictEqual({ profession_code: '011002', profession_ids: ['14'], country_code: 'SE' });
        expect(withProfessions(legacy, ['16'])).toStrictEqual({ profession_id: '16', country_code: 'SE' });
    });

    it('compares saved selections by all unique IDs and restores the candidate URL', () => {
        const filters = { profession_id: 12, profession_ids: [14, 14], country_code: 'SE' };
        const expected = { profession_ids: ['12', '14'], country_code: 'SE' };
        expect(searchSignature(filters)).toBe(searchSignature(expected));
        expect(searchSignature(filters)).not.toBe(searchSignature({ ...expected, profession_ids: ['14'] }));
        expect(searchSignature({ profession_id: 12 })).toBe(searchSignature({ profession_ids: ['12'] }));
        const saved = savedSearchLocation({ id: 8, filters: { 'profession_id[]': [12, 14, 12], country_code: 'SE' } });
        expect(saved.query).toStrictEqual({ 'profession_ids[]': ['12', '14'], country_code: 'SE', saved_search_id: '8' });
        expect(savedSearchSelection(saved.query)).toStrictEqual(expected);
    });

    it('removes one chip at a time and keeps only labels for the remaining IDs across field changes', () => {
        const initial = { country_code: 'SE', profession_ids: ['12', '14', '16'], specialization_id: '33' };
        const pair = withoutFilter(initial, 'profession_ids', '14');
        expect(pair).toStrictEqual({ country_code: 'SE', profession_ids: ['12', '16'] });
        const single = withoutFilter(pair, 'profession_ids', '12');
        expect(single).toStrictEqual({ country_code: 'SE', profession_id: '16' });
        const labels = activeFilterLabels(single, {}, { 'profession_ids:12': 'Teacher', 'profession_ids:16': 'Driver', 'specialization_id:33': 'Old' });
        expect(labels).toEqual({ 'profession_id:16': 'Driver' });
        expect(activeFilterLabels(pair, { 'profession_ids:12': 'Teacher' }, labels)).toEqual({ 'profession_ids:12': 'Teacher', 'profession_ids:16': 'Driver' });
        expect(withoutFilter(single, 'profession_id')).toStrictEqual({ country_code: 'SE' });
        expect(withoutFilter(initial, 'profession_ids')).toStrictEqual({ country_code: 'SE' });
        expect(initial.profession_ids).toEqual(['12', '14', '16']);
    });

    it('removes IDs shared by older URL forms and keeps unresolved catalog codes distinct', () => {
        const mixed = { profession_id: '12', profession_ids: ['12', '14'], specialization_id: '33' };
        expect(withoutFilter(mixed, 'profession_id')).toStrictEqual({ profession_id: '14' });
        expect(withoutFilter(mixed, 'profession_ids', '12')).toStrictEqual({ profession_id: '14' });
        const coded = { profession_code: '011002', profession_ids: ['12', '14'], specialization_id: '33' };
        expect(withoutFilter(coded, 'profession_ids', '14')).toStrictEqual({ profession_code: '011002', profession_ids: ['12'] });
        expect(withoutFilter(coded, 'profession_code')).toStrictEqual({ profession_ids: ['12', '14'] });
    });

    it('keeps a selection for reordered groups and clears it when a new category restricts the search', () => {
        const initial = { category_ids: ['1', '2'], subcategory_ids: ['7'], profession_ids: ['12', '14'], country_code: 'SE' };
        expect(withOccupations(initial, ['2', '1'], ['7']).profession_ids).toEqual(['12', '14']);
        expect(withOccupations(initial, ['3'], [])).toStrictEqual({ category_ids: ['3'], country_code: 'SE' });
        expect(withOccupations(initial, [], [])).toStrictEqual({ profession_ids: ['12', '14'], country_code: 'SE' });
    });

    it('resets professions when chip removal narrows groups but keeps them if all groups are removed', () => {
        const initial = { category_ids: ['1', '2'], subcategory_ids: ['7'], profession_ids: ['12', '14'], country_code: 'SE' };
        const parents = { '7': '1', '8': '1' };
        expect(withoutFilter(initial, 'category_ids', '1', parents)).toStrictEqual({ category_ids: ['2'], country_code: 'SE' });
        expect(withoutFilter(initial, 'subcategory_ids', '7', parents)).toStrictEqual({ category_ids: ['2'], country_code: 'SE' });
        const single = { category_ids: ['1'], subcategory_ids: ['7', '8'], profession_id: '12', specialization_id: '33' };
        expect(withoutFilter(single, 'subcategory_ids', '8', parents)).toStrictEqual({ category_ids: ['1'], subcategory_ids: ['7'] });
        expect(withoutFilter(single, 'category_ids', '1', parents)).toStrictEqual({ profession_id: '12', specialization_id: '33' });
    });
});
