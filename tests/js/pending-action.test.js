import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import UiButton from '@/components/ui/UiButton.vue';
import { trackRequest } from '@/api/pendingAction';

function button(onClick) {
    return mount(UiButton, {
        props: { onClick, icon: 'save' },
        slots: { default: 'Save' },
        global: { plugins: [createPinia()] },
    });
}

describe('independent actions', () => {
    it('keeps the dialog trigger focusable while rejecting repeat clicks until the preview arrives', async () => {
        let finish;
        const preview = vi.fn(() => new Promise(resolve => { finish = resolve; }));
        const target = mount(UiButton, {
            attachTo: document.body,
            attrs: { 'aria-haspopup': 'dialog' },
            props: { onClick: preview, icon: 'view' },
            global: { plugins: [createPinia()] },
        });
        try {
            await target.trigger('click');
            expect(document.activeElement).toBe(target.element);
            expect(target.attributes('aria-haspopup')).toBe('dialog');
            expect(target.attributes('aria-disabled')).toBe('true');
            expect(target.element.disabled).toBe(false);
            await target.trigger('click');
            expect(preview).toHaveBeenCalledTimes(1);
            finish();
            await flushPromises();
            expect(target.attributes('aria-disabled')).toBeUndefined();
            await target.setProps({ disabled: true });
            expect(target.element.disabled).toBe(true);
        } finally {
            target.unmount();
        }
    });

    it('blocks a second activation immediately and releases only after all the writes finish', async () => {
        let finish, fail;
        const first = new Promise(resolve => { finish = resolve; });
        const last = new Promise((_, reject) => { fail = reject; });
        const save = vi.fn(() => {
            trackRequest(first);
            trackRequest(last);
        });
        const target = button(save);
        const other = button(vi.fn());
        target.element.click();
        target.element.click();
        expect(save).toHaveBeenCalledTimes(1);
        await flushPromises();
        expect(target.get('button').attributes('disabled')).toBeDefined();
        expect(target.attributes('aria-busy')).toBe('true');
        expect(target.find('.ui-spinner').exists()).toBe(true);
        expect(target.text()).toContain('Save');
        expect(other.attributes('disabled')).toBeUndefined();
        finish();
        await flushPromises();
        expect(target.attributes('disabled')).toBeDefined();
        fail(new Error('offline'));
        await flushPromises();
        expect(target.attributes('aria-busy')).toBeUndefined();
        await target.trigger('click');
        expect(save).toHaveBeenCalledTimes(2);
    });

    it('tracks an async listener before it issues a request and keeps synchronous toggles repeatable', async () => {
        let done;
        const delayed = vi.fn(() => new Promise(resolve => { done = resolve; }));
        const target = button(delayed);
        await target.trigger('click');
        await target.trigger('click');
        expect(delayed).toHaveBeenCalledTimes(1);
        done();
        await flushPromises();
        const toggle = vi.fn();
        await target.setProps({ onClick: toggle });
        await target.trigger('click');
        await target.trigger('click');
        expect(toggle).toHaveBeenCalledTimes(2);
    });
});
