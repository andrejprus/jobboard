<script setup>
import { computed, nextTick, ref, useAttrs, watch, watchEffect } from 'vue';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import Link from '@tiptap/extension-link';
import { descriptionIds, fieldProps, useFormControl } from './formContext';
import { inputRichText, safeRichTextUrl, sanitizeRichText, sanitizeRichTextDocument } from './richTextContent';
import FormError from './FormError.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    format: { type: String, default: 'html', validator: (value) => ['html', 'json'].includes(value) },
    placeholder: String,
    toolbarLabel: { type: String, default: 'Text formatting' },
    requiredMessage: { type: String, default: 'Enter a description.' },
});
const model = defineModel({ default: '' });
const emit = defineEmits(['content-error']);
const attrs = useAttrs();
const control = useFormControl(props);
const { id, name, locked, disabled, loading, required, unavailable } = control;
const change = ref(0);
const showingLink = ref(false);
const linkInput = ref(null);
const linkValue = ref('');
const linkError = ref('');
const contentError = ref('');
const requiredError = ref('');

const originalContent = () => props.format === 'json' && model.value && typeof model.value === 'object'
    ? (sanitizeRichTextDocument(model.value) ?? '') : inputRichText(model.value);
const serialize = (instance) => props.format === 'json'
    ? instance.getJSON() : (instance.isEmpty ? '' : sanitizeRichText(instance.getHTML()));

const editor = useEditor({
    content: originalContent(),
    editable: !locked.value,
    extensions: [
        StarterKit.configure({
            code: false,
            codeBlock: false,
            horizontalRule: false,
            heading: { levels: [2, 3] },
            link: false,
            strike: false,
            underline: false,
        }),
        Link.configure({
            openOnClick: false,
            autolink: false,
            linkOnPaste: false,
            isAllowedUri: (value) => Boolean(safeRichTextUrl(value)),
            HTMLAttributes: { target: '_blank', rel: 'noopener noreferrer' },
        }),
    ],
    editorProps: { transformPastedHTML: sanitizeRichText },
    onUpdate({ editor: instance }) {
        const value = serialize(instance);
        model.value = value;
        if (!instance.isEmpty) requiredError.value = '';
    },
    onTransaction() {
        change.value += 1;
    },
});

const actions = [
    { label: 'Bold', active: 'bold', command: 'toggleBold' },
    { label: 'Italic', active: 'italic', command: 'toggleItalic' },
    { label: 'Heading 2', active: 'heading', command: 'toggleHeading', options: { level: 2 } },
    { label: 'Heading 3', active: 'heading', command: 'toggleHeading', options: { level: 3 } },
    { label: 'Bulleted list', active: 'bulletList', command: 'toggleBulletList' },
    { label: 'Numbered list', active: 'orderedList', command: 'toggleOrderedList' },
    { label: 'Quote', active: 'blockquote', command: 'toggleBlockquote' },
    { label: 'Undo', command: 'undo' },
    { label: 'Redo', command: 'redo' },
];
const empty = computed(() => {
    void change.value;
    return !editor.value || editor.value.isEmpty || !editor.value.getText().trim();
});
const text = computed(() => {
    void change.value;
    return editor.value?.getText() ?? '';
});
const linkActive = computed(() => {
    void change.value;
    return editor.value?.isActive('link') ?? false;
});
const actionState = computed(() => {
    void change.value;
    return actions.map((action) => ({
        ...action,
        pressed: action.active ? editor.value?.isActive(action.active, action.options) ?? false : undefined,
        enabled: Boolean(editor.value?.can()[action.command](action.options)),
    }));
});
const localError = computed(() => requiredError.value || contentError.value);
const errorId = computed(() => localError.value ? `${id.value}-editor-error` : undefined);
const serialized = computed(() => props.format === 'json' ? JSON.stringify(model.value ?? '') : model.value ?? '');

watch([model, () => props.format], () => {
    const instance = editor.value;
    if (!instance || JSON.stringify(serialize(instance)) === JSON.stringify(model.value)) return;
    try {
        instance.commands.setContent(originalContent(), { emitUpdate: false, errorOnInvalidContent: true });
        contentError.value = '';
        if (!instance.isEmpty) requiredError.value = '';
    } catch (reason) {
        contentError.value = 'This text could not be opened.';
        emit('content-error', reason);
    }
});

