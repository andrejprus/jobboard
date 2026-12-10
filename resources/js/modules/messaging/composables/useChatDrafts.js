import { computed, reactive } from 'vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import { validationErrors } from '@/components/forms/validationErrors';
import { attachmentError } from '../schemas/chatData';

const empty = () => ({
    body: '', files: [], error: '', errors: {}, fileError: '', state: 'idle', progress: null, attempt: null,
});
function identical(attempt, body, files) {
    return attempt?.body === body && attempt.files.length === files.length
        && attempt.files.every((file, index) => file === files[index]);
}
function nonce() {
    if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID();
    const bytes = globalThis.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}

export function useChatDrafts(key, client, activeId, canSend, confirmed) {
    const { text: translate } = useLanguageStore();
    const drafts = reactive(new Map());
    const placeholder = empty();
    let pending = null;

    function find(key) {
        if (!drafts.has(key)) drafts.set(key, empty());
        return drafts.get(key);
    }
    const draft = computed(() => key.value ? (drafts.get(key.value) ?? placeholder) : placeholder);

    function edit(current, changes) {
        if (current.state === 'uploading') return;
        Object.assign(current, { error: '', errors: {}, state: 'idle', ...changes });
    }

    function body(value) {
        if (key.value) edit(find(key.value), { body: value });
    }

    function choose(files) {
        if (!key.value || !files.length) return;
        const current = find(key.value);
        if (current.state === 'uploading') return;
        const selected = [...current.files, ...files];
        const issue = attachmentError(selected, translate);
        if (issue) current.fileError = issue;
        else edit(current, { files: selected, fileError: '' });
    }

    function remove(index) {
        if (!key.value) return;
        const current = find(key.value);
        edit(current, { files: current.files.filter((_, position) => position !== index), fileError: '' });
    }

    function cancel() {
        if (!pending) return;
        const { controller, current } = pending;
        pending = null;
        controller.abort();
        current.state = 'cancelled';
        current.error = translate('messages.send.interrupted');
        current.progress = null;
    }

    async function send() {
        if (!key.value || !activeId.value || pending || !canSend.value) return;
        const keyAtStart = key.value;
        const id = activeId.value;
        const current = find(keyAtStart);
        const text = current.body.trim();
        if (!text && current.files.length === 0) return;
        const issue = attachmentError(current.files, translate);
        if (issue) {
            current.fileError = issue;
            return;
        }
        const attempt = identical(current.attempt, text, current.files)
            ? current.attempt : { nonce: nonce(), body: text, files: [...current.files] };
        const controller = new AbortController();
        const activeRequest = { controller, current };
        pending = activeRequest;
        Object.assign(current, { state: 'uploading', attempt, error: '', errors: {}, progress: null });

        try {
            const message = await client.value.send(id, attempt, controller.signal, ({ total, loaded }) => {
                if (pending === activeRequest && total > 0) current.progress = Math.min(100, Math.round(100 * loaded / total));
            });
            if (pending !== activeRequest) return;
            if (!message?.id) throw new Error('The server did not confirm delivery.');
            Object.assign(current, empty());
            confirmed(id, message);
        } catch (reason) {
            if (pending !== activeRequest) return;
            Object.assign(current, { state: 'failed', error: errorMessage(reason, translate('messages.send.failed')), errors: validationErrors(reason), progress: null });
        } finally {
            if (pending === activeRequest) pending = null;
        }
    }

    function acknowledge(message) {
        const current = drafts.get(key.value);
        if (!current?.attempt || !message.client_nonce || current.attempt.nonce !== message.client_nonce
            || !identical(current.attempt, current.body.trim(), current.files) || current.state === 'uploading') return;
        Object.assign(current, empty());
    }

    return { draft, body, choose, remove, send, cancel, acknowledge };
}
