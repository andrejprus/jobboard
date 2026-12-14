import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { parseQuery, stringifyQuery } from 'vue-router';
import JobFilterChips from '../components/JobFilterChips.vue';
import {
    activeFilterLabels, savedSearchLocation, searchQuery, searchSelection, searchSignature, withoutFilter,
    type SearchSelection,
} from '../utils/searchFilters';

vi.mock('@/stores/language', () => ({
    useLanguageStore: () => ({ text: (key: string) => key }),
}));

const filters: SearchSelection = {
    salary_type: 'variable',
    min_openings: '2',
    max_weekly_hours: '36',
    workload_percent: '75',
    languages: ['sv', 'fi'],
    driving_license_required: '1',
    access_to_own_car: '1',
    experience_required: '1',
    schedule_type: 'night_shift',
    contract_type: 'permanent',
    business_travel_required: '1',
    certifications: ['11', '28'],
    skills: ['17', '19'],
};

describe('additional job filters', () => {
    it('preserves list entries on server requests and Vue Router navigation', () => {
        const query = parseQuery(stringifyQuery(searchQuery(filters)));
        expect(query['certifications[]']).toEqual(['11', '28']);
        expect(query['skills[]']).toEqual(['17', '19']);
        expect(searchSelection(query)).toEqual(filters);
        expect(searchSelection({ certifications: '11', business_travel_required: '0' })).toEqual({ certifications: ['11'] });
    });

    it('restores a saved search with typed values and order-independent selections', () => {
        const saved = { ...filters, business_travel_required: true, certifications: [28, 11] };
        const location = savedSearchLocation({ id: 33, filters: saved });
        expect(location.query.saved_search_id).toBe('33');
        expect(searchSignature(searchSelection(parseQuery(stringifyQuery(location.query))))).toEqual(searchSignature(filters));
    });

    it('shows the localized schedule, contract and certifications and removes one certificate by id', async () => {
        const wrapper = mount(JobFilterChips, {
            props: {
                filters,
                labels: { 'certifications:11': 'Analytics associate', 'contract_type:permanent': 'Permanent' },
            },
            global: { stubs: { UiButton: { template: '<button><slot /></button>' }, UiIcon: true } },
        });
        expect(wrapper.text()).toContain('enums.job_schedule_type.night_shift.label');
        expect(wrapper.text()).toContain('Permanent');
        expect(wrapper.text()).toContain('jobs.external.drivingLicenseRequired');
        expect(wrapper.text()).toContain('jobs.external.ownCarRequired');
        expect(wrapper.text()).toContain('jobs.external.experienceRequired');
        expect(wrapper.text()).toContain('jobs.external.scopePercent');
        expect(wrapper.text()).toContain('75');
        expect(wrapper.text()).toContain('jobForm.fields.businessTravel');
        const chip = wrapper.findAll('li button').find((button) => button.text().includes('Analytics associate'));
        expect(chip).toBeDefined();
        await chip?.trigger('click');
        expect(wrapper.emitted('remove')).toEqual([['certifications', '11']]);
        wrapper.unmount();
    });

    it('clears only the selected filter and discards stale display labels', () => {
        const remaining = withoutFilter(filters, 'certifications');
        expect(remaining.certifications).toBeUndefined();
        expect(remaining.skills).toEqual(filters.skills);
        expect(remaining.business_travel_required).toBe('1');
        expect(withoutFilter(filters, 'business_travel_required').business_travel_required).toBeUndefined();
        expect(activeFilterLabels(remaining, { 'contract_type:permanent': 'Permanent' }, {
            'certifications:11': 'Analytics associate',
        })).toEqual({ 'contract_type:permanent': 'Permanent' });
    });
});
