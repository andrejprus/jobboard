import { describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { h, ref } from 'vue';
import { AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogRoot } from 'reka-ui';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useConfirmation } from '@/composables/useConfirmation';

const prompt = () => ({ title: 'Remove item?', description: 'It will be deleted permanently.', confirmLabel: 'Remove' });
const surface = () => document.querySelector('dialog[open][role=alertdialog]');
const buttons = () => surface().querySelectorAll('footer button');

function setup() {
    let owner;
    const wrapper = mount({
        setup() {
            owner = useConfirmation();
            return () => h(UiConfirmDialog, owner.confirmation.value);
        },
    }, { attachTo: document.body, global: { plugins: [createPinia()] } });
    return { wrapper, ...owner };
}

describe('controlled alert decisions', () => {
    it('uses the Reka primitives, describes the decision, updates copy and accepts only explicit consent', async () => {
        const { wrapper, ask } = setup();
        const title = ref('Remove item?');
        const result = ask(() => ({ ...prompt(), title: title.value }));
        await flushPromises();
        for (const primitive of [AlertDialogRoot, AlertDialogContent, AlertDialogCancel, AlertDialogAction]) {
            expect(wrapper.findComponent(primitive).exists()).toBe(true);
        }
        const dialog = surface();
        const [cancel] = buttons();
        expect(document.activeElement).toBe(cancel);
        expect(dialog.getAttribute('aria-modal')).toBe('true');
        expect(document.getElementById(dialog.getAttribute('aria-describedby')).textContent).toBe(prompt().description);
        title.value = 'Pašalinti įrašą?';
        await flushPromises();
        expect(document.getElementById(dialog.getAttribute('aria-labelledby')).textContent).toBe(title.value);
        dialog.click();
        await flushPromises();
        expect(surface()).toBe(dialog);
        cancel.click();
        await expect(result).resolves.toBe(false);
        await flushPromises();
        expect(surface()).toBeNull();
        const accepted = ask(prompt);
        await flushPromises();
        buttons()[1].click();
        await expect(accepted).resolves.toBe(true);
    });

    it('ignores double activation and Escape during a write, keeps the error in the dialog and retries explicitly', async () => {
        const { runConfirmed, ask } = setup();
        let reply;
        const commit = vi.fn().mockImplementationOnce(() => new Promise(resolve => { reply = resolve; })).mockResolvedValueOnce(true);
        const decision = runConfirmed(prompt, commit);
        await flushPromises();
        expect(commit).not.toHaveBeenCalled();
        await expect(ask(prompt)).resolves.toBe(false);
        const [cancel, action] = buttons();
        action.click();
        action.click();
        await flushPromises();
        expect(commit).toHaveBeenCalledTimes(1);
        expect(surface().getAttribute('aria-busy')).toBe('true');
        expect(action.disabled && cancel.disabled).toBe(true);
        surface().dispatchEvent(new Event('cancel', { cancelable: true }));
        await flushPromises();
        reply('Unable to remove this item.');
        await flushPromises();
        expect(surface().querySelector('[role=alert]').textContent).toContain('Unable to remove this item.');
        expect(cancel.disabled || action.disabled).toBe(false);
        action.click();
        await expect(decision).resolves.toBe(true);
        await flushPromises();
        expect(commit).toHaveBeenCalledTimes(2);
        expect(surface()).toBeNull();
    });

    it('moves to a neighbouring record when the initiating row disappears', async () => {
        const rows = ref([1, 2]);
        const editor = mount({
            setup() {
                const { runConfirmed, confirmation } = useConfirmation();
                const remove = id => { void runConfirmed(prompt, () => { rows.value = rows.value.filter(value => value !== id); }); };
                return () => [
                    h('ul', rows.value.map(id => h('li', { key: id }, h('button', { onClick: () => remove(id) }, String(id))))),
                    h(UiConfirmDialog, confirmation.value),
                ];
            },
        }, { attachTo: document.body, global: { plugins: [createPinia()] } });
        const [first, second] = editor.findAll('li button');
        first.element.focus();
        await first.trigger('click');
        await flushPromises();
        expect(document.activeElement).toBe(buttons()[0]);
        buttons()[1].click();
        await flushPromises();
        expect(first.element.isConnected).toBe(false);
        expect(document.activeElement).toBe(second.element);
    });

    it('does not execute a cancelled operation, and settles unanswered requests on dispose', async () => {
        const { wrapper, runConfirmed, ask } = setup();
        const write = vi.fn();
        const result = runConfirmed(prompt, write);
        await flushPromises();
        surface().dispatchEvent(new Event('cancel', { cancelable: true }));
        await expect(result).resolves.toBe(false);
        expect(write).not.toHaveBeenCalled();
        const pending = ask(prompt);
        wrapper.unmount();
        await expect(pending).resolves.toBe(false);
    });

    it('retains explicit validation and the server reason on rejected requests', async () => {
        const { runConfirmed } = setup();
        const disabled = ref(true);
        const write = vi.fn().mockRejectedValue({ response: { data: { message: 'No longer available' } } });
        const result = runConfirmed(() => ({ ...prompt(), disabled: disabled.value }), write);
        await flushPromises();
        buttons()[1].click();
        expect(write).not.toHaveBeenCalled();
        disabled.value = false;
        await flushPromises();
        buttons()[1].click();
        await flushPromises();
        expect(surface().querySelector('[role=alert]').textContent).toContain('No longer available');
        buttons()[0].click();
        await expect(result).resolves.toBe(false);
    });
});