watchEffect(() => {
    const instance = editor.value;
    if (!instance) return;
    if (instance.isEditable !== !locked.value) instance.setEditable(!locked.value, false);
    const field = control.attributes(attrs, { errorId: errorId.value, labelId: control.labelId?.value });
    const references = {
        'aria-errormessage': field['aria-errormessage'],
        'aria-describedby': descriptionIds(field['aria-describedby'], props.placeholder ? `${id.value}-placeholder` : null),
        'aria-labelledby': field['aria-labelledby'],
        'aria-label': attrs['aria-label'],
    };
    instance.setOptions({
        editorProps: {
            transformPastedHTML: sanitizeRichText,
            attributes: {
                id: id.value,
                class: 'form-editor',
                role: 'textbox',
                'aria-multiline': 'true',
                'aria-required': String(required.value),
                'aria-readonly': String(control.readonly.value),
                'aria-busy': String(loading.value),
                'aria-disabled': String(unavailable.value),
                'aria-invalid': String(field['aria-invalid'] ?? false),
                ...Object.fromEntries(Object.entries(references).filter(([, value]) => value)),
                tabindex: unavailable.value ? '-1' : '0',
            },
        },
    });
});

function apply(action) {
    if (!locked.value) editor.value?.chain().focus()[action.command](action.options).run();
}

async function beginLink() {
    if (locked.value || !editor.value) return;
    linkError.value = '';
    linkValue.value = editor.value.getAttributes('link').href ?? '';
    showingLink.value = true;
    await nextTick();
    linkInput.value?.focus();
}

function saveLink() {
    if (locked.value || !editor.value) return;
    const href = safeRichTextUrl(linkValue.value);
    if (!href) {
        linkError.value = 'Enter a valid HTTP or HTTPS address.';
        return;
    }
    const chain = editor.value.chain().focus().extendMarkRange('link');
    if (editor.value.state.selection.empty && !editor.value.isActive('link')) {
        chain.insertContent({ type: 'text', text: href, marks: [{ type: 'link', attrs: { href } }] }).run();
    } else {
        chain.setLink({ href }).run();
    }
    showingLink.value = false;
}

function removeLink() {
    if (locked.value) return;
    editor.value?.chain().focus().extendMarkRange('link').unsetLink().run();
    showingLink.value = false;
}

function validateRequired() {
    requiredError.value = props.requiredMessage;
    editor.value?.commands.focus();
}

defineExpose({ editor, focus: () => editor.value?.commands.focus() });
</script>

<template>
    <div class="form-stack">
        <div class="form-actions" role="group" :aria-label="toolbarLabel">
            <slot name="toolbar" :editor="editor" :disabled="locked">
                <button v-for="action in actionState" :key="action.label" type="button" class="form-action"
                    :aria-pressed="action.pressed" :disabled="locked || !action.enabled"
                    @mousedown.prevent @click="apply(action)">{{ action.label }}</button>
                <button type="button" class="form-action" :disabled="locked || !editor" :aria-expanded="showingLink"
                    :aria-controls="showingLink ? `${id}-link` : undefined" @mousedown.prevent @click="beginLink">
                    {{ linkActive ? 'Edit link' : 'Add link' }}
                </button>
            </slot>
        </div>

        <div v-if="showingLink" :id="`${id}-link`" class="form-stack" @keydown.esc.stop="showingLink = false">
            <div class="form-input-layout">
                <label :for="`${id}-link-url`" class="form-label">Link address</label>
                <input :id="`${id}-link-url`" ref="linkInput" v-model="linkValue" type="url" class="form-control"
                    :disabled="locked" :aria-invalid="linkError ? 'true' : undefined"
                    :aria-describedby="linkError ? `${id}-link-error` : undefined" @keydown.enter.prevent="saveLink">
                <button type="button" class="form-action form-action-primary" :disabled="locked" @click="saveLink">Apply link</button>
                <button v-if="linkActive" type="button" class="form-action" :disabled="locked" @click="removeLink">Remove link</button>
                <button type="button" class="form-action" @click="showingLink = false">Cancel</button>
            </div>
            <FormError v-if="linkError" :id="`${id}-link-error`" :messages="linkError" />
        </div>

        <div class="relative">
            <span v-if="placeholder" :id="`${id}-placeholder`" :class="empty ? 'pointer-events-none absolute start-3 top-2 form-hint' : 'form-visually-hidden'">{{ placeholder }}</span>
            <EditorContent :editor="editor" />
        </div>

        <input v-if="name && !unavailable" type="hidden" :name="name" :value="serialized">
        <input v-if="required && !locked" type="text" class="form-visually-hidden" tabindex="-1" aria-hidden="true"
            autocomplete="off" :value="text.trim()" required @focus="editor?.commands.focus()" @invalid.prevent="validateRequired">
        <FormError v-if="localError && !disabled" :id="errorId" :messages="localError" />
    </div>
</template>
