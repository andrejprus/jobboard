import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { defineComponent, h, nextTick, ref } from 'vue';
import { expect, it, vi } from 'vitest';
import api from '@/api/client';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';

vi.mock('@/api/client', () => ({ default: { get: vi.fn() } }));

const lt = { code: 'LT', name: 'Lithuania', regions_count: 1 };
const de = { code: 'DE', name: 'Germany', regions_count: 1 };
const vilnius = { id: 21, name: 'Vilnius', region_id: 7 };
const lithuanianRegion = { id: 7, name: 'Vilnius County' };
const germanRegion = { id: 8, name: 'Berlin' };
const kaunasRegion = { id: 9, name: 'Kaunas County' };
const kaunas = { id: 66, name: 'Kaunas', region_id: 9 };
const empty = { country: null, region: null, city: null };
const chosen = { country: 'LT', region: 7, city: 21 };
const options = {
    '/v1/countries': [lt, de],
    '/v1/countries/LT': lt,
    '/v1/countries/DE': de,
    '/v1/countries/LT/regions': [lithuanianRegion, kaunasRegion],
    '/v1/countries/DE/regions': [germanRegion],
    '/v1/regions/7/cities': [vilnius],
    '/v1/regions/8/cities': [],
    '/v1/regions/9/cities': [kaunas],
    '/v1/cities/21': { ...vilnius, country: lt, region: lithuanianRegion },
};

function respond(path) {
    return Promise.resolve({ data: { data: options[path] } });
}

function location(initial, flags = {}) {
    const value = ref(initial);
    const props = ref(flags);
    const submit = vi.fn();
    const wrapper = mount(defineComponent({
        setup: () => () => h('form', { onSubmit: submit }, [
            h(FormLocationSelect, {
                id: 'location', name: 'location', ...props.value,
                modelValue: value.value, 'onUpdate:modelValue': (update) => { value.value = update; },
            }),
        ]),
    }), { attachTo: document.body, global: { plugins: [createPinia()] } });
    const input = (id) => wrapper.get(id === 'country' ? '#location' : `#location-${id}`);
    const action = (id, name) => input(id).element.closest('.form-combobox')
        .querySelector(`button[data-input-action="${name}"]`);
    return { wrapper, value, props, input, action, submit };
}

async function click(button) {
    button.click();
    await flushPromises();
}

it.each([
    ['city', { country: 'LT', region: 7, city: null }],
    ['region', { country: 'LT', region: null, city: null }],
    ['country', empty],
])('clears only %s and its descendants and restores focus without opening the list or submitting the form', async (target, expected) => {
    api.get.mockImplementation(respond);
    const { value, input, action, submit } = location(chosen, { required: true });
    await flushPromises();

    const clear = action(target, 'clear');
    expect(clear.type).toBe('button');
    clear.focus();
    await click(clear);

    expect(value.value).toEqual(expected);
    expect(document.activeElement).toBe(input(target).element);
    expect(input(target).attributes('aria-expanded')).toBe('false');
    expect(input(target).element.checkValidity()).toBe(false);
    expect(action(target, 'clear')).toBeNull();
    expect(submit).not.toHaveBeenCalled();
});

it('aborts the old region request when changing countries and ignores a late result even when transport resolves', async () => {
    const requests = [];
    api.get.mockImplementation((path, config) => {
        requests.push({ path, signal: config.signal });
        if (path === '/v1/countries/LT/regions') {
            return new Promise((resolve) => {
                requests.at(-1).resolve = () => resolve({ data: { data: [lithuanianRegion] } });
            });
        }
        return respond(path);
    });
    const { wrapper, value, input } = location({ ...empty, country: 'LT' });
    await flushPromises();
    const oldRequest = requests.find(({ resolve }) => resolve);
    expect(oldRequest.signal.aborted).toBe(false);

    input('country').element.focus();
    await nextTick();
    await wrapper.findAll('li[role="option"]').find((option) => option.text().includes('Germany')).trigger('click');
    await flushPromises();
    expect(oldRequest.signal.aborted).toBe(true);
    expect(value.value).toEqual({ ...empty, country: 'DE' });
    expect(requests.some(({ path }) => path === '/v1/countries/DE/regions')).toBe(true);
    expect(requests.some(({ path }) => path.includes('/cities'))).toBe(false);

    oldRequest.resolve();
    await flushPromises();
    input('region').element.focus();
    await nextTick();
    const panel = input('region').element.closest('.form-combobox');
    expect(panel.textContent).toContain('Berlin');
    expect(panel.textContent).not.toContain('Vilnius County');
});

