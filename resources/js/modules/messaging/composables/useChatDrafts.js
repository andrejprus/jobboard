import { computed, reactive } from 'vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import { validationErrors } from '@/components/forms/validationErrors';
import { attachmentError, createMessageNonce, messageBodyLength, messageBodyLimit } from '../schemas/chatData';

const empty = () => ({
    body: '', files: [], error: '', errors: {}, fileError: '', state: 'idle', progress: null, attempt: null,
});
function identical(attempt, body, files) {
    return attempt?.body === body && attempt.files.length === files.length
        && attempt.files.every((file, index) => file === files[index]);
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

    function hasUnsent() {
        for (const { body, files } of drafts.values()) {
            if (body.trim() || files.length) return true;
        }
        return false;
    }

    function edit(current, changes, fields) {
        if (current.state === 'uploading') return;
        const errors = Object.fromEntries(Object.entries(current.errors).filter(([field]) => !fields.includes(field.split('.')[0])));
        const invalid = Object.keys(errors).length > 0;
        Object.assign(current, { error: invalid ? current.error : '', errors, state: invalid ? 'invalid' : 'idle', ...changes });
    }

    function body(value) {
        if (key.value) edit(find(key.value), { body: value }, ['body', 'content']);
    }

    function choose(files) {
        if (!key.value || !files.length) return;
        const current = find(key.value);
        if (current.state === 'uploading') return;
        const selected = [...current.files, ...files];
        const issue = attachmentError(selected, translate);
        if (issue) current.fileError = issue;
        else edit(current, { files: selected, fileError: '' }, ['attachments']);
    }

    function replaceImage(index, original, replacement) {
        if (!key.value || original === replacement) return;
        const current = find(key.value);
        if (current.state === 'uploading' || current.files[index] !== original) return;
        const files = [...current.files];
        files[index] = replacement;
        const issue = attachmentError(files, translate);
        if (issue) current.fileError = issue;
        else edit(current, { files, fileError: '' }, ['attachments']);
    }

    function remove(index) {
        if (!key.value) return;
        const current = find(key.value);
        edit(current, { files: current.files.filter((_, position) => position !== index), fileError: '' }, ['attachments']);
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
        if (current.state === 'invalid' || messageBodyLength(text) > messageBodyLimit) return;
        if (!text && current.files.length === 0) return;
        const issue = attachmentError(current.files, translate);
        if (issue) {
            current.fileError = issue;
            return;
        }
        const attempt = identical(current.attempt, text, current.files)
            ? current.attempt : { nonce: createMessageNonce(), body: text, files: [...current.files] };
        const controller = new AbortController();
        const activeRequest = { controller, current };
        pending = activeRequest;
        Object.assign(current, { state: 'uploading', attempt, error: '', errors: {}, progress: null });

        try {
            const message = await client.value.send(id, attempt, controller.signal, ({ total, loaded }) => {
                if (pending === activeRequest && total > 0) current.progress = Math.min(100, Math.round(100 * loaded / total));
            });
            if (pending !== activeRequest) return;
            if (!message?.id) {
                Object.assign(current, { state: 'failed', error: translate('messages.send.failed'), progress: null });
                return;
            }
            Object.assign(current, empty());
            confirmed(id, message);
        } catch (reason) {
            if (pending !== activeRequest) return;
            const errors = validationErrors(reason);
            Object.assign(current, {
                state: Object.keys(errors).length ? 'invalid' : 'failed',
                error: errorMessage(reason, translate('messages.send.failed')),
                errors,
                progress: null,
            });
        } finally {
            if (pending === activeRequest) pending = null;
        }
    }

    function acknowledge(message) {
        const current = drafts.get(key.value);
        if (!current?.attempt || !message.client_nonce || current.attempt.nonce !== message.client_nonce
            || !identical(current.attempt, current.body.trim(), current.files)) return;
        if (pending?.current === current) {
            pending.controller.abort();
            pending = null;
        }
        Object.assign(current, empty());
    }

    return { draft, hasUnsent, body, choose, replaceImage, remove, send, cancel, acknowledge };
}
