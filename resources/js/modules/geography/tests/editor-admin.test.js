import { DOMWrapper, flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import english from '@/localization/locales/en.json';
import lithuanian from '@/localization/locales/lt.json';
import GeographyEditor from '../components/GeographyEditor.vue';
import { useLanguageStore } from '@/stores/language';

vi.mock('@/api/client', async (original) => ({
    ...await original(),
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn() },
}));

const finland = { id: 5, name: 'Finland', code: 'FI', is_active: true, allows_direct_cities: false };
const monaco = { id: 8, name: 'Monaco', code: 'MC', is_active: true, allows_direct_cities: true };
const uusimaa = { id: 24, country_id: 5, name: 'Uusimaa', code: 'FI-18', type: 'region', is_active: true };
const espoo = { id: 39, country_id: 5, region_id: 24, name: 'Espoo', type: 'city', is_active: true };
const result = (data) => ({ data: { data } });
let editor;
let dialog;

beforeEach(() => {
    api.get.mockImplementation(async (path) => {
        const responses = {
            '/v1/countries': [finland, monaco],
            '/v1/countries/FI': finland,
            '/v1/countries/MC': monaco,
            '/v1/countries/FI/regions': [uusimaa],
        };
        return result(responses[path]);
    });
});

afterEach(() => {
    vi.resetAllMocks();
});

async function open(props) {
    const pinia = createPinia();
    const language = useLanguageStore(pinia);
    language.languages = [{ code: 'en' }, { code: 'fi' }];
    editor = mount(GeographyEditor, {
        attachTo: document.body,
        props,
        global: { plugins: [pinia] },
    });
    await flushPromises();
    dialog = new DOMWrapper(document.querySelector('dialog'));
    expect(dialog.element.open).toBe(true);
    return language;
}

const field = (name) => dialog.get('[name="' + name + '"]');

async function choose(level, name) {
    const combo = dialog.get('[role="combobox"][aria-label="' + level + '"]');
    await combo.trigger('focus');
    const choices = dialog.get('[id="' + combo.attributes('aria-controls') + '"]');
    await choices.findAll('[role="option"]').find((item) => item.text() === name).trigger('click');
    await flushPromises();
}

async function submit() {
    await dialog.get('form').trigger('submit');
    await vi.dynamicImportSettled();
    await flushPromises();
}

