import { mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { h } from 'vue';
import IconPicker from '@/components/icon-picker/IconPicker.vue';
import FormField from '@/components/forms/FormField.vue';
import { seedInterfaceMessages } from '@/localization/messages';
import english from '@/localization/locales/en.json';
import { phpCatalogs } from '../../tools/localization/catalogs.mjs';

const localized = vi.hoisted(() => ({ value: {} }));
const disabled = vi.hoisted(() => ({ value: new Set() }));
vi.mock('@/composables/useIconLabels', () => ({ useIconLabels: () => localized, useDisabledIcons: () => disabled }));

const icons = Object.fromEntries(Object.entries(phpCatalogs(process.cwd(), true).catalogs.en)
    .filter(([key]) => key.startsWith('icons.')));
const storageKey = 'jobboard:recent-icon-codes';

function openPicker(props = {}) {
    return mount(IconPicker, {
        props,
        attachTo: document.body,
        global: { plugins: [createPinia()], stubs: { Teleport: true } },
    });
}

function button(wrapper, label) {
    return wrapper.findAll('button').find((item) => item.text().trim() === label);
}

function selectFilter(wrapper, label) {
    const field = wrapper.findAll('label').find((item) => item.text().trim() === label);
    return wrapper.get(`select[id="${field.attributes('for')}"]`);
}

describe('IconPicker', () => {
    let wrapper;

    beforeEach(() => {
        localized.value = {};
        disabled.value.clear();
        window.localStorage.clear();
        seedInterfaceMessages({ ...english, ...icons });
    });

    afterEach(() => wrapper?.unmount());

    it('filters catalog names, tags and variant, and commits only after confirmation', async () => {
        wrapper = openPicker({ modelValue: 'jobs', defaultCode: 'jobs' });
        await button(wrapper, 'Choose icon').trigger('click');
        await vi.waitFor(() => expect(wrapper.find('input[type="radio"]').exists()).toBe(true));
        const search = wrapper.get('input[type="search"]');
        await search.setValue('favorite');
        await selectFilter(wrapper, 'Style').setValue('filled');
        const star = wrapper.get('input[value="lucide:star-filled"]');
        await star.setValue();
        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
        await button(wrapper, 'Use icon').trigger('click');
        expect(wrapper.emitted('update:modelValue')).toEqual([['lucide:star-filled']]);
        expect(JSON.parse(window.localStorage.getItem(storageKey))).toEqual(['lucide:star-filled']);
    });

    it('paginates the local catalog and can reset an override to the supplied default', async () => {
        wrapper = openPicker({ modelValue: 'tabler:star', defaultCode: 'jobs' });
        await button(wrapper, 'Choose icon').trigger('click');
        await vi.waitFor(() => expect(wrapper.find('input[type="radio"]').exists()).toBe(true));
        const first = wrapper.get('input[type="radio"]').element.value;
        await button(wrapper, 'Next').trigger('click');
        expect(wrapper.get('input[type="radio"]').element.value).not.toBe(first);
        await button(wrapper, 'Use default').trigger('click');
        expect(wrapper.emitted('update:modelValue')).toEqual([['jobs']]);
    });

    it('ignores malformed and unavailable stored items and clears override without a default', async () => {
        window.localStorage.setItem(storageKey, JSON.stringify(['tabler:star', 'tabler:unknown-fixture', {}, 'tabler:star']));
        wrapper = openPicker({ modelValue: 'tabler:star' });
        await button(wrapper, 'Choose icon').trigger('click');
        await vi.waitFor(() => expect(wrapper.find('[data-test="recent-icons"]').exists()).toBe(true));
        const recents = wrapper.get('[data-test="recent-icons"]');
        expect(recents.text()).toContain('Star');
        expect(recents.findAll('button')).toHaveLength(1);
        await button(wrapper, 'Clear icon').trigger('click');
        expect(wrapper.emitted('update:modelValue')).toEqual([['']]);
    });

    it('labels the first result independently of its outer form field and previews outline controls', async () => {
        wrapper = mount({
            render: () => h(FormField, { id: 'my-icon', label: 'Brand icon', required: true }, {
                default: () => h(IconPicker),
            }),
        }, { attachTo: document.body, global: { plugins: [createPinia()], stubs: { Teleport: true } } });
        await button(wrapper, 'Choose icon').trigger('click');
        await vi.waitFor(() => expect(wrapper.find('input[type="radio"]').exists()).toBe(true));
        await selectFilter(wrapper, 'Category').setValue('health');
        await wrapper.get('input[type="search"]').setValue('system-activity');
        const radio = wrapper.get('input[value="lucide:activity"]');
        expect(radio.attributes('id')).not.toBe('my-icon');
        expect(wrapper.get(`label[for="${radio.attributes('id')}"]`).text()).toBe('Activity');
        expect(radio.attributes('required')).toBeUndefined();
        await radio.setValue();
        await selectFilter(wrapper, 'Preview size (px)').setValue('18');
        await selectFilter(wrapper, 'Stroke width').setValue('1.5');
        await vi.waitFor(() => expect(wrapper.find('svg[width="18"][stroke-width="1.5"]').exists()).toBe(true));
    });

    it('matches localized names without accents, categories, localized descriptions and historical aliases', async () => {
        localized.value = { nut: 'Noix grillée' };
        wrapper = openPicker({ modelValue: 'tabler:acorn' });
        await button(wrapper, 'Choose icon').trigger('click');
        await vi.waitFor(() => expect(wrapper.find('input[type="radio"]').exists()).toBe(true));
        const input = wrapper.get('input[type="search"]');
        for (const phrase of ['noix grillee', 'tabler:acorn', 'food noix']) {
            await input.setValue(phrase);
            await vi.waitFor(() => expect(wrapper.find('input[value="lucide:nut"]').exists()).toBe(true));
            const choice = wrapper.get('input[value="lucide:nut"]').element.closest('label');
            expect(choice.textContent.trim()).toBe('Noix grillée');
            expect(choice.querySelector('[title]').title).toContain('Noix grillée');
        }
        expect(button(wrapper, 'Use icon').element.disabled).toBe(true);
        await button(wrapper, 'Cancel').trigger('click');
        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    });

    it('preserves the current disabled icon and excludes it from both results and recents', async () => {
        disabled.value.add('lucide:star');
        window.localStorage.setItem(storageKey, JSON.stringify(['tabler:star']));
        wrapper = openPicker({ modelValue: 'tabler:star' });
        await button(wrapper, 'Choose icon').trigger('click');
        await vi.waitFor(() => expect(wrapper.find('input[type="radio"]').exists()).toBe(true));
        await wrapper.get('input[type="search"]').setValue('star');
        expect(wrapper.find('input[value="lucide:star"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="recent-icons"]').exists()).toBe(false);
        expect(button(wrapper, 'Use icon').element.disabled).toBe(true);
        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    });

    it('matches translated synonyms while keeping an inactive historical default unavailable', async () => {
        localized.value = { bookmark: 'Lesezeichen', star: 'Stern' };
        disabled.value.add('tabler:star');
        window.localStorage.setItem(storageKey, JSON.stringify(['tabler:star']));
        wrapper = openPicker({ modelValue: 'lucide:nut', defaultCode: 'tabler:star' });
        await button(wrapper, 'Choose icon').trigger('click');
        await vi.waitFor(() => expect(wrapper.find('input[type="radio"]').exists()).toBe(true));
        await wrapper.get('input[type="search"]').setValue('lesezeichen rating');
        const radio = wrapper.get('input[value="lucide:star"]');
        expect(radio.element.closest('label').textContent.trim()).toBe('Stern');
        expect(wrapper.find('[data-test="recent-icons"]').exists()).toBe(false);
        expect(button(wrapper, 'Use default').element.disabled).toBe(true);
        await radio.setValue();
        await button(wrapper, 'Use icon').trigger('click');
        expect(wrapper.emitted('update:modelValue')).toEqual([['lucide:star']]);
    });
});
