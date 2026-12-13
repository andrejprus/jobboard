import { describe, it, expect, vi, beforeEach } from 'vitest';
import { h, ref } from 'vue';
import FormSkillsSelect from '@/components/forms/FormSkillsSelect.vue';
import api from '@/api/client';
import { mountPage, httpError, deferred, flushPromises } from '../helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const PHP = { id: 1, name: 'PHP' };
const CSHARP = { id: 2, name: 'C#' };
const CPP = { id: 3, name: 'C++' };
const skillPage = (...skills) => ({ data: { data: skills } });

// Host with a real v-model, as the pages use it.
async function mountPicker(initial = [], props = {}, slots = {}) {
    const selected = ref(initial);
    const Host = {
        render: () => h(FormSkillsSelect, { ...props, modelValue: selected.value, 'onUpdate:modelValue': (v) => { selected.value = v; } }, slots),
    };
    const result = await mountPage(Host);
    return { ...result, selected, input: result.wrapper.find('input') };
}

async function type(input, text) {
    await input.setValue(text);
    await vi.advanceTimersByTimeAsync(300);
    await flushPromises();
}

describe('FormSkillsSelect', () => {
    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    });

    it('regression: skill search sends the query as an encoded param (C#, C++, R&D)', async () => {
        api.get.mockResolvedValue(skillPage(CSHARP));
        const { input } = await mountPicker();

        for (const term of ['C#', 'C++', 'R&D']) {
            await type(input, term);
            // the term travels in `params` (axios encodes it), never pasted into the URL
            expect(api.get).toHaveBeenLastCalledWith('/v1/public/references/skills', { params: { q: term, locale: 'en', per_page: 20 }, signal: expect.any(AbortSignal) });
        }
        expect(api.get.mock.calls.every(([url]) => url === '/v1/public/references/skills')).toBe(true);
    });

    it('debounces: one request 300 ms after the last keystroke, with the trimmed text', async () => {
        api.get.mockResolvedValue(skillPage(PHP));
        const { wrapper, input } = await mountPicker();

        await input.setValue('P');
        await vi.advanceTimersByTimeAsync(200);
        await input.setValue(' PHP ');
        await vi.advanceTimersByTimeAsync(299);
        expect(api.get).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(1);
        await flushPromises();

        expect(api.get).toHaveBeenCalledTimes(1);
        expect(api.get).toHaveBeenCalledWith('/v1/public/references/skills', { params: { q: 'PHP', locale: 'en', per_page: 20 }, signal: expect.any(AbortSignal) });
        expect(wrapper.findAll('[role="option"]').map((b) => b.text())).toEqual(['PHP']);
    });

    it('adds a clicked suggestion once and clears the search', async () => {
        api.get.mockResolvedValue(skillPage(PHP, CPP));
        const { wrapper, input, selected } = await mountPicker([PHP]);

        await type(input, 'p');
        await wrapper.get('[role="option"]').trigger('click');
        expect(selected.value).toEqual([PHP, CPP]);
        expect(input.element.value).toBe('');
        expect(input.attributes('aria-expanded')).toBe('false');
        expect(wrapper.get('.form-option-panel').element.style.display).toBe('none');

        // already selected: no duplicate
        await type(input, 'p');
        expect(wrapper.findAll('[role="option"]')).toHaveLength(0);
        expect(selected.value).toEqual([PHP, CPP]);
    });

    it('removes a selected skill', async () => {
        const { wrapper, selected } = await mountPicker([PHP, CSHARP]);
        expect(wrapper.text()).toContain('PHP');
        await wrapper.find('button[aria-label="Remove PHP"]').trigger('click');
        expect(selected.value).toEqual([CSHARP]);
    });

    it('regression: Enter in the skill search picks a suggestion instead of submitting the form', async () => {
        api.get.mockResolvedValue(skillPage(CSHARP));
        const onSubmit = vi.fn();
        const selected = ref([]);
        const Form = {
            render: () => h('form', { onSubmit }, [h(FormSkillsSelect, { modelValue: selected.value, 'onUpdate:modelValue': (v) => { selected.value = v; } })]),
        };
        const { wrapper } = await mountPage(Form);
        const input = wrapper.find('input');

        // Enter before any suggestion: nothing happens
        const early = await input.trigger('keydown', { key: 'Enter' });
        expect(early).toBeUndefined();
        expect(selected.value).toEqual([]);

        await type(input, 'c#');
        const event = new KeyboardEvent('keydown', { key: 'Enter', cancelable: true });
        input.element.dispatchEvent(event);
        await flushPromises();

        expect(event.defaultPrevented).toBe(true);
        expect(selected.value).toEqual([CSHARP]);
        expect(onSubmit).not.toHaveBeenCalled();
    });

    it('restores initial suggestions after an unmatched query is cleared', async () => {
        api.get.mockResolvedValue(skillPage());
        const { wrapper, input } = await mountPicker();

        await type(input, 'zzz');
        expect(wrapper.text()).toContain('No skills match "zzz".');

        api.get.mockResolvedValueOnce(skillPage(PHP));
        await type(input, '   ');
        expect(api.get).toHaveBeenCalledTimes(2);
        expect(api.get.mock.calls[1][1].params.q).toBeUndefined();
        expect(wrapper.get('[role=option]').text()).toBe('PHP');
        expect(wrapper.text()).not.toContain('No skills match');
    });

    it('ignores a slow answer for an older query', async () => {
        const slow = deferred();
        api.get.mockReturnValueOnce(slow.promise).mockResolvedValueOnce(skillPage(CPP));
        const { wrapper, input } = await mountPicker();

        await type(input, 'c');
        await type(input, 'c++');
        expect(api.get.mock.calls[0][1].signal.aborted).toBe(true);
        slow.resolve(skillPage(PHP));
        await flushPromises();

        expect(wrapper.findAll('[role="option"]').map((b) => b.text())).toEqual(['C++']);
    });

    it('shows an error when the search fails', async () => {
        api.get.mockRejectedValue(httpError(500));
        const { wrapper, input } = await mountPicker();
        await type(input, 'php');
        expect(wrapper.text()).toContain('Could not search skills.');
    });

    it('offers active catalog suggestions on opening and restores them after clearing the query', async () => {
        api.get.mockResolvedValueOnce(skillPage(PHP, CPP)).mockResolvedValueOnce(skillPage(CSHARP)).mockResolvedValueOnce(skillPage(PHP, CPP));
        const { wrapper, input } = await mountPicker([PHP]);
        expect(api.get).not.toHaveBeenCalled();
        await input.trigger('focus');
        await vi.advanceTimersByTimeAsync(1);
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith('/v1/public/references/skills', {
            params: { q: undefined, locale: 'en', per_page: 20 }, signal: expect.any(AbortSignal),
        });
        expect(wrapper.get('[role=option]').text()).toBe('C++');
        await type(input, 'C#');
        expect(wrapper.get('[role=option]').text()).toBe('C#');
        await type(input, '');
        expect(wrapper.get('[role=option]').text()).toBe('C++');
        await input.trigger('focusout');
        await input.trigger('blur');
        await vi.advanceTimersByTimeAsync(300);
        expect(input.attributes('aria-expanded')).toBe('false');
        expect(api.get).toHaveBeenCalledTimes(3);
    });

    it('shows the empty text, label and custom input id', async () => {
        const { wrapper } = await mountPicker([], { label: 'Add Skills', id: 'x-skills' }, { 'empty-selection': () => 'No skills added yet.' });
        expect(wrapper.find('label').text()).toBe('Add Skills');
        expect(wrapper.find('label').attributes('for')).toBe('x-skills');
        expect(wrapper.find('input').attributes('id')).toBe('x-skills');
        expect(wrapper.text()).toContain('No skills added yet.');
    });

    it('works without a v-model (defaults) and stops its timer on unmount', async () => {
        const { wrapper } = await mountPage(FormSkillsSelect);
        expect(wrapper.get('[role=combobox]').element.value).toBe('');
        await wrapper.find('input').setValue('php');
        wrapper.unmount();
        await vi.advanceTimersByTimeAsync(1000);
        expect(api.get).not.toHaveBeenCalled();
    });
});