describe('Geography editor', () => {
    it('saves a country from the drawer footer once, normalizes codes and returns the persisted record', async () => {
        let finish;
        api.post.mockImplementationOnce(() => new Promise((resolve) => { finish = resolve; }));
        await open({ kind: 'country' });
        await field('name').setValue('  Finland  ');
        await field('code').setValue('fi');
        await field('code_alpha3').setValue('fin');
        await field('currency_code').setValue('eur');
        await field('phone_code').setValue('+358');
        await field('description').setValue('  Northern Europe  ');
        await field('alternate_names').setValue(' Suomi \n\n Finland ');
        await dialog.get('summary').trigger('click');
        await field('labels.fi').setValue(' Suomi ');
        dialog.get('footer button[type="submit"]').element.click();
        await vi.waitFor(() => expect(api.post).toHaveBeenCalledWith('/v1/admin/geography/countries', {
            name: 'Finland', native_name: 'Finland', description: 'Northern Europe', code: 'FI',
            code_alpha3: 'FIN', currency_code: 'EUR', phone_code: '+358', is_active: true,
            sort_order: 0, allows_direct_cities: false, labels: { fi: 'Suomi' }, alternate_names: ['Suomi', 'Finland'],
        }));
        await submit();
        expect(api.post).toHaveBeenCalledTimes(1);
        expect(dialog.attributes('aria-busy')).toBe('true');
        expect(dialog.get('footer button').element.disabled).toBe(true);
        expect(editor.emitted('saved')).toBeUndefined();
        finish(result(finland));
        await flushPromises();
        expect(editor.emitted('saved')).toEqual([[finland]]);
    });

    it('requires a country that accepts regions and replaces the breadcrumb after a change', async () => {
        api.post.mockResolvedValue(result(uusimaa));
        await open({ kind: 'region', trail: [monaco] });
        await field('name').setValue('Uusimaa');
        await field('code').setValue('fi-18');
        await field('type').setValue('region');
        await submit();
        expect(api.post).not.toHaveBeenCalled();
        expect(dialog.get('[aria-label="Country"]').attributes('aria-invalid')).toBe('true');
        expect(dialog.text()).toContain(english['geography.directRegionConflict']);
        await choose('Country', 'Finland');
        expect(dialog.text()).not.toContain(english['geography.directRegionConflict']);
        expect(dialog.get('nav').text()).toContain('Finland');
        expect(dialog.get('nav').text()).not.toContain('Monaco');
        await submit();
        expect(api.post).toHaveBeenCalledWith('/v1/admin/geography/regions', expect.objectContaining({
            name: 'Uusimaa', code: 'FI-18', type: 'region', country_id: finland.id,
        }));
        expect(api.post.mock.calls[0][1]).not.toHaveProperty('region_id');
        expect(editor.emitted('saved')).toEqual([[uusimaa]]);
    });

    it('checks the selected region and submits numeric coordinates, zero population and the time zone', async () => {
        api.post.mockResolvedValue(result(espoo));
        await open({ kind: 'city', trail: [finland] });
        await field('name').setValue('Espoo');
        await field('type').setValue('city');
        await field('timezone').setValue('Europe/Helsinki');
        await field('latitude').setValue('60.21');
        await field('longitude').setValue('24.66');
        await field('population').setValue('0');
        await submit();
        expect(api.post).not.toHaveBeenCalled();
        await choose('Region', 'Uusimaa');
        await submit();
        expect(api.post).toHaveBeenCalledWith('/v1/admin/geography/cities', expect.objectContaining({
            country_id: finland.id, region_id: uusimaa.id, name: 'Espoo',
            timezone: 'Europe/Helsinki', latitude: 60.21, longitude: 24.66, population: 0,
        }));
        expect(editor.emitted('saved')).toEqual([[espoo]]);
    });

    it('drops the previous region for a settlement attached directly to the new country', async () => {
        const settlement = { id: 47, name: 'Monaco', type: 'city', country_id: monaco.id, region_id: null };
        api.post.mockResolvedValue(result(settlement));
        await open({ kind: 'city', trail: [finland, uusimaa] });
        expect(dialog.get('nav').text()).toContain('Uusimaa');
        await choose('Country', 'Monaco');
        expect(dialog.find('[role="combobox"][aria-label="Region"]').exists()).toBe(false);
        expect(dialog.get('nav').text()).not.toContain('Uusimaa');
        await field('type').setValue('city');
        await field('name').setValue('Monaco');
        await submit();
        expect(api.post).toHaveBeenCalledWith('/v1/admin/geography/cities', expect.objectContaining({
            country_id: monaco.id, region_id: null,
        }));
    });

    it('never sends a stale region from another country, even with a preselected trail', async () => {
        api.get.mockImplementation(async (path) => {
            if (path === '/v1/countries/FI') return result(finland);
            if (path === '/v1/countries/FI/regions') return result([{ ...uusimaa, country_id: monaco.id }]);
            return result([finland]);
        });
        await open({ kind: 'city', trail: [finland, uusimaa] });
        await field('name').setValue('Espoo');
        await field('type').setValue('city');
        await submit();
        expect(api.post).not.toHaveBeenCalled();
        expect(dialog.get('nav').text()).not.toContain('Uusimaa');
        expect(dialog.get('[role="combobox"][aria-label="Region"]').attributes('aria-invalid')).toBe('true');
    });

    it('clears a rejected region error when the new country no longer requires a region', async () => {
        api.post.mockRejectedValueOnce({ response: { status: 422, data: { errors: { region_id: ['Region is no longer active.'] } } } });
        await open({ kind: 'city', trail: [finland, uusimaa] });
        await field('name').setValue('Espoo');
        await field('type').setValue('city');
        await submit();
        expect(dialog.text()).toContain('Region is no longer active.');
        expect(document.activeElement?.getAttribute('aria-label')).toBe('Region');
        await choose('Country', 'Monaco');
        expect(dialog.text()).not.toContain('Region is no longer active.');
        expect(field('name').element.value).toBe('Espoo');
    });

    it('keeps canonical fields separate from localized display text and patches changed values only', async () => {
        const record = {
            ...espoo, name: 'Esbo', canonical_name: 'Espoo', description: 'Finland',
            canonical_description: 'Suomi', timezone: 'Europe/Helsinki', latitude: 60, population: 12,
        };
        const saved = { ...record, timezone: null, canonical_description: 'Etelä-Suomi', population: 0 };
        api.patch.mockResolvedValue(result(saved));
        await open({ kind: 'city', record, trail: [finland, uusimaa, record] });
        expect(field('name').element.value).toBe('Espoo');
        expect(field('description').element.value).toBe('Suomi');
        expect(field('timezone').element.value).toBe('Europe/Helsinki');
        expect(dialog.find('[aria-label="Country"]').exists()).toBe(false);
        await submit();
        expect(api.patch).not.toHaveBeenCalled();
        await field('description').setValue('Etelä-Suomi');
        await field('timezone').setValue('');
        await field('population').setValue('0');
        await field('latitude').setValue('91');
        await submit();
        expect(field('latitude').attributes('aria-invalid')).toBe('true');
        expect(api.patch).not.toHaveBeenCalled();
        await field('latitude').setValue('60');
        await submit();
        expect(api.patch).toHaveBeenCalledWith('/v1/admin/geography/cities/39', {
            description: 'Etelä-Suomi', timezone: null, population: 0,
        });
        expect(editor.emitted('saved')).toEqual([[saved]]);
    });

    it('preserves locked codes and stored translations, opens the invalid translation and retries', async () => {
        const record = { ...uusimaa, labels: { sv: 'Nyland', fi: 'Uusimaa' }, alternate_names: ['Nyland'] };
        const saved = { ...record, labels: { sv: 'Nyland', en: 'Uusimaa' }, alternate_names: [] };
        api.patch.mockRejectedValueOnce({ response: { status: 422, data: { errors: {
            'labels.en': ['Check the English translation.'], 'alternate_names.0': ['Check the alias.'],
        } } } }).mockResolvedValueOnce(result(saved));
        await open({ kind: 'region', record, trail: [finland, record] });
        expect(field('code').element.readOnly).toBe(true);
        await field('labels.en').setValue('Nyland');
        await field('alternate_names').setValue('Nyland County');
        await submit();
        expect(editor.emitted('saved')).toBeUndefined();
        expect(api.patch).toHaveBeenCalledTimes(1);
        expect(dialog.text()).toContain('Check the English translation.');
        expect(dialog.get('details').element.open).toBe(true);
        expect(field('labels.en').attributes('aria-invalid')).toBe('true');
        expect(field('alternate_names').attributes('aria-invalid')).toBe('true');
        expect(document.activeElement?.getAttribute('name')).toBe('labels.en');
        await field('labels.en').setValue('Uusimaa');
        await field('labels.fi').setValue('');
        await field('alternate_names').setValue('');
        await flushPromises();
        expect(dialog.text()).not.toContain('Check the English translation.');
        expect(dialog.text()).not.toContain('Check the alias.');
        await submit();
        expect(api.patch).toHaveBeenLastCalledWith('/v1/admin/geography/regions/24', {
            labels: { sv: 'Nyland', en: 'Uusimaa' }, alternate_names: [],
        });
        expect(editor.emitted('saved')).toEqual([[saved]]);
    });

    it('relabels the form on a language change while retaining the translation draft', async () => {
        const language = await open({ kind: 'city', record: espoo });
        await dialog.get('summary').trigger('click');
        await field('labels.fi').setValue('Espoo');
        await field('description').setValue('Etelä-Suomi');
        const languages = [{ code: 'en' }, { code: 'lt' }];
        try {
            language.prime({ languages, translations: { locale: 'lt', groups: ['geography'], entries: lithuanian } });
            await flushPromises();
            expect(dialog.text()).toContain(lithuanian['geography.timezone']);
            expect(dialog.text()).toContain(lithuanian['geography.originalDescription']);
            expect(field('labels.fi').element.value).toBe('Espoo');
            expect(field('labels.lt').element.value).toBe('');
            expect(field('description').element.value).toBe('Etelä-Suomi');
        } finally {
            language.prime({ languages, translations: { locale: 'en', groups: ['geography'], entries: english } });
        }
    });

    it('retains the draft after network and invalid response errors, and resets it for another entry', async () => {
        api.patch.mockRejectedValueOnce(new Error('network')).mockResolvedValueOnce(result(null));
        await open({ kind: 'country', record: finland });
        await field('name').setValue('Suomi');
        for (let attempt = 0; attempt < 2; attempt++) {
            await submit();
            expect(dialog.text()).toContain('This location could not be saved.');
            expect(field('name').element.value).toBe('Suomi');
            expect(editor.emitted('saved')).toBeUndefined();
        }
        await editor.setProps({ record: monaco });
        expect(field('name').element.value).toBe('Monaco');
        expect(dialog.text()).not.toContain('This location could not be saved.');
        await dialog.get('footer button').trigger('click');
        expect(editor.emitted('close')).toHaveLength(1);
    });
});
