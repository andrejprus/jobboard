import { mount, flushPromises } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { h, nextTick, ref } from 'vue';
import { beforeEach, expect, it, vi } from 'vitest';
import { loadReferencePage } from '@/api/references';
import FormReferenceLookup from '@/components/forms/FormReferenceLookup.vue';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { listPublicCompanies } from '@/modules/companies/api';
import { useLanguageStore } from '@/stores/language';
import { deferred } from './helpers';

vi.mock('@/api/references', () => ({ loadReferencePage: vi.fn() }));
vi.mock('@/modules/companies/api', () => ({ listPublicCompanies: vi.fn() }));

beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
});

const page = (data, last = 1) => ({ data: { data, meta: { last_page: last } } });
const requests = () => loadReferencePage.mock.calls.map(([, request]) => request.params);
const retry = 'button[data-input-action="refresh"]';

function lookup(initial, attrs = {}) {
    const model = ref(initial);
    const props = ref(attrs);
    const selection = vi.fn();
    const wrapper = mount({
        render: () => h('form', h(FormReferenceLookup, {
            kind: 'skills', name: 'reference', modelValue: model.value, ...props.value,
            'onUpdate:modelValue': value => { model.value = value; }, onSelection: selection,
        })),
    }, { attachTo: document.body, global: { plugins: [createPinia()] } });
    const input = wrapper.get('[role=combobox]');
    const submitted = () => new FormData(wrapper.element).getAll('reference');
    const options = () => wrapper.findAll('[role=option]');
    return { wrapper, input, submitted, options, model, props, selection };
}

it('keeps earlier results and retries only the failed search page without resolving the selected ID again', async () => {
    const later = deferred();
    loadReferencePage.mockResolvedValueOnce(page([{ id: 8, name: 'Design' }]))
        .mockResolvedValueOnce(page([{ id: 10, name: 'Layout' }], 2))
        .mockRejectedValueOnce(new Error('Offline')).mockReturnValueOnce(later.promise);
    const { input, wrapper, options, submitted, model } = lookup(8);
    await flushPromises();
    expect(input.element.value).toBe('Design');
    await input.setValue('Lay');
    await vi.advanceTimersByTimeAsync(searchDebounceMs);
    expect(options().map(item => item.text())).toEqual(['Layout']);
    await wrapper.get('.form-option-panel').trigger('scroll');
    await flushPromises();
    await vi.dynamicImportSettled();
    expect(wrapper.findAll(retry)).toHaveLength(1);
    await wrapper.get(retry).trigger('click');
    await vi.advanceTimersByTimeAsync(searchDebounceMs);
    expect(requests().map(({ page }) => page)).toEqual([1, 1, 2, 2]);
    expect(input.attributes('aria-busy')).toBe('true');
    expect(options().map(item => item.text())).toEqual(['Layout']);
    expect(submitted()).toEqual(['8']);
    later.resolve(page([{ id: 11, name: 'Layering' }], 2));
    await flushPromises();
    await options()[1].trigger('click');
    expect(model.value).toBe('11');
    expect(submitted()).toEqual(['11']);
    expect(input.element.value).toBe('Layering');
    expect(loadReferencePage).toHaveBeenCalledTimes(4);
});

it('keeps a profession code in the submitted value when choosing another branch of the same profession', async () => {
    const profession = { id: 11, code: '0011', name: 'designer', paths: [
        { category_id: 1, category_key: 'art', category_name: 'Art' },
        { category_id: 2, category_key: 'tech', category_name: 'Technology', subcategory_id: 7, subcategory_code: 'ui' },
    ] };
    loadReferencePage.mockResolvedValue(page([profession]));
    const { input, options, selection, model, submitted } = lookup('0011', { kind: 'professions', valueKey: 'code' });
    await flushPromises();
    await input.trigger('focus');
    await vi.advanceTimersByTimeAsync(0);
    expect(options().map(item => item.attributes('aria-label'))).toEqual(['Art / Designer', 'Technology / Designer']);
    await options()[1].trigger('click');
    expect(selection).toHaveBeenCalledWith(expect.objectContaining({ id: 11, category_key: 'tech', subcategory_code: 'ui' }));
    expect(model.value).toBe('0011');
    expect(submitted()).toEqual(['0011']);
    expect(input.element.value).toBe('Designer');
    expect(loadReferencePage).toHaveBeenCalledTimes(2);
});

