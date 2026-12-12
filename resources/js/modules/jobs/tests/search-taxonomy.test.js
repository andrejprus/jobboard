import { describe, expect, it } from 'vitest';
import { activeFilterLabels, savedSearchLocation, searchQuery, searchSelection, searchSignature, withoutFilter } from '../utils/searchFilters';

describe('occupation filter links', () => {
    it('round-trips numeric and string identifiers in lists without truncating codes', () => {
        const filters = { category_ids: ['9', '8'], subcategory_ids: ['35'], profession_ids: ['20', '32'], profession_code: '011001' };
        const query = searchQuery(filters, 2, 'developer');
        expect(query['profession_ids[]']).toEqual(['20', '32']);
        expect(query).toMatchObject({ page: '2', preview: 'developer', profession_code: '011001' });
        expect(searchSelection(query)).toEqual(filters);
        const saved = savedSearchLocation({ id: 8, filters: { ...filters, profession_ids: [32, 20, 20] } });
        expect(searchSignature(searchSelection(saved.query))).toEqual(searchSignature(filters));
    });

    it('limits localized labels to current selections and drops a dependent specialization', () => {
        const applied = { profession_id: '10', specialization_id: '12', profession_ids: ['30', '40'], city_id: '5' };
        expect(activeFilterLabels(applied, { 'profession_ids:30': 'Arzt' }, { 'profession_ids:30': 'Doctor', 'profession_ids:35': 'Old' }))
            .toEqual({ 'profession_ids:30': 'Arzt' });
        expect(withoutFilter(applied, 'profession_id')).toEqual({ profession_ids: ['30', '40'], city_id: '5' });
    });
});
