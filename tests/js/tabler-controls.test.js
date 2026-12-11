import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, ref } from 'vue';
import { FormCombobox, FormField, FormFileUpload, FormMultiSelect, FormPasswordInput, FormRichTextEditor, FormSelect, FormTagInput } from '@/components/forms';
import FileIcon from '@/components/data-display/FileIcon.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';

const views = [];
afterEach(() => views.splice(0).forEach((view) => view.unmount()));

async function field(Component, initial, props = {}, slots = {}, fieldProps = {}) {
    const value = ref(initial);
    const wrapper = mount(defineComponent({
        setup: () => () => h(FormField, { label: 'Field', name: 'field', ...fieldProps }, () => h(Component, {
            ...props, modelValue: value.value, 'onUpdate:modelValue': (update) => { value.value = update; },
        }, slots)),
    }), { attachTo: document.body, global: { plugins: [createPinia()] } });
    views.push(wrapper);
    await vi.dynamicImportSettled();
    return { wrapper, value };
}

const clear = 'button[aria-label="Clear field"]';
const clearSelection = 'button[aria-label="Clear selection"]';

it('clears a slotted nullable native select through its normal change event and restores focus', async () => {
    const onChange = vi.fn();
    const { wrapper, value } = await field(FormSelect, 7, { onChange }, {
        options: () => [h('option', { value: null }, 'No vacancy'), h('option', { value: 7 }, 'Developer')],
    });
    await wrapper.get(clear).trigger('click');

    expect(value.value).toBeNull();
    expect(wrapper.get('select').element.selectedIndex).toBe(0);
    expect(document.activeElement).toBe(wrapper.get('select').element);
    expect(onChange).toHaveBeenCalledOnce();
    expect(wrapper.find(clear).exists()).toBe(false);
});

it('uses only an available empty choice and keeps a required native selection', async () => {
    const options = [{ value: 'public', label: 'Public' }, { value: '', label: 'All' }];
    const optional = await field(FormSelect, 'public', { options });
    await optional.wrapper.get(clear).trigger('click');
    expect(optional.value.value).toBe('');

    const required = await field(FormSelect, 'public', { options }, {}, { required: true });
    const constrained = await field(FormSelect, 'public', { options: options.slice(0, 1) });
    expect(required.wrapper.find(clear).exists()).toBe(false);
    expect(constrained.wrapper.find(clear).exists()).toBe(false);
});

it('clears rich multiple selections and preserves required selection validity', async () => {
    const props = { options: [{ value: 7, label: 'Developer' }] };
    const slots = { option: ({ option }) => h('span', option.label) };
    const optional = await field(FormMultiSelect, [7], props, slots);
    const required = await field(FormMultiSelect, [7], props, slots, { required: true });
    const clearAll = 'button[aria-label="Clear all selections"]';
    expect(required.wrapper.find(clearAll).exists()).toBe(false);
    await optional.wrapper.get(clearAll).trigger('click');
    expect(optional.value.value).toEqual([]);
    expect(document.activeElement).toBe(optional.wrapper.get('[role=combobox]').element);
});

it('clears text search without deleting the retained required choice', async () => {
    const { wrapper, value } = await field(FormCombobox, 7, { options: [{ value: 7, label: 'Developer' }] }, {}, { required: true });
    const input = wrapper.get('[role=combobox]');
    expect(wrapper.find(clearSelection).exists()).toBe(false);
    await input.setValue('typed draft');
    await vi.dynamicImportSettled();
    await wrapper.get(clearSelection).trigger('click');
    expect(input.element.value).toBe('Developer');
    expect(value.value).toBe(7);
});

it('clears a populated tag control and keeps password visibility usable', async () => {
    const tags = await field(FormTagInput, ['tag']);
    await tags.wrapper.get('button[aria-label="Clear all selections"]').trigger('click');
    expect(tags.value.value).toEqual([]);

    const password = await field(FormPasswordInput, 'secret', {}, {}, { required: true });
    expect(password.wrapper.get('input').attributes('type')).toBe('password');
    await password.wrapper.get('button[aria-label="Show password"]').trigger('click');
    expect(password.wrapper.get('input').attributes('type')).toBe('text');
    await password.wrapper.get(clear).trigger('click');
    expect(password.value.value).toBe('');
    expect(password.wrapper.get('input').element.validity.valueMissing).toBe(true);
});

it('shows a decorative PDF icon next to an uploaded filename and can clear the file', async () => {
    const file = new File(['%PDF'], 'resume', { type: 'application/pdf' });
    const { wrapper, value } = await field(FormFileUpload, file);
    const row = wrapper.get('li');
    expect(row.text()).toContain('resume');
    expect(row.text()).toMatch(/4\s+bytes?/);
    await vi.waitFor(() => expect(row.get('svg.tabler-icon-file-type-pdf').attributes('aria-hidden')).toBe('true'));
    await wrapper.get('button[aria-label="Clear selected file"]').trigger('click');
    expect(value.value).toBeNull();
});

it('clears and restores rich text through the standard undo action', async () => {
    const { wrapper, value } = await field(FormRichTextEditor, '<p>Draft résumé</p>');
    await flushPromises();
    const editor = wrapper.get('[role=textbox]');
    expect(editor.text()).toBe('Draft résumé');
    await wrapper.get(clear).trigger('click');
    expect(editor.text()).toBe('');
    expect(value.value).toBe('');
    await wrapper.findAll('button').find((button) => button.text() === 'Undo').trigger('click');
    expect(value.value).toBe('<p>Draft résumé</p>');
});

it.each([
    [{ mime: 'VIDEO/MP4; profile=base', filename: 'wrong.docx' }, 'video'],
    [{ mime: 'application/octet-stream', filename: 'Résumé.DOCX' }, 'file-type-docx'],
    [{ extension: 'XLSX' }, 'file-spreadsheet'],
    [{ filename: 'data.unknown' }, 'file'],
])('uses a matching file pictogram for %j', async (props, icon) => {
    const wrapper = mount(FileIcon, { props });
    views.push(wrapper);
    await vi.waitFor(() => expect(wrapper.find(`svg.tabler-icon-${icon}`).exists()).toBe(true));
});

describe('status badges', () => {
    it('pairs known status icons with labels and retains the fallback for custom stages', () => {
        const approved = mount(UiStatusBadge, { props: { status: 'accepted', label: 'Accepted' } });
        expect(approved.text()).toBe('Accepted');
        expect(approved.attributes('data-tone')).toBe('success');
        expect(approved.get('svg').attributes('aria-hidden')).toBe('true');
        expect(approved.find('.ui-badge-dot').exists()).toBe(false);
        const custom = mount(UiStatusBadge, { props: { status: 'custom_stage', label: 'Custom stage' } });
        expect(custom.find('.ui-badge-dot').exists()).toBe(true);
    });
});