it('skips fully selected and excluded pages, chooses with Enter and removes one chip without losing the others', async () => {
    const first = { id: 1, name: 'SQL' };
    loadReferencePage.mockResolvedValueOnce(page([first]))
        .mockResolvedValueOnce(page([first], 3))
        .mockResolvedValueOnce(page([{ id: 2, name: 'Excluded' }], 3))
        .mockResolvedValueOnce(page([{ id: 3, name: 'NoSQL' }], 3));
    const { input, wrapper, options, submitted, model } = lookup(['1'], { multiple: true, exclude: ['2'] });
    await flushPromises();
    await input.setValue('SQL');
    await vi.advanceTimersByTimeAsync(searchDebounceMs);
    expect(requests().slice(1).map(({ page, q }) => [page, q])).toEqual([[1, 'SQL'], [2, 'SQL'], [3, 'SQL']]);
    expect(options().map(item => item.text())).toEqual(['NoSQL']);
    await input.trigger('keydown', { key: 'Enter' });
    expect(model.value).toEqual(['1', '3']);
    expect(submitted()).toEqual(['1', '3']);
    expect(input.element.value).toBe('');
    await wrapper.get('button[aria-label="Remove SQL"]').trigger('click');
    expect(submitted()).toEqual(['3']);
    expect(wrapper.get('.form-chip bdi').text()).toBe('NoSQL');
    expect(loadReferencePage).toHaveBeenCalledTimes(4);
});

it('restores IDs in order, reports busy state and retries only the unresolved batch', async () => {
    const ids = Array.from({ length: 21 }, (_, index) => String(index + 1));
    const last = deferred();
    loadReferencePage.mockResolvedValueOnce(page(ids.slice(0, 20).reverse().map(id => ({ id: Number(id), name: 'Skill ' + id }))))
        .mockReturnValueOnce(last.promise).mockResolvedValueOnce(page([{ id: 21, name: 'Final skill' }]));
    const { wrapper, input, submitted } = lookup(ids, { multiple: true });
    await flushPromises();
    expect(input.attributes('aria-busy')).toBe('true');
    expect(submitted()).toEqual(ids);
    last.reject(new Error('Offline'));
    await flushPromises();
    await vi.dynamicImportSettled();
    expect(wrapper.get('.form-chip bdi').text()).toBe('Skill 1');
    await wrapper.get(retry).trigger('click');
    await flushPromises();
    expect(requests().map(({ ids }) => ids)).toEqual([ids.slice(0, 20), ['21'], ['21']]);
    expect(wrapper.text()).toContain('Skill 1');
    expect(wrapper.find(retry).exists()).toBe(false);
    expect(submitted()).toEqual(ids);
    await wrapper.get('.form-chip-list + button').trigger('click');
    expect(wrapper.findAll('.form-chip bdi').at(-1).text()).toBe('Final skill');
});

it('keeps the in-flight ID lookup when adding a known result and accepts only its current labels', async () => {
    const saved = deferred();
    loadReferencePage.mockReturnValueOnce(saved.promise).mockResolvedValueOnce(page([{ id: 2, name: 'CSS' }]));
    const { input, wrapper, options, submitted } = lookup(['1'], { multiple: true });
    await input.setValue('CSS');
    await vi.advanceTimersByTimeAsync(searchDebounceMs);
    await options()[0].trigger('click');
    expect(submitted()).toEqual(['1', '2']);
    expect(loadReferencePage).toHaveBeenCalledTimes(2);
    expect(loadReferencePage.mock.calls[0][1].signal.aborted).toBe(false);
    saved.resolve(page([{ id: 1, name: 'HTML' }]));
    await flushPromises();
    expect(wrapper.findAll('.form-chip bdi').map(node => node.text())).toEqual(['HTML', 'CSS']);
});

it('keeps pagination available after a failed label lookup and recovers the saved label from later results', async () => {
    loadReferencePage.mockRejectedValueOnce(new Error('Offline'))
        .mockResolvedValueOnce(page([{ id: 8, name: 'Java' }], 2))
        .mockResolvedValueOnce(page([{ id: 8, name: 'Java' }, { id: 9, name: 'JavaScript' }], 2));
    const { input, wrapper, options, submitted } = lookup('9');
    await flushPromises();
    await vi.dynamicImportSettled();
    expect(wrapper.find(retry).exists()).toBe(true);
    await input.setValue('Java');
    await vi.advanceTimersByTimeAsync(searchDebounceMs);
    expect(wrapper.find(retry).exists()).toBe(false);
    await wrapper.get('.form-option-panel button').trigger('click');
    await flushPromises();
    expect(options().map(item => item.text())).toEqual(['Java', 'JavaScript']);
    expect(wrapper.find('.form-option-panel button').exists()).toBe(false);
    await input.trigger('keydown', { key: 'Escape' });
    expect(input.element.value).toBe('JavaScript');
    expect(submitted()).toEqual(['9']);
    expect(wrapper.find(retry).exists()).toBe(false);
    expect(requests().map(({ page }) => page)).toEqual([1, 1, 2]);
});

