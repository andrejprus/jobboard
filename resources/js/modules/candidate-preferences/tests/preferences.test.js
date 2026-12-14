import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import PreferencesView from '@/modules/candidate-preferences/pages/PreferencesView.vue';
import { useLanguageStore } from '@/stores/language';
import { flushPromises, httpError, mountPage, seeker } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

const root = '/v1/candidate';
const reference = '/v1/public/references/';
const defaults = { desired_job_title: 'Backend developer', preferred_countries: [], willing_to_relocate: false, desired_categories: [8] };
const dictionaries = {
    categories: [{ id: 8, name: 'Engineering' }],
    subcategories: [{ id: 102, code: '0110', name: 'Systems design', category_id: 8 }],
    industries: [{ id: 18, name: 'Technology' }],
    employment_types: [{ id: 30, name: 'Full time' }],
    work_formats: [{ id: 40, code: 'remote', name: 'Remote' }],
    contract_types: [{ id: 50, code: 'permanent', name: 'Permanent' }],
    currencies: [{ id: 60, code: 'eur', name: 'Euro' }],
};

const lithuania = { id: 10, code: 'LT', name: 'Lithuania' };
const county = { id: 20, code: 'LT-VL', name: 'Vilnius County', country_id: 10 };
const vilnius = { id: 21, name: 'Vilnius', country_id: 10, region_id: 20 };

async function choose(wrapper, suffix, name) {
    const input = wrapper.get(`#preferred_countries${suffix}`);
    await input.trigger('focus');
    const choices = wrapper.get(`[id="${input.attributes('aria-controls')}"]`);
    const match = choices.findAll('[role="option"]').find((option) => option.text().includes(name));
    await match.trigger('click');
    await flushPromises();
}

async function addVilnius(wrapper) {
    await choose(wrapper, '', 'Lithuania');
    await choose(wrapper, '-region', 'Vilnius County');
    await choose(wrapper, '-city', 'Vilnius');
    await wrapper.findAll('button').find((button) => button.text() === 'Add location preference').trigger('click');
}