it('retries only the failed source and keeps the selected parent and input focus', async () => {
    let failed = false;
    api.get.mockImplementation((path) => {
        if (path === '/v1/countries/LT/regions' && !failed) {
            failed = true;
            return Promise.reject(new Error('Offline'));
        }
        return respond(path);
    });
    const { value, input, action } = location({ ...empty, country: 'LT' });
    await flushPromises();
    const retry = action('region', 'refresh');
    expect(retry).not.toBeNull();
    expect(retry.getAttribute('aria-describedby')).toBe('location-region-error');
    retry.focus();
    await click(retry);

    expect(value.value).toEqual({ ...empty, country: 'LT' });
    expect(document.activeElement).toBe(input('region').element);
    expect(action('region', 'refresh')).toBeNull();
    expect(input('region').element.closest('.form-combobox').textContent).toContain('Vilnius County');
});

it('aborts the old city request when changing regions and displays just the new region options', async () => {
    let citiesRequest;
    api.get.mockImplementation((path, config) => {
        if (path === '/v1/regions/7/cities') {
            return new Promise((resolve) => {
                citiesRequest = { signal: config.signal, resolve: () => resolve({ data: { data: [vilnius] } }) };
            });
        }
        return respond(path);
    });
    const { input, value } = location({ ...chosen, city: null });
    await flushPromises();
    expect(citiesRequest.signal.aborted).toBe(false);
    const region = input('region').element;
    region.focus();
    await nextTick();
    [...region.closest('.form-combobox').querySelectorAll('li[role="option"]')]
        .find((option) => option.textContent.includes('Kaunas County')).click();
    await flushPromises();

    expect(value.value).toEqual({ country: 'LT', region: 9, city: null });
    expect(citiesRequest.signal.aborted).toBe(true);
    citiesRequest.resolve();
    await flushPromises();
    const city = input('city').element;
    city.focus();
    await nextTick();
    expect(city.closest('.form-combobox').textContent).toContain('Kaunas');
    expect(city.closest('.form-combobox').textContent).not.toContain('Vilnius');
});

it('reconstructs the parents whenever a legacy city is selected again without its hierarchy', async () => {
    api.get.mockImplementation(respond);
    const legacy = { ...empty, city: vilnius.id };
    const { value } = location(legacy);
    await flushPromises();
    expect(value.value).toEqual(chosen);
    value.value = empty;
    await flushPromises();
    value.value = legacy;
    await flushPromises();
    expect(value.value).toEqual(chosen);
    expect(api.get.mock.calls.filter(([path]) => path === '/v1/cities/21')).toHaveLength(2);
});

it('hides clearing actions on readonly and disabled geography and preserves each readonly field value for submission', async () => {
    api.get.mockImplementation(respond);
    const { wrapper, input, action, props } = location(chosen, { readonly: true });
    await flushPromises();
    for (const field of ['country', 'region', 'city']) {
        expect(input(field).element.readOnly).toBe(true);
        expect(action(field, 'clear')).toBeNull();
    }
    expect([...new FormData(wrapper.element).entries()]).toEqual([
        ['location[country]', 'LT'], ['location[region]', '7'], ['location[city]', '21'],
    ]);

    props.value = { disabled: true };
    await nextTick();
    expect(action('country', 'clear')).toBeNull();
    expect([...new FormData(wrapper.element).entries()]).toEqual([]);
});