it('cancels stale label lookups on parent, language and key changes without submitting a label', async () => {
    const stale = deferred();
    loadReferencePage.mockReturnValueOnce(stale.promise)
        .mockResolvedValueOnce(page([{ id: 9, name: 'Engineer' }]))
        .mockResolvedValueOnce(page([{ id: 9, name: 'Inžinierius' }]))
        .mockResolvedValueOnce(page([{ id: 41, code: '9', name: 'Technikas' }]));
    const { input, props, submitted } = lookup('9', { kind: 'positions', parentId: 2 });
    props.value.parentId = 3;
    await flushPromises();
    expect(loadReferencePage.mock.calls[0][1].signal.aborted).toBe(true);
    expect(requests()[1]).toMatchObject({ ids: ['9'], parent_id: 3, include_narrower: 1 });
    expect(input.element.value).toBe('Engineer');
    useLanguageStore().current = 'lt';
    await flushPromises();
    expect(requests()[2].locale).toBe('lt');
    expect(input.element.value).toBe('Inžinierius');
    props.value.valueKey = 'code';
    await flushPromises();
    expect(requests()[3]).toMatchObject({ codes: ['9'], locale: 'lt', parent_id: 3 });
    stale.resolve(page([{ id: 9, name: 'Obsolete' }]));
    await flushPromises();
    expect(input.element.value).toBe('Technikas');
    expect(submitted()).toEqual(['9']);
});

it('announces empty results, ignores stale responses and preserves the ID on Escape', async () => {
    const stale = deferred();
    loadReferencePage.mockResolvedValueOnce(page([{ id: 17, name: 'Vue' }]))
        .mockReturnValueOnce(stale.promise).mockResolvedValueOnce(page([]));
    const { input, wrapper, submitted, options } = lookup('17');
    await flushPromises();
    await input.setValue('old');
    await vi.advanceTimersByTimeAsync(searchDebounceMs);
    await input.setValue('new');
    await input.setValue('new ');
    expect(loadReferencePage.mock.calls[1][1].signal.aborted).toBe(true);
    expect(input.attributes('aria-busy')).toBe('true');
    await vi.advanceTimersByTimeAsync(searchDebounceMs);
    expect(wrapper.get('[role=status]').text()).toBe('No matching options.');
    stale.resolve(page([{ id: 21, name: 'Old' }]));
    await flushPromises();
    expect(options()).toHaveLength(0);
    await input.setValue(' new ');
    await vi.advanceTimersByTimeAsync(searchDebounceMs);
    expect(loadReferencePage).toHaveBeenCalledTimes(3);
    await input.trigger('keydown', { key: 'Escape' });
    await nextTick();
    expect(input.element.value).toBe('Vue');
    expect(submitted()).toEqual(['17']);
});

it('restores a company by ID and clears it without submitting a name or the search text', async () => {
    listPublicCompanies.mockResolvedValueOnce(page([{ id: 5, name: 'North' }]))
        .mockResolvedValueOnce(page([{ id: 7, name: 'South' }]));
    const { input, wrapper, model, options, submitted } = lookup('5', { kind: 'companies' });
    await vi.dynamicImportSettled();
    await flushPromises();
    expect(listPublicCompanies.mock.calls[0][0].params.id).toBe('5');
    expect(input.element.value).toBe('North');
    await input.setValue('Sou');
    await vi.advanceTimersByTimeAsync(searchDebounceMs);
    await vi.dynamicImportSettled();
    expect(submitted()).toEqual(['5']);
    await options()[0].trigger('click');
    expect(model.value).toBe('7');
    expect(input.element.value).toBe('South');
    expect(submitted()).toEqual(['7']);
    await wrapper.get('button[data-input-action="clear"]').trigger('click');
    expect(model.value).toBe('');
    expect(submitted()).toEqual([]);
    expect(listPublicCompanies).toHaveBeenCalledTimes(2);
    expect(loadReferencePage).not.toHaveBeenCalled();
});