function get(path, preferences = defaults) {
    if (path === root + '/preferences') return { data: { data: preferences } };
    if (path === root + '/privacy') return { data: { data: { recommendations_enabled: true } } };
    if (path.startsWith(reference)) return { data: { data: dictionaries[path.slice(reference.length)] ?? [] } };
    if (path === '/v1/countries') return { data: { data: [lithuania] } };
    if (path === '/v1/countries/LT') return { data: { data: lithuania } };
    if (path === '/v1/countries/LT/regions') return { data: { data: [county] } };
    if (path === '/v1/regions/20/cities') return { data: { data: [vilnius] } };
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
        await wrapper.get('#preferred_industries').trigger('focus');
        expect(wrapper.get('[data-form-field="preferred_industries"]').text()).toContain('Technology');
        expect(wrapper.get('#desired_categories').attributes('aria-haspopup')).toBe('dialog');
        expect(wrapper.get('[data-form-field="desired_categories"]').text()).toContain('Engineering');
        expect(wrapper.find('#willing_to_relocate').find('option:checked').text()).toBe('No');
        expect(wrapper.find('#willing_to_travel').find('option:checked').text()).toBe('No preference');
        expect(wrapper.find('a[href="/candidate/recommendations"]').exists()).toBe(true);
        expect(api.patch).not.toHaveBeenCalled();
        wrapper.unmount();
    });

    it('saves numeric category IDs together with the original subcategory codes from either trigger', async () => {
        const { wrapper } = await view();
        const [category, subcategory] = wrapper.findAllComponents(OccupationPicker);
        expect(category.props('category')).toEqual([8]);
        expect(subcategory.props('multiple')).toBe(true);
        expect(subcategory.props('subcategoryKey')).toBe('code');
        subcategory.vm.$emit('apply', { categories: ['8', '9'], subcategories: ['0110'] });
        await flushPromises();
        expect(category.props('category')).toEqual([8, 9]);
        expect(category.props('subcategory')).toEqual(['0110']);
        expect(wrapper.get('[data-form-field="desired_subcategory_codes"]').text()).toContain('Systems design');
        expect(api.patch).not.toHaveBeenCalled();
        const patch = { desired_categories: [8, 9], desired_subcategory_codes: ['0110'] };
        api.patch.mockResolvedValue({ data: { data: { ...defaults, ...patch } } });
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith(root + '/preferences', patch, undefined);
        await wrapper.get('[data-form-field="desired_categories"] [data-input-action="clear"]').trigger('click');
        await flushPromises();
        expect(subcategory.props('category')).toEqual([]);
        expect(subcategory.props('subcategory')).toEqual([]);
        const cleared = { desired_categories: [], desired_subcategory_codes: [] };
        api.patch.mockResolvedValue({ data: { data: { ...defaults, ...cleared } } });
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenLastCalledWith(root + '/preferences', cleared, undefined);
        wrapper.unmount();
    });

    it('filters incompatible location choices and submits only the preferences changed by the candidate', async () => {
        const { wrapper } = await view();
        await addVilnius(wrapper);
        expect(api.get).toHaveBeenCalledWith('/v1/regions/20/cities', expect.any(Object));
        expect(wrapper.find('[aria-label="Remove Vilnius"]').exists()).toBe(true);
        await wrapper.find('#expected_salary_min').setValue('3400,25');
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

    it('distinguishes removing a preference from selecting No and focuses an available location control', async () => {
        const { wrapper } = await mountPage(PreferencesView, { path: '/candidate/preferences', user: seeker, attachTo: document.body });
        await wrapper.find('#willing_to_relocate option').setValue();
        await addVilnius(wrapper);
        api.patch.mockRejectedValue(httpError(422, { errors: { 'preferred_cities.0': ['Choose a city in the selected region.'] } }));
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.patch).toHaveBeenCalledWith(root + '/preferences', { willing_to_relocate: null, preferred_countries: ['LT'], preferred_regions: [20], preferred_cities: [21] }, undefined);
        expect(wrapper.find('#preferred_countries-city').attributes('aria-invalid')).toBe('true');
        const validation = wrapper.get('.form-summary button');
        expect(validation.text()).toContain('Choose a city in the selected region.');
        await validation.trigger('click');
        expect(document.activeElement).toBe(wrapper.get('#preferred_countries').element);
        expect(wrapper.find('#willing_to_relocate').find('option:checked').text()).toBe('No preference');
        wrapper.unmount();
    });

    it('recovers from a read failure without submitting a default form', async () => {
        let failed = false;
        api.get.mockImplementation(async (path) => {
            if (path === root + '/preferences' && !failed) {
                failed = true;
                throw httpError(500, { message: 'Temporary read failure.' });
            }
            return get(path);
        });
        const { wrapper } = await view();
        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.text()).toContain('Temporary read failure.');
        await wrapper.find('[data-test="state-action"]').trigger('click');
        await flushPromises();

        expect(wrapper.find('form').exists()).toBe(true);
        expect(api.patch).not.toHaveBeenCalled();
        wrapper.unmount();
    });

    it('relabels catalog choices without discarding selected or previously saved values', async () => {
        api.get.mockImplementation(async (path, { params } = {}) => {
            if (path === reference + 'industries' && params?.locale === 'lt') {
                return { data: { data: [{ id: 18, name: 'Technologijos' }] } };
            }
            return get(path, { ...defaults, preferred_industries: [18, 19] });
        });
        const { wrapper, pinia } = await view();
        const field = wrapper.get('[data-form-field="preferred_industries"]');
        const selected = () => field.findAll('input[type="hidden"][name="preferred_industries"]').map((input, index) =>
            [input.element.value, field.findAll('.form-chip > span:first-child')[index].text()]);
        expect(selected()).toEqual([['18', 'Technology'], ['19', 'Could not load catalog options.']]);

        useLanguageStore(pinia).current = 'lt';
        await flushPromises();
        expect(selected()).toEqual([['18', 'Technologijos'], ['19', useLanguageStore(pinia).text('common.reference.unavailable')]]);
        expect(api.patch).not.toHaveBeenCalled();
        wrapper.unmount();
    });
});
