import { describe, expect, it } from 'vitest';
import LocationDirectory from '@/modules/jobs/components/LocationDirectory.vue';
import { flushPromises, mountPage } from './helpers';

const nodes = ['Vilnius', 'Naujoji Vilnia', 'Vilnia', 'Vilnius', 'Širvintos'].map((name, index) => ({
    name, id: index + 1, kind: 'cities', country_code: 'LT', jobs_count: index === 0 ? 2 : null,
}));

async function directory(items = nodes) {
    const { wrapper } = await mountPage(LocationDirectory, {
        attachTo: document.body, path: '/job-locations/regions/39?lang=en',
        props: { nodes: items, localizedUrl: 'en' },
    });
    const field = wrapper.get('#location-query');
    field.element.focus();
    return {
        wrapper, field,
        key: key => field.trigger('keydown', { key }),
        links: () => wrapper.findAll('.location-index .discovery-branch'),
        options: () => [...document.querySelectorAll('.form-autocomplete-panel [role="option"]:not([aria-disabled="true"])')],
    };
}

describe('regional directory suggestions', () => {
    it('ranks unique suggestions and keeps every matching link after deliberate keyboard selection', async () => {
        const { wrapper, field, key, links, options } = await directory();
        expect(field.attributes('role')).toBe('combobox');
        expect(field.attributes('aria-autocomplete')).toBe('list');
        expect(wrapper.get('label[for="location-query"]').text()).toContain('Find a settlement');
        await field.setValue('V');
        expect(field.attributes('aria-expanded')).toBe('false');
        expect(links()).toHaveLength(nodes.length);
        await field.setValue('ViLn');
        await flushPromises();
        expect(options().map(item => item.textContent)).toEqual(['Vilnia', 'Vilnius', 'Naujoji Vilnia']);
        expect(links().map(row => row.get('.location-name').text())).toEqual(['Naujoji Vilnia', 'Vilnia', 'Vilnius', 'Vilnius']);
        await key('ArrowDown');
        await key('ArrowDown');
        expect(document.getElementById(field.attributes('aria-activedescendant'))).toBe(options()[1]);
        await key('Enter');
        expect(field.element.value).toBe('Vilnius');
        expect(field.attributes('aria-expanded')).toBe('false');
        expect(document.activeElement).toBe(field.element);
        expect(links().map(row => row.attributes('href')))
            .toEqual(['/job-locations/cities/1?lang=en', '/job-locations/cities/4?lang=en']);
    });

    it('preserves free text for Enter, focuses the first result on submit and separates dismiss from reset', async () => {
        const { wrapper, field, key, links, options } = await directory();
        const openings = wrapper.get('input[type="checkbox"]');
        await openings.setValue(true);
        await field.setValue('  vIL  ');
        await flushPromises();
        expect(options().map(item => item.textContent)).toEqual(['Vilnius']);
        await key('Enter');
        await wrapper.get('form').trigger('submit');
        expect(field.element.value).toBe('  vIL  ');
        expect(document.activeElement).toBe(links()[0].element);
        field.element.focus();
        await field.setValue('Viln');
        await flushPromises();
        await key('ArrowDown');
        await key('Escape');
        expect(field.attributes('aria-expanded')).toBe('false');
        expect(field.element.value).toBe('Viln');
        expect(openings.element.checked).toBe(true);
        expect(links()).toHaveLength(1);
        await key('Escape');
        expect(field.element.value).toBe('');
        expect(openings.element.checked).toBe(false);
        expect(links()).toHaveLength(nodes.length);
    });

    it('uses local spelling rules and invalidates the highlighted option when the jobs filter changes', async () => {
        const { wrapper, field, key, links, options } = await directory([
            { ...nodes[0], country_code: 'PL', name: 'Łódź' },
            { ...nodes[1], country_code: 'PL', name: 'Łodzina' },
        ]);
        await field.setValue('lod');
        await flushPromises();
        expect(options().map(item => item.textContent)).toEqual(['Łódź', 'Łodzina']);
        await key('ArrowUp');
        expect(document.getElementById(field.attributes('aria-activedescendant'))).toBe(options()[1]);
        const openings = wrapper.get('input[type="checkbox"]');
        await openings.setValue(true);
        await flushPromises();
        expect(options().map(item => item.textContent)).toEqual(['Łódź']);
        expect(field.attributes('aria-activedescendant')).toBeUndefined();
        options()[0].click();
        await flushPromises();
        expect(field.element.value).toBe('Łódź');
        expect(field.attributes('aria-expanded')).toBe('false');
        expect(links()).toHaveLength(1);
        await wrapper.get('[data-input-action="clear"]').trigger('click');
        expect(field.element.value).toBe('');
        expect(openings.element.checked).toBe(true);
        expect(links()).toHaveLength(1);
    });
});
