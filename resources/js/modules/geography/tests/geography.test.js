import { DOMWrapper, flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import AdminGeographyView from '@/modules/admin/pages/AdminGeographyView.vue';
import GeographyEditor from '@/modules/geography/components/GeographyEditor.vue';
import api from '@/api/client';
import { useLanguageStore } from '@/stores/language';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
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

function selected(modelValue = { country: null, region: null, city: null }, props = {}, pinia = createPinia()) {
    const wrapper = mount(FormLocationSelect, {
        props: { modelValue, id: 'my-location', 'onUpdate:modelValue': (value) => wrapper.setProps({ modelValue: value }), ...props },
        global: { plugins: [pinia] },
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

describe('FormLocationSelect', () => {
    it('shows a decorative flag for country options and the selected country', async () => {
        const wrapper = selected({ country: 'lt', region: null, city: null });
        await flushPromises();
        const input = wrapper.get('#my-location');
        const selectedFlag = input.element.parentElement.querySelector('img');
        expect(selectedFlag?.getAttribute('src')).toContain('/lt.svg');
        expect(selectedFlag?.getAttribute('alt')).toBe('');

        await input.trigger('focus');
        const germany = wrapper.findAll('[role="option"]').find((option) => option.text().includes('Germany'));
        expect(germany?.text()).toBe('Germany');
        expect(germany?.get('img').attributes('src')).toContain('/de.svg');
        await choose(wrapper, 'Country', 'Germany');
        expect(input.element.parentElement.querySelector('img')?.getAttribute('src')).toContain('/de.svg');
        expect(wrapper.props('modelValue').country).toBe('DE');
    });

    it('never substitutes technical identifiers for pending labels or duplicate place names', async () => {
        api.get.mockImplementation(async (url, params) => url === '/v1/regions/101/cities'
            ? page([201, 202].map((id) => ({ ...vilnius, id, code: 'LT-VNO', external_id: 'external-' + id })))
            : respond(url, params));
        const wrapper = selected({ country: 'LT', region: 101, city: 201 });
        for (const field of wrapper.findAll('[role="combobox"]')) expect(field.element.value).toBe('');
        await flushPromises();
        await wrapper.get('#my-location-region').trigger('focus');
        expect(wrapper.findAll('#my-location-region-listbox [role="option"]').map((row) => row.text())).toEqual(['Vilniaus apskritis', 'Kauno apskritis']);
        await wrapper.get('#my-location-region').trigger('blur');
        await wrapper.get('#my-location-city').trigger('focus');
        const cities = wrapper.findAll('#my-location-city-listbox [role="option"]');
        expect(cities.map((row) => row.text())).toEqual(['Vilnius City', 'Vilnius City']);
        await cities[1].trigger('click');
        expect(wrapper.props('modelValue')).toEqual({ country: 'LT', region: 101, city: 202 });
    });

    it('labels the location group and disables it only while unavailable', async () => {
        const wrapper = selected(undefined, { label: 'Work location', loading: true });
        const group = wrapper.get('fieldset');
        expect(group.get('legend').text()).toBe('Work location');
        expect(group.element.disabled).toBe(true);
        expect(group.attributes('aria-busy')).toBe('true');

        await wrapper.setProps({ loading: false, readonly: true });
        expect(group.element.disabled).toBe(false);
        expect(group.attributes('aria-busy')).toBeUndefined();
        expect(wrapper.get('[role="combobox"]').element.readOnly).toBe(true);
        await flushPromises();
        wrapper.unmount();
    });

    it('uses the interface language for labels and the requested locale for location names', async () => {
        const pinia = createPinia();
        const language = useLanguageStore(pinia);
        api.get.mockImplementation(async (url, options) => {
            if (url === '/v1/public/languages') return page([{ code: 'pl', is_default: true }]);
            if (url === '/v1/public/translations/pl') return detail({ entries: {} });
            return respond(url, options);
        });
        await language.initialize();

        const wrapper = selected({ country: 'LT', region: 101, city: null }, { locale: 'lt' }, pinia);
        await flushPromises();
        const city = wrapper.get('#my-location-city');
        await city.trigger('focus');

        expect(wrapper.get('#my-location').attributes('aria-label')).toBe('Kraj');
        expect(wrapper.get(`[id="${city.attributes('aria-controls')}"]`).text()).toContain('Miasto');
        expect(api.get).toHaveBeenCalledWith('/v1/countries/LT', expect.objectContaining({ params: { locale: 'lt' } }));
    });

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
    it('uses the active catalog when choosing a parent for a new record', async () => {
        api.get.mockImplementation(async (url, options) => {
            if (url === '/v1/admin/geography/countries') {
                return page([...Object.values(countries), { id: 100, code: 'NZ', name: 'New Zealand', is_active: false }]);
            }
            return respond(url, options);
        });
        mount(GeographyEditor, {
            attachTo: document.body,
            props: { kind: 'region', trail: [countries.LT] },
            global: { plugins: [createPinia()] },
        });
        await flushPromises();
        const wrapper = new DOMWrapper(document.querySelector('dialog'));
        const country = wrapper.get('[aria-label="Country"][role="combobox"]');
        await country.trigger('focus');

        expect(country.element.value).toBe('Lithuania');
        expect(wrapper.get(`[id="${country.attributes('aria-controls')}"]`).text()).not.toContain('New Zealand');
        expect(api.get).toHaveBeenCalledWith('/v1/countries', expect.any(Object));
    });

    it('offers active translation languages and preserves stored translations for inactive languages', async () => {
        const pinia = createPinia();
        useLanguageStore(pinia).languages = [{ code: 'en' }, { code: 'sv' }];
        api.patch.mockResolvedValue(detail(countries.LT));
        mount(GeographyEditor, {
            attachTo: document.body,
            props: { kind: 'country', record: { ...countries.LT, labels: { uk: 'Литва' } } },
            global: { plugins: [pinia] },
        });
        await flushPromises();

        const wrapper = new DOMWrapper(document.querySelector('dialog'));
        const translations = wrapper.get('details');
        const languages = new Intl.DisplayNames(['en'], { type: 'language' });
        expect(translations.text()).toContain(languages.of('sv'));
        expect(translations.text()).toContain(languages.of('uk'));
        expect(translations.text()).not.toContain(languages.of('pl'));
        const [english, swedish, ukrainian] = translations.findAll('input');
        expect(english.element.value).toBe('');
        expect(ukrainian.element.value).toBe('Литва');
        await swedish.setValue('Litauen');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        await vi.waitFor(() => expect(api.patch).toHaveBeenCalledWith('/v1/admin/geography/countries/18', {
            labels: { uk: 'Литва', sv: 'Litauen' },
        }));
    });

    it('edits a search result with its country and region context', async () => {
        api.patch.mockResolvedValue(detail(vilnius));
        const wrapper = mount(AdminGeographyView, { attachTo: document.body, global: { plugins: [createPinia()] } });
        await flushPromises();

        await wrapper.get('input[role="combobox"]').setValue('Vilnius');
        await flushPromises();
        await wrapper.get('button[aria-label="Edit Vilnius"]').trigger('click');
        await flushPromises();
        const dialog = new DOMWrapper(document.querySelector('dialog'));
        expect(dialog.get('nav').text()).toContain('Vilniaus apskritis');
        expect(dialog.get('nav').text()).toContain('Lithuania');
        const active = dialog.get('input[type="checkbox"]');
        await active.setValue(false);
        await dialog.get('form').trigger('submit');
        await flushPromises();
        await vi.waitFor(() => expect(api.patch).toHaveBeenCalledWith('/v1/admin/geography/cities/201', { is_active: false }));
        expect(document.querySelector('dialog')).toBeNull();
    });

    it('validates individual aliases in the open dialog and sends the corrected list', async () => {
        api.patch.mockResolvedValue(detail(countries.LT));
        mount(GeographyEditor, {
            attachTo: document.body,
            props: { kind: 'country', record: countries.LT },
            global: { plugins: [createPinia()] },
        });
        const dialog = new DOMWrapper(document.querySelector('dialog'));
        const aliases = dialog.get('textarea');
        await aliases.setValue('a'.repeat(256));
        await dialog.get('form').trigger('submit');
        await vi.waitFor(() => expect(aliases.attributes('aria-invalid')).toBe('true'));
        expect(api.patch).not.toHaveBeenCalled();

        await aliases.setValue('  Lietuva  \n\n Lithuania');
        await vi.waitFor(() => expect(aliases.attributes('aria-invalid')).not.toBe('true'));
        await dialog.get('form').trigger('submit');
        await vi.waitFor(() => expect(api.patch).toHaveBeenCalledWith('/v1/admin/geography/countries/18', {
            alternate_names: ['Lietuva', 'Lithuania'],
        }));
    });

    it('only loads children on disclosure and paginates a single open region', async () => {
        const wrapper = mount(AdminGeographyView, { global: { plugins: [createPinia()] } });
        await flushPromises();
        expect(api.get.mock.calls.map(([url]) => url)).toEqual(['/v1/admin/geography/countries']);

        const branch = (name) => wrapper.findAll('button[aria-expanded]').find((button) => button.text() === name);
        await branch('Lithuania').trigger('click');
        await flushPromises();
        expect(api.get.mock.calls.map(([url]) => url)).toEqual(['/v1/admin/geography/countries', '/v1/admin/geography/countries/LT/regions']);
        await branch('Vilniaus apskritis').trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('Vilnius');
        expect(api.get.mock.calls.map(([url]) => url)).not.toContain('/v1/admin/geography/regions/102/cities');

        await wrapper.get('button[aria-label="Page 2"]').trigger('click');
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith('/v1/admin/geography/regions/101/cities', expect.objectContaining({ params: expect.objectContaining({ page: 2 }) }));
        expect(branch('Vilniaus apskritis').attributes('aria-expanded')).toBe('true');
        await branch('Vilniaus apskritis').trigger('click');
        expect(wrapper.text()).not.toContain('Vilnius');
    });
});
