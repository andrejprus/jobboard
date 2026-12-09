import { describe, it, expect, vi, beforeEach } from 'vitest';
import { h, ref } from 'vue';
import SkillPicker from '@/components/SkillPicker.vue';
import api from '@/services/api';
import { mountPage, httpError, deferred, flushPromises } from '../helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const PHP = { id: 1, name: 'PHP' };
const CSHARP = { id: 2, name: 'C#' };
const CPP = { id: 3, name: 'C++' };

// Host with a real v-model, as the pages use it.
async function mountPicker(initial = [], props = {}) {
    const selected = ref(initial);
    const Host = {
        render: () => h(SkillPicker, { ...props, modelValue: selected.value, 'onUpdate:modelValue': (v) => { selected.value = v; } }),
    };
    const result = await mountPage(Host);
    return { ...result, selected, input: result.wrapper.find('input') };
}

async function type(input, text) {
    await input.setValue(text);
    await vi.advanceTimersByTimeAsync(300);
    await flushPromises();
}

describe('SkillPicker', () => {
    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    });

    it('regression: skill search sends the query as an encoded param (C#, C++, R&D)', async () => {
        api.get.mockResolvedValue({ data: [CSHARP] });
        const { input } = await mountPicker();

        for (const term of ['C#', 'C++', 'R&D']) {
            await type(input, term);
            // the term travels in `params` (axios encodes it), never pasted into the URL
            expect(api.get).toHaveBeenLastCalledWith('/skills', { params: { query: term } });
        }
        expect(api.get.mock.calls.every(([url]) => url === '/skills')).toBe(true);
    });

    it('debounces: one request 300 ms after the last keystroke, with the trimmed text', async () => {
        api.get.mockResolvedValue({ data: [PHP] });
        const { wrapper, input } = await mountPicker();

        await input.setValue('P');
        await vi.advanceTimersByTimeAsync(200);
        await input.setValue(' PHP ');
        await vi.advanceTimersByTimeAsync(299);
        expect(api.get).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(1);
        await flushPromises();

        expect(api.get).toHaveBeenCalledTimes(1);
        expect(api.get).toHaveBeenCalledWith('/skills', { params: { query: 'PHP' } });
        expect(wrapper.findAll('[role="listbox"] button').map((b) => b.text())).toEqual(['PHP']);
    });

    it('adds a clicked suggestion once and clears the search', async () => {
        api.get.mockResolvedValue({ data: [PHP, CPP] });
        const { wrapper, input, selected } = await mountPicker([PHP]);

        await type(input, 'p');
        await wrapper.findAll('[role="listbox"] button')[1].trigger('click');
        expect(selected.value).toEqual([PHP, CPP]);
        expect(input.element.value).toBe('');
        expect(wrapper.find('[role="listbox"]').exists()).toBe(false);

        // already selected: no duplicate
        await type(input, 'p');
        await wrapper.findAll('[role="listbox"] button')[0].trigger('click');
        expect(selected.value).toEqual([PHP, CPP]);
    });

    it('removes a selected skill', async () => {
        const { wrapper, selected } = await mountPicker([PHP, CSHARP]);
        expect(wrapper.text()).toContain('PHP');
        await wrapper.find('button[aria-label="Remove PHP"]').trigger('click');
        expect(selected.value).toEqual([CSHARP]);
    });

    it('regression: Enter in the skill search picks a suggestion instead of submitting the form', async () => {
        api.get.mockResolvedValue({ data: [CSHARP] });
        const onSubmit = vi.fn();
        const selected = ref([]);
        const Form = {
            render: () => h('form', { onSubmit }, [h(SkillPicker, { modelValue: selected.value, 'onUpdate:modelValue': (v) => { selected.value = v; } })]),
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

    it('says when nothing matches and clears results for an empty query', async () => {
        api.get.mockResolvedValue({ data: [] });
        const { wrapper, input } = await mountPicker();

        await type(input, 'zzz');
        expect(wrapper.text()).toContain('No skills match "zzz".');

        await type(input, '   ');
        expect(api.get).toHaveBeenCalledTimes(1);
        expect(wrapper.text()).not.toContain('No skills match');
    });

    it('ignores a slow answer for an older query', async () => {
        const slow = deferred();
        api.get.mockReturnValueOnce(slow.promise).mockResolvedValueOnce({ data: [CPP] });
        const { wrapper, input } = await mountPicker();

        await type(input, 'c');
        await type(input, 'c++');
        slow.resolve({ data: [PHP] });
        await flushPromises();

        expect(wrapper.findAll('[role="listbox"] button').map((b) => b.text())).toEqual(['C++']);
    });

    it('shows an error when the search fails', async () => {
        api.get.mockRejectedValue(httpError(500));
        const { wrapper, input } = await mountPicker();
        await type(input, 'php');
        expect(wrapper.text()).toContain('Could not search skills.');
    });

    it('shows the empty text, label and custom input id', async () => {
        const { wrapper } = await mountPicker([], { label: 'Add Skills', inputId: 'x-skills', emptyText: 'No skills added yet.' });
        expect(wrapper.find('label').text()).toBe('Add Skills');
        expect(wrapper.find('label').attributes('for')).toBe('x-skills');
        expect(wrapper.find('input').attributes('id')).toBe('x-skills');
        expect(wrapper.text()).toContain('No skills added yet.');
    });

    it('works without a v-model (defaults) and stops its timer on unmount', async () => {
        const { wrapper } = await mountPage(SkillPicker);
        expect(wrapper.find('label').text()).toBe('Skills');
        await wrapper.find('input').setValue('php');
        wrapper.unmount();
        await vi.advanceTimersByTimeAsync(1000);
        expect(api.get).not.toHaveBeenCalled();
    });
});
