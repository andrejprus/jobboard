import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import LocationSelector from '@/components/forms/LocationSelector.vue';
import AdminGeographyView from '@/modules/admin/views/AdminGeographyView.vue';
import api from '@/services/api';

vi.mock('@/services/api', () => ({
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn() },
}));

const countries = {
    LT: { id: 18, code: 'LT', name: 'Lithuania', regions_count: 10, cities_count: 20000, has_children: true, is_active: true },
    DE: { id: 25, code: 'DE', name: 'Germany', regions_count: 16, cities_count: 40000, has_children: true, is_active: true },
    VA: { id: 30, code: 'VA', name: 'Vatican City', regions_count: 0, cities_count: 1, has_children: true, is_active: true, allows_direct_cities: true },
};
const vilniusCounty = { id: 101, country_id: 18, code: 'LT-VL', name: 'Vilniaus apskritis', cities_count: 100, has_children: true, is_active: true };
const kaunasCounty = { id: 102, country_id: 18, code: 'LT-KU', name: 'Kauno apskritis', cities_count: 100, has_children: true, is_active: true };
const vilnius = { id: 201, country_id: 18, region_id: 101, name: 'Vilnius', type: 'city', is_active: true };
const kaunas = { id: 202, country_id: 18, region_id: 102, name: 'Kaunas', is_active: true };
const vatican = { id: 210, country_id: 30, region_id: null, name: 'Vatican City', is_active: true };
const page = (data, current_page = 1, last_page = 1) => ({ data: { data, meta: { current_page, last_page } } });
const detail = (data) => ({ data: { data } });

function respond(url, { params } = {}) {
    const path = url.replace('/admin/geography', '');
    const routes = {
        '/v1/countries': page(Object.values(countries)),
        '/v1/countries/LT': detail(countries.LT),
        '/v1/countries/DE': detail(countries.DE),
        '/v1/countries/VA': detail(countries.VA),
        '/v1/countries/LT/regions': page([vilniusCounty, kaunasCounty]),
        '/v1/countries/DE/regions': page([]),
        '/v1/countries/VA/cities': page([vatican]),
        '/v1/regions/101': detail(vilniusCounty),
        '/v1/regions/102': detail(kaunasCounty),
        '/v1/regions/101/cities': params?.page === 2 ? page([vilnius], 2, 2) : page([vilnius], 1, 2),
        '/v1/regions/102/cities': page([kaunas]),
        '/v1/cities/201': detail({ ...vilnius, country: countries.LT, region: vilniusCounty }),
        '/v1/locations/search': page([{ ...vilnius, kind: 'city', country: countries.LT, region: vilniusCounty }]),
    };
    return routes[path] ?? page([]);
}

function selected(modelValue = { country: null, region: null, city: null }, props = {}) {
    let wrapper;
    wrapper = mount(LocationSelector, {
        props: { modelValue, id: 'my-location', 'onUpdate:modelValue': (value) => wrapper.setProps({ modelValue: value }), ...props },
        global: { plugins: [createPinia()] },
    });
    return wrapper;
}

async function choose(wrapper, label, name) {
    const input = wrapper.get(`[aria-label="${label}"][role="combobox"]`);
    await input.trigger('focus');
    const option = wrapper.get(`[id="${input.attributes('aria-controls')}"]`).findAll('[role="option"]')
        .find((item) => item.text().includes(name));
    expect(option).toBeDefined();
    await option.trigger('click');
    await flushPromises();
}

beforeEach(() => {
    api.get.mockImplementation(async (...args) => respond(...args));
});

