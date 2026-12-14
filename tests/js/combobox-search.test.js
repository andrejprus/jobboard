import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { h, nextTick, reactive, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { FormCombobox, FormSelect } from '@/components/forms';
import { useGeographyPage } from '@/modules/geography/composables/useGeographyPage';
import { fetchGeography } from '@/modules/geography/api';

vi.mock('@/modules/geography/api', async original => ({ ...await original(), fetchGeography: vi.fn() }));

function field(component, options, initial) {
    const value = ref(initial);
    const props = reactive(options);
    const wrapper = mount({ render: () => h('form', [
        h(component, { name: 'city', ...props, modelValue: value.value, 'onUpdate:modelValue': id => { value.value = id; } }),
    ]) }, { attachTo: document.body, global: { plugins: [createPinia()] } });
    return {
        wrapper, props, value, input: () => wrapper.get('input[role="combobox"]'),
        submitted: () => new FormData(wrapper.element).getAll('city'),
    };
}

describe('directory combobox', () => {
    it('matches labels in any word order without diacritics, skips disabled rows and never accepts a draft', async () => {
        const { wrapper, value, input, submitted } = field(FormSelect, {
            searchable: true, options: [
                { value: 0, label: 'Kaunas' },
                { value: 32, label: 'Šiaulių apskritis', disabled: true },
                { value: 34, label: 'Šiaulių miesto savivaldybė' },
            ],
        }, 0);
        const trigger = wrapper.get('select');
        await trigger.trigger('keydown', { key: 'ArrowDown', altKey: true });
        await input().setValue('34');
        await input().trigger('keydown', { key: 'Enter' });
        expect(submitted()).toEqual(['0']);
        await input().setValue('sav siauliu');
        expect(wrapper.findAll('[role="option"]').map(option => option.text())).toEqual(['Šiaulių miesto savivaldybė']);
        await input().setValue('siauliu');
        await input().trigger('keydown', { key: 'Enter' });
        expect(value.value).toBe(34);
        expect(submitted()).toEqual(['34']);
        expect(document.activeElement).toBe(trigger.element);
    });

    it('separates loading, retry, paging and empty states, retaining confirmed values and input focus', async () => {
        const onMore = vi.fn();
        const onRetry = vi.fn();
        const { wrapper, props, input, submitted } = field(FormCombobox, {
            optionsLoading: true, selectedLabel: 'Berlin', filter: false, onMore, onRetry,
        }, '0002');
        input().element.focus();
        await input().setValue('a');
        expect(wrapper.get('[role="status"]').text()).toBe('Loading...');
        expect(input().attributes('aria-busy')).toBe('true');
        props.optionsLoading = false;
        props.optionsFailed = true;
        await vi.dynamicImportSettled();
        await wrapper.get('[data-input-action="refresh"]').trigger('click');
        expect(onRetry).toHaveBeenCalledOnce();
        expect(wrapper.get('[role="status"]').text()).not.toContain('No matching');
        props.optionsFailed = false;
        await nextTick();
        expect(wrapper.get('[role="status"]').text()).toBe('No matching options.');
        props.hasMore = true;
        props.options = [{ value: '0035', label: 'Paris' }];
        await nextTick();
        const button = wrapper.get('.form-option-panel button');
        button.element.focus();
        await button.trigger('click');
        expect(onMore).toHaveBeenCalledOnce();
        expect(document.activeElement).toBe(input().element);
        await input().trigger('keydown', { key: 'Escape' });
        expect(submitted()).toEqual(['0002']);
        expect(input().element.value).toBe('Berlin');
    });

    it('matches remote results by typed value even when their order differs from the native options', async () => {
        const choices = [{ value: 0, label: 'London' }, { value: 9, label: 'Rome' }, { value: 14, label: 'Paris' }];
        const onSearch = vi.fn();
        const { wrapper, props, submitted, value } = field(FormSelect, {
            options: choices, remote: true, results: [], onSearch, placeholder: 'City',
        }, 0);
        await wrapper.get('select').trigger('keydown', { key: 'r' });
        await flushPromises();
        expect(onSearch).toHaveBeenCalledWith('r');
        expect(wrapper.findAll('[role="option"]')).toHaveLength(0);
        props.results = [choices[2], choices[1]];
        await nextTick();
        await wrapper.get('[role="option"]').trigger('click');
        props.options = [choices[2]];
        await nextTick();
        expect(submitted()).toEqual(['14']);
        expect(value.value).toBe(14);
    });

    it('appends geography pages once, retains rows on failure and resets on changed scope', async () => {
        fetchGeography.mockResolvedValueOnce({ data: [{ id: 1 }], meta: { last_page: 2 } })
            .mockRejectedValueOnce(new Error('interrupted'))
            .mockResolvedValueOnce({ data: [{ id: 1 }, { id: 2 }], meta: { last_page: 2 } })
            .mockResolvedValueOnce({ data: [{ id: 3 }] });
        const path = ref('LT');
        const source = useGeographyPage({ path, scope: () => 'public', locale: () => 'lt', query: () => '', append: true });
        await flushPromises();
        source.loadMore();
        await flushPromises();
        expect(source.error.value).toBe(true);
        expect(source.records.value).toEqual([{ id: 1 }]);
        source.reload();
        await flushPromises();
        expect(source.records.value).toEqual([{ id: 1 }, { id: 2 }]);
        expect(source.hasMore.value).toBe(false);
        path.value = 'LV';
        await flushPromises();
        expect(source.records.value).toEqual([{ id: 3 }]);
        expect(fetchGeography.mock.calls.map(([, options]) => options.params.page)).toEqual([1, 2, 2, 1]);
    });
});
