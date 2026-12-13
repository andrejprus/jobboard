import { describe, expect, it } from 'vitest';
import { parseQuery, stringifyQuery } from 'vue-router';
import { routeLanguageGroups } from '@/localization/groups';
import { JobSearchSort } from '@/generated/enums';
import {
    fieldLabels, sameFilters, sameSidebarFilters, searchQuery, searchSelection, selectedIds, withLocation, withOccupations, withoutFilter, withSalaryUnits,
    type SearchSelection,
} from '../utils/searchFilters';

describe('job search filter transitions', () => {
    it('loads every filter label and schedule options for public and candidate searches', () => {
        for (const route of [{ name: 'jobs', meta: {} }, { name: 'candidate.jobs', meta: { cabinet: 'candidate' } }]) {
            const groups = routeLanguageGroups(route);
            for (const label of Object.values(fieldLabels)) expect(groups, label).toContain(label.split('.')[0]);
            expect(groups).toContain('enums');
        }
    });

    it('applies the same normalization to a draft and a shared address without mutating either', () => {
        const input = {
            q: '  engineer  ', skills: [' 4', '4', '8', ''], salary_min: ' 9,40 ', profession_code: '011002',
            country_code: 'LT', schedule_type: ' ', city_id: undefined,
        };
        const selection = searchSelection(input);
        expect(selection).toEqual({ q: 'engineer', skills: ['4', '8'], salary_min: '9.40', profession_code: '011002', country_code: 'LT' });
        expect(input.skills).toEqual([' 4', '4', '8', '']);
        expect(searchSelection(parseQuery(stringifyQuery(searchQuery(selection))))).toEqual(selection);
        expect(sameFilters(selection, { ...selection, skills: ['4', '8'] })).toBe(true);
        expect(sameFilters(selection, { ...selection, skills: ['4'] })).toBe(false);
        expect(sameSidebarFilters(selection, { ...selection, q: '', sort: JobSearchSort.SalaryDesc })).toBe(true);
    });

    it('keeps profession details when the same branches are selected in a different order', () => {
        const initial = {
            category_id: '4', category_ids: ['8', '4'], category_key: 'health', subcategory_id: '11',
            subcategory_code: '0011', profession_id: '9', profession_ids: ['33'], specialization_id: '14', skills: ['2'],
        };
        expect(selectedIds(initial, 'category_id')).toEqual(['8', '4']);
        const kept = withOccupations(initial, ['4', '8'], ['11']);
        expect(kept).toEqual({
            category_ids: ['4', '8'], subcategory_ids: ['11'], profession_id: '9', profession_ids: ['33'],
            specialization_id: '14', skills: ['2'],
        });
        expect(withOccupations(kept, ['4'], ['12'])).toEqual({ category_ids: ['4'], subcategory_ids: ['12'], skills: ['2'] });
        expect(withoutFilter(kept, 'category_ids', '8').category_ids).toEqual(['4']);
        expect(withoutFilter(kept, 'subcategory_ids', '11').subcategory_ids).toBeUndefined();
        expect(initial.category_ids).toEqual(['8', '4']);
    });

    it('drops stale location names and clears a radius when changing the selected city', () => {
        const initial = { country: 'Lithuania', city: 'Vilnius', location: 'Vilnius', city_id: '7', radius_km: '20' };
        const restored = withLocation(initial, { country: 'LT', region: 2, city: 7 });
        expect(searchSelection(restored)).toEqual({ country_code: 'LT', region_id: '2', city_id: '7', radius_km: '20' });
        expect(withLocation(restored, { country: 'LT', region: 2, city: 8 }).radius_km).toBeUndefined();
        expect(searchSelection(withoutFilter(restored, 'country_code'))).toEqual({});
    });

    it('uses the same pay units for amount entry and sorting, and drops incompatible dependent values', () => {
        const draft: SearchSelection = { sort: JobSearchSort.SalaryAsc, salary_min: '20.00', salary_max: '30' };
        const selection = withSalaryUnits(draft);
        expect(selection).toEqual({ ...draft, salary_currency: 'EUR', salary_period: 'reported' });
        expect(withoutFilter(selection, 'salary_period')).toEqual({ salary_currency: 'EUR' });
        expect(withSalaryUnits({ salary_currency: 'USD', salary_period: 'hourly' }))
            .toEqual({ salary_currency: 'USD', salary_period: 'hourly' });
    });
});