describe('LocationSelector', () => {
    it('loads one branch at a time and clears descendants when parents change', async () => {
        const wrapper = selected();
        await flushPromises();
        expect(api.get.mock.calls.map(([url]) => url)).toEqual(['/v1/countries']);
        expect(wrapper.get('#my-location-region').element.disabled).toBe(true);
        expect(wrapper.get('#my-location-city').element.disabled).toBe(true);

        await choose(wrapper, 'Country', 'Lithuania');
        expect(wrapper.get('#my-location-city').element.disabled).toBe(true);
        expect(api.get).toHaveBeenCalledWith('/v1/countries/LT/regions', expect.any(Object));

        await choose(wrapper, 'Region', 'Vilniaus apskritis');
        await choose(wrapper, 'City', 'Vilnius');
        expect(wrapper.props('modelValue')).toEqual({ country: 'LT', region: 101, city: 201 });
        await choose(wrapper, 'Region', 'Kauno apskritis');
        expect(wrapper.props('modelValue')).toEqual({ country: 'LT', region: 102, city: null });
        await choose(wrapper, 'Country', 'Germany');
        expect(wrapper.props('modelValue')).toEqual({ country: 'DE', region: null, city: null });
        expect(wrapper.get('#my-location-city').element.disabled).toBe(true);
    });

    it('hydrates previously selected options and permits direct cities only for a direct country', async () => {
        const wrapper = selected({ country: 'lt', region: 101, city: 201 });
        await flushPromises();
        expect(wrapper.get('#my-location').element.value).toBe('Lithuania');
        expect(wrapper.get('#my-location-region').element.value).toBe('Vilniaus apskritis');
        expect(wrapper.get('#my-location-city').element.value).toBe('Vilnius');
        await choose(wrapper, 'Country', 'Vatican City');
        expect(wrapper.get('#my-location-region').element.disabled).toBe(true);
        expect(wrapper.get('#my-location-city').element.disabled).toBe(false);
        await choose(wrapper, 'City', 'Vatican City');
        expect(wrapper.props('modelValue')).toEqual({ country: 'VA', region: null, city: 210 });
    });

    it('recovers the parents of a city saved without location IDs', async () => {
        const wrapper = selected({ country: null, region: null, city: 201 });
        await flushPromises();

        expect(wrapper.props('modelValue')).toEqual({ country: 'LT', region: 101, city: 201 });
        expect(wrapper.get('#my-location').element.value).toBe('Lithuania');
        expect(wrapper.get('#my-location-region').element.value).toBe('Vilniaus apskritis');
        expect(wrapper.get('#my-location-city').element.value).toBe('Vilnius');
    });

    it('cancels stale loads when the country changes and ignores late responses', async () => {
        let late;
        api.get.mockImplementation(async (...args) => args[0] === '/v1/countries/LT/regions'
            ? new Promise((resolve) => { late = resolve; })
            : respond(...args));
        const wrapper = selected();
        await flushPromises();
        await choose(wrapper, 'Country', 'Lithuania');
        const request = api.get.mock.calls.find(([url]) => url === '/v1/countries/LT/regions');
        expect(request[1].signal.aborted).toBe(false);
        await choose(wrapper, 'Country', 'Germany');
        expect(request[1].signal.aborted).toBe(true);
        late(page([vilniusCounty]));
        await flushPromises();
        expect(wrapper.text()).not.toContain('Vilniaus apskritis');
    });

    it('debounces queries and accepts a keyboard selection', async () => {
        vi.useFakeTimers();
        const wrapper = selected();
        await flushPromises();
        const input = wrapper.get('#my-location');
        await input.setValue('Li');
        await input.setValue('Lit');
        await vi.advanceTimersByTimeAsync(249);
        expect(api.get).toHaveBeenCalledTimes(1);
        await vi.advanceTimersByTimeAsync(1);
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/v1/countries', expect.objectContaining({ params: expect.objectContaining({ q: 'Lit' }) }));
        await input.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(wrapper.props('modelValue').country).toBe('LT');
    });
});

describe('Admin geography', () => {
    it('edits a search result with its country and region context', async () => {
        api.patch.mockResolvedValue(detail(vilnius));
        const wrapper = mount(AdminGeographyView, { global: { plugins: [createPinia()], stubs: { teleport: true } } });
        await flushPromises();

        await wrapper.get('input[type="search"]').setValue('Vilnius');
        await flushPromises();
        await wrapper.get('button[aria-label="Edit Vilnius"]').trigger('click');
        const dialog = wrapper.get('dialog');
        expect(dialog.get('nav').text()).toContain('Vilniaus apskritis');
        expect(dialog.get('nav').text()).toContain('Lithuania');
        const active = dialog.get('input[type="checkbox"]');
        await active.setValue(false);
        await dialog.get('form').trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith('/v1/admin/geography/cities/201', { is_active: false });
        expect(wrapper.find('dialog').exists()).toBe(false);
    });

    it('only loads children on disclosure and paginates a single open region', async () => {
        const wrapper = mount(AdminGeographyView, { global: { plugins: [createPinia()] } });
        await flushPromises();
        expect(api.get.mock.calls.map(([url]) => url)).toEqual(['/v1/admin/geography/countries']);

        await wrapper.get('button[aria-label="Expand Lithuania"]').trigger('click');
        await flushPromises();
        expect(api.get.mock.calls.map(([url]) => url)).toEqual(['/v1/admin/geography/countries', '/v1/admin/geography/countries/LT/regions']);
        await wrapper.get('button[aria-label="Expand Vilniaus apskritis"]').trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('Vilnius');
        expect(api.get.mock.calls.map(([url]) => url)).not.toContain('/v1/admin/geography/regions/102/cities');

        await wrapper.get('button[aria-label="Page 2"]').trigger('click');
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith('/v1/admin/geography/regions/101/cities', expect.objectContaining({ params: expect.objectContaining({ page: 2 }) }));
        await wrapper.get('button[aria-label="Collapse Vilniaus apskritis"]').trigger('click');
        expect(wrapper.text()).not.toContain('Vilnius');
    });
});
