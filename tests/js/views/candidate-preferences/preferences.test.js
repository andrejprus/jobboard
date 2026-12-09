import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '@/services/api';
import PreferencesView from '@/modules/candidate/preferences/PreferencesView.vue';
import { flushPromises, httpError, mountPage, seeker } from '../../helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

const root = '/v1/candidate';
const reference = '/v1/public/references/';
const defaults = { desired_job_title: 'Backend developer', preferred_countries: [], willing_to_relocate: false };
const dictionaries = {
    categories: [{ id: 8, name: 'Engineering' }],
    industries: [{ id: 18, name: 'Technology' }],
    countries: [{ id: 10, code: 'lt', name: 'Lithuania' }, { id: 11, code: 'lv', name: 'Latvia' }],
    regions: [{ id: 20, code: 'vilnius-region', name: 'Vilnius region', parent_id: 10 }],
    cities: [{ id: 21, code: 'vilnius', name: 'Vilnius', parent_id: 20 }, { id: 22, code: 'riga', name: 'Riga', parent_id: 11 }],
    employment_types: [{ id: 30, name: 'Full time' }],
    work_formats: [{ id: 40, code: 'remote', name: 'Remote' }],
    contract_types: [{ id: 50, code: 'permanent', name: 'Permanent' }],
    currencies: [{ id: 60, code: 'eur', name: 'Euro' }],
};

function get(path, preferences = defaults) {
    if (path === root + '/preferences') return { data: { data: preferences } };
    if (path === root + '/privacy') return { data: { data: { recommendations_enabled: true } } };
    if (path.startsWith(reference)) return { data: { data: dictionaries[path.slice(reference.length)] ?? [] } };
    throw new Error(`Unexpected GET ${path}`);
}

beforeEach(() => {
    vi.clearAllMocks();
    api.get.mockImplementation(async (path) => get(path));
});

async function view() {
    return mountPage(PreferencesView, { path: '/candidate/preferences', user: seeker });
}

describe('work preferences', () => {
    it('uses the dedicated route and loads the stored profile and managed choices', async () => {
        const { wrapper, router } = await view();
        expect(router.currentRoute.value.name).toBe('candidate.preferences');
        expect(wrapper.find('h1').text()).toBe('Work preferences');
        expect(wrapper.find('#desired_job_title').element.value).toBe('Backend developer');
        expect(wrapper.find('#preferred_industries').text()).toContain('Technology');
        expect(wrapper.find('#desired_categories').text()).toContain('Engineering');
        expect(wrapper.find('#willing_to_relocate').find('option:checked').text()).toBe('No');
        expect(wrapper.find('#willing_to_travel').find('option:checked').text()).toBe('No preference');
        expect(wrapper.find('a[href="/candidate/recommendations"]').exists()).toBe(true);
        expect(api.patch).not.toHaveBeenCalled();
        wrapper.unmount();
    });

    it('filters incompatible location choices and submits only the preferences changed by the candidate', async () => {
        const { wrapper } = await view();
        await wrapper.find('#preferred_countries').setValue(['LT']);
        await wrapper.find('#preferred_regions').setValue(['20']);
        expect(wrapper.find('#preferred_cities').text()).toContain('Vilnius');
        expect(wrapper.find('#preferred_cities').text()).not.toContain('Riga');
        await wrapper.find('#preferred_cities').setValue(['21']);
        await wrapper.find('#expected_salary_min').setValue('3400.25');
        await wrapper.find('#expected_salary_currency').setValue('EUR');
        await wrapper.find('#expected_salary_period').setValue('monthly');
        await wrapper.find('#notice_period').setValue('0');

        const patch = {
            preferred_countries: ['LT'], preferred_regions: [20], preferred_cities: [21],
            expected_salary_min: '3400.25', expected_salary_currency: 'EUR', expected_salary_period: 'monthly', notice_period: 0,
        };
        api.patch.mockResolvedValue({ data: { data: { ...defaults, ...patch } } });
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.patch).toHaveBeenCalledWith(root + '/preferences', patch, undefined);
        expect(wrapper.text()).toContain('Work preferences saved.');
        expect(wrapper.find('#desired_job_title').element.value).toBe('Backend developer');
        wrapper.unmount();
    });

    it('distinguishes removing a preference from selecting No and links server validation to the field', async () => {
        const { wrapper } = await view();
        await wrapper.find('#willing_to_relocate option').setValue();
        await wrapper.find('#preferred_cities').setValue(['21']);
        api.patch.mockRejectedValue(httpError(422, { errors: { 'preferred_cities.0': ['Choose a city in the selected region.'] } }));
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.patch).toHaveBeenCalledWith(root + '/preferences', { willing_to_relocate: null, preferred_cities: [21] }, undefined);
        expect(wrapper.find('#preferred_cities').attributes('aria-invalid')).toBe('true');
        expect(wrapper.find('a[href="#preferred_cities"]').text()).toContain('Choose a city in the selected region.');
        expect(wrapper.find('#willing_to_relocate').find('option:checked').text()).toBe('No preference');
        wrapper.unmount();
    });

    it('recovers from a read failure without submitting a default form', async () => {
        api.get.mockImplementationOnce(async () => { throw httpError(500, { message: 'Temporary read failure.' }); });
        const { wrapper } = await view();
        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.text()).toContain('Temporary read failure.');
        await wrapper.find('[data-test="state-action"]').trigger('click');
        await flushPromises();

        expect(wrapper.find('form').exists()).toBe(true);
        expect(api.patch).not.toHaveBeenCalled();
        wrapper.unmount();
    });
});
