import { afterEach, describe, expect, it, vi } from 'vitest';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import { suggestionGroups } from '@/components/forms/autocomplete';
import UiButton from '@/components/ui/UiButton.vue';
import { companySuggestions } from '@/composables/candidateWorkspace';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { deferred, flushPromises, mountPage } from './helpers';

async function field(props) {
    const { wrapper } = await mountPage(FormAutocomplete, {
        attachTo: document.body,
        props: {
            name: 'q', modelValue: '', ...props,
            'onUpdate:modelValue': value => wrapper.setProps({ modelValue: value }),
        },
        attrs: { 'aria-label': 'Search' },
    });
    const input = wrapper.get('input');
    input.element.focus();
    return { wrapper, input };
}

afterEach(() => vi.useRealTimers());

describe('free text with optional suggestions', () => {
    it('orders matches, collapses duplicate labels, supports aliases and checks field length', () => {
        const rows = ['Legal adviser', 'Adviser B', 'Adviser', 'adviser ', 'Assistant', 'Adviser responsible for financial compliance'];
        const names = groups => groups.flatMap(group => group.items.map(row => row.value));
        expect(names(suggestionGroups(rows, 'adviser', 20))).toEqual(['Adviser', 'Adviser B', 'Legal adviser']);
        expect(names(suggestionGroups(['Šiauliai'], 'siaul'))).toEqual(['Šiauliai']);
        expect(names(suggestionGroups(['Advokatas'], 'lawyer', 20, true))).toEqual(['Advokatas']);
    });

    it('accepts raw input, selects intentionally and clears without submitting a suggestion', async () => {
        const { wrapper, input } = await field({ suggestions: ['Designer', 'Developer'] });
        await input.setValue('De');
        await input.trigger('keydown', { key: 'Enter' });
        expect(wrapper.emitted('select')).toBeUndefined();
        expect(wrapper.emitted('submitText')).toHaveLength(1);
        expect(input.element.value).toBe('De');
        await input.setValue('D');
        await input.trigger('keydown', { key: 'ArrowUp' });
        await input.trigger('keydown', { key: 'Enter' });
        expect(input.element.value).toBe('Developer');
        expect(wrapper.emitted('select')).toHaveLength(1);
        await flushPromises();
        await wrapper.get('[data-input-action="clear"]').trigger('click');
        expect(input.element.value).toBe('');
        expect(wrapper.emitted('clear')).toHaveLength(1);
        await wrapper.setProps({ readonly: true });
        await input.trigger('keydown', { key: 'ArrowDown' });
        expect(input.attributes('aria-expanded')).toBe('false');
        wrapper.unmount();
    });

    it('cancels stale requests and never offers the previous company context', async () => {
        const a = deferred();
        const b = deferred();
        const loadSuggestions = vi.fn().mockReturnValueOnce(a.promise).mockReturnValueOnce(b.promise);
        const { wrapper, input } = await field({ contextKey: 'first', loadSuggestions });
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        const type = async value => {
            await input.setValue(value);
            await vi.advanceTimersByTimeAsync(searchDebounceMs + 1);
        };
        await type('a');
        expect(loadSuggestions).not.toHaveBeenCalled();
        await type('ab');
        await type('abc');
        expect(loadSuggestions.mock.calls[0][1].aborted).toBe(true);
        b.resolve(['Current']);
        a.resolve(['Obsolete']);
        await flushPromises();
        const panel = () => document.querySelector('.form-autocomplete-panel');
        expect(panel()?.textContent).toContain('Current');
        expect(panel()?.textContent).not.toContain('Obsolete');
        await wrapper.setProps({ contextKey: 'second' });
        expect(panel()).toBeNull();
        expect(loadSuggestions.mock.calls[1][1].aborted).toBe(true);
        wrapper.unmount();
    });

    it('only suggests names from the authorized company lookup', async () => {
        const request = vi.fn().mockResolvedValue({ data: [{ id: 8, name: 'Studio', contacts: [] }] });
        const { signal } = new AbortController();
        expect(await companySuggestions(request)('stu', signal)).toEqual(['Studio']);
        expect(request).toHaveBeenCalledWith({ params: { search: 'stu' }, signal });
    });
});

describe('semantic action colours', () => {
    it.each([['save', 'primary'], ['delete', 'danger'], ['lucide:trash-2', 'danger'], ['search', 'secondary']])(
        'retains the %s tone when pending and disabled', async (icon, tone) => {
            const { wrapper } = await mountPage(UiButton, { props: { icon, variant: 'secondary' } });
            expect(wrapper.get('button').attributes('data-variant')).toBe(tone);
            await wrapper.setProps({ loading: true });
            expect(wrapper.get('button').attributes('aria-busy')).toBe('true');
            expect(wrapper.get('button').attributes('data-variant')).toBe(tone);
            await wrapper.setProps({ loading: false, disabled: true });
            expect(wrapper.get('button').element.disabled).toBe(true);
            expect(wrapper.get('button').attributes('data-variant')).toBe(tone);
            wrapper.unmount();
        },
    );
});
