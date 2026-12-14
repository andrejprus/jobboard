import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { createPinia } from 'pinia';
import { flushPromises, mount } from '@vue/test-utils';
import { h, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import { useDraftGuard } from '@/composables/useDraftGuard';
import { useRevisionEditor } from '@/modules/admin/composables/useRevisionEditor';

const surface = () => document.querySelector('[role=alertdialog][open]');
const blocksUnload = () => !window.dispatchEvent(new Event('beforeunload', { cancelable: true }));
const global = () => ({ plugins: [createPinia()] });

describe('important decisions across workspaces', () => {
    it('does not drop the unload warning of a second unsaved form when the first becomes clean', async () => {
        const first = ref(true);
        const second = ref(true);
        const wrapper = mount({
            setup() {
                useDraftGuard(() => first.value, () => false);
                useDraftGuard(() => second.value, () => false);
                return () => null;
            },
        }, { global: global() });
        expect(blocksUnload()).toBe(true);
        first.value = false;
        await flushPromises();
        expect(blocksUnload()).toBe(true);
        wrapper.unmount();
        expect(blocksUnload()).toBe(false);
    });

    it('names the historical version, cancels cleanly and allows retry only against the original record', async () => {
        const record = ref('Application instructions');
        const error = ref('');
        let editor;
        const wrapper = mount({
            setup() {
                editor = useRevisionEditor({
                    dirty: () => false, busy: () => false, subject: () => record.value, error: () => error.value,
                    discardHint: 'admin.catalog.discardHint',
                });
                return () => h(UiConfirmDialog, editor.confirmation.value);
            },
        }, { attachTo: document.body, global: global() });
        const save = vi.fn(async () => { error.value = 'Connection interrupted'; });
        const first = editor.restore(17, save);
        await flushPromises();
        expect(surface().textContent).toContain('Version 17');
        expect(surface().textContent).toContain(record.value);
        surface().querySelector('[data-autofocus]').click();
        expect(await first).toBe(false);
        expect(save).not.toHaveBeenCalled();
        await flushPromises();
        const second = editor.restore(17, save);
        await flushPromises();
        surface().querySelector('footer button:last-child').click();
        await flushPromises();
        expect(surface().textContent).toContain(error.value);
        record.value = 'Another document';
        surface().querySelector('footer button:last-child').click();
        await flushPromises();
        expect(save).toHaveBeenCalledTimes(1);
        wrapper.unmount();
        expect(await second).toBe(false);
    });

    it('runs the Android Back script against a nested Reka confirmation, including a busy request', async () => {
        const java = readFileSync('android/app/src/main/java/dev/prus/jobboard/MainActivity.java', 'utf8');
        const script = java.match(/webView\.evaluateJavascript\("""([\s\S]*?)"""/u)[1];
        const back = () => runInNewContext(script, { document, Event: window.Event });
        const loading = ref(true);
        const confirm = ref(true);
        const editing = ref(true);
        const accepted = vi.fn();
        const wrapper = mount({
            setup: () => () => h(UiModal, { open: editing.value, title: 'Edit', onClose: () => { editing.value = false; } }, {
                default: () => h(UiConfirmDialog, {
                    open: confirm.value, title: 'Discard?', description: 'This will lose your changes.',
                    onConfirm: accepted, loading: loading.value, onCancel: () => { confirm.value = false; },
                }),
            }),
        }, { attachTo: document.body, global: global() });
        await flushPromises();
        expect(back()).toBe(true);
        await flushPromises();
        expect(surface()).not.toBeNull();
        loading.value = false;
        await flushPromises();
        expect(back()).toBe(true);
        await flushPromises();
        expect(surface()).toBeNull();
        expect(editing.value).toBe(true);
        expect(back()).toBe(true);
        await flushPromises();
        expect(editing.value).toBe(false);
        expect(back()).toBe(false);
        expect(accepted).not.toHaveBeenCalled();
        wrapper.unmount();
    });
});
