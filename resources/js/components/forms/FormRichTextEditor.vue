<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import { computed, nextTick, ref, useAttrs, watch, watchEffect } from 'vue';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import Link from '@tiptap/extension-link';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '../icons/UiIcon.vue';
import { fieldProps, useCompositeField, useFormControl } from './formContext';
import { inputRichText, richTextFromPlain, safeRichTextUrl, sanitizeRichText, sanitizeRichTextDocument } from './richTextContent';
import FormError from './FormError.vue';
import FormClearButton from './FormClearButton.vue';
import FormField from './FormField.vue';
import FormInput from './FormInput.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    format: { type: String, default: 'html', validator: (value) => ['html', 'json'].includes(value) },
    placeholder: String,
    toolbarLabel: String,
    requiredMessage: String,
    clearable: { type: Boolean, default: true },
});
const language = useLanguageStore();
const t = (key) => language.text(`editor.${key}`);
const model = defineModel({ type: [String, Object], default: '' });
const emit = defineEmits(['content-error']);
const attrs = useAttrs();
const control = useFormControl(props);
const { id, name, locked, disabled, loading, required, unavailable } = control;
const change = ref(0);
const showingLink = ref(false);
const linkInput = ref(null);
const linkButton = ref(null);
const linkValue = ref('');
const linkAttempted = ref(false);
const linkError = computed(() => linkAttempted.value && !safeRichTextUrl(linkValue.value) ? t('invalidUrl') : undefined);
const contentError = ref(false);
const requiredError = ref(false);

const originalContent = () => props.format === 'json'
    ? (sanitizeRichTextDocument(model.value) ?? richTextFromPlain(model.value))
    : inputRichText(model.value);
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
        model.value = serialize(instance);
        // Toolbar commands and undo can change the document without a browser input event.
        if (!instance.view.composing) instance.view.dom.dispatchEvent(new Event('input', { bubbles: true }));
    },
    onTransaction() {
        change.value += 1;
    },
});

const actions = [
    { labelKey: 'bold', icon: 'format-bold', active: 'bold', command: 'toggleBold' },
    { labelKey: 'italic', icon: 'format-italic', active: 'italic', command: 'toggleItalic' },
    { labelKey: 'heading2', icon: 'format-heading-2', active: 'heading', command: 'toggleHeading', options: { level: 2 } },
    { labelKey: 'heading3', icon: 'format-heading-3', active: 'heading', command: 'toggleHeading', options: { level: 3 } },
    { labelKey: 'bullets', icon: 'format-bullets', active: 'bulletList', command: 'toggleBulletList' },
    { labelKey: 'numbers', icon: 'format-numbers', active: 'orderedList', command: 'toggleOrderedList' },
    { labelKey: 'quote', icon: 'format-quote', active: 'blockquote', command: 'toggleBlockquote' },
    { labelKey: 'undo', icon: 'undo', command: 'undo' },
    { labelKey: 'redo', icon: 'redo', command: 'redo' },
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
watch([required, locked, empty], () => {
    if (!required.value || locked.value || !empty.value) requiredError.value = false;
});
const localError = computed(() => {
    if (disabled.value) return '';
    if (requiredError.value) return props.requiredMessage ?? t('required');
    return contentError.value ? t('invalid') : '';
});
const errorId = computed(() => localError.value ? `${id.value}-editor-error` : undefined);
const serialized = computed(() => props.format === 'json'
    ? JSON.stringify(typeof model.value === 'string' ? richTextFromPlain(model.value) : model.value)
    : model.value ?? '');
const { onFocus, onBlur } = useCompositeField(control, () => editor.value?.view.dom,
    () => empty.value ? '' : serialized.value, () => Boolean(localError.value));

watch([model, () => props.format], () => {
    const instance = editor.value;
    if (!instance || JSON.stringify(serialize(instance)) === JSON.stringify(model.value)) return;
    try {
        instance.commands.setContent(originalContent(), { emitUpdate: false, errorOnInvalidContent: true });
        contentError.value = false;
    } catch (reason) {
        contentError.value = true;
        emit('content-error', reason);
    }
});

watchEffect(() => {
    const instance = editor.value;
    if (!instance) return;
    if (instance.isEditable !== !locked.value) instance.setEditable(!locked.value, false);
    const field = control.attributes(attrs, {
        errorId: errorId.value, labelId: control.labelId?.value, describedBy: props.placeholder ? `${id.value}-placeholder` : undefined,
    });
    const references = {
        'aria-errormessage': field['aria-errormessage'],
        'aria-describedby': field['aria-describedby'],
        'aria-labelledby': field['aria-labelledby'],
        'aria-label': attrs['aria-label'],
        'data-validation-field': field.name,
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

function clear() {
    if (!locked.value) editor.value?.chain().focus().clearContent(true).run();
}

async function beginLink() {
    if (locked.value || !editor.value) return;
    linkAttempted.value = false;
    linkValue.value = editor.value.getAttributes('link').href ?? '';
    showingLink.value = true;
    await nextTick();
    linkInput.value?.focus();
}

function saveLink() {
    if (locked.value || !editor.value) return;
    const href = safeRichTextUrl(linkValue.value);
    if (!href) {
        linkAttempted.value = true;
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

function cancelLink() {
    showingLink.value = false;
    linkButton.value?.focus();
}

function validateRequired() {
    requiredError.value = true;
    editor.value?.commands.focus();
}

defineExpose({ editor, focus: () => editor.value?.commands.focus() });
</script>

<template>
    <div class="form-stack">
        <div class="form-actions" role="group" :aria-label="toolbarLabel ?? t('toolbar')">
            <slot name="toolbar" :editor="editor" :disabled="locked">
                <UiButton unstyled v-for="action in actionState" :key="action.labelKey" type="button" class="form-action"
                    :aria-pressed="action.pressed" :disabled="locked || !action.enabled"
                    @mousedown.prevent @click="apply(action)">
                    <UiIcon :name="action.icon" />
                    <span class="min-w-0">{{ t(action.labelKey) }}</span>
                </UiButton>
                <UiButton unstyled :ref="el => { linkButton = el && '$el' in el ? el.$el : null }" type="button" class="form-action" :disabled="locked || !editor" :aria-expanded="showingLink"
                    :aria-controls="showingLink ? `${id}-link` : undefined" @mousedown.prevent @click="beginLink">
                    <UiIcon name="link" />
                    <span class="min-w-0">{{ linkActive ? t('editLink') : t('addLink') }}</span>
                </UiButton>
            </slot>
            <FormClearButton v-if="clearable && !locked && !empty" class="ms-auto" @click="clear" />
        </div>

        <div v-if="showingLink" :id="`${id}-link`" class="form-stack" @keydown.esc.stop.prevent="cancelLink">
            <FormField icon="link" :id="`${id}-link-url`" name="" :label="t('address')" :local-error="linkError">
                <FormInput ref="linkInput" v-model="linkValue" type="url" :disabled="locked" @keydown.enter.prevent="saveLink" />
            </FormField>
            <div class="form-actions">
                <UiButton type="button" class="form-action form-action-primary" :disabled="locked" @click="saveLink"><UiIcon name="confirm" size="inline" /> {{ t('apply') }}</UiButton>
                <UiButton icon="delete" unstyled v-if="linkActive" type="button" class="form-action" :disabled="locked" @click="removeLink">{{ t('remove') }}</UiButton>
                <UiButton unstyled type="button" class="form-action" @click="cancelLink"><UiIcon name="close" size="inline" /> {{ t('cancel') }}</UiButton>
            </div>
        </div>

        <div class="relative">
            <UiIcon v-if="!control.labelId?.value" :name="icon ?? 'document'" class="text-muted" decorative />
            <span v-if="placeholder" :id="`${id}-placeholder`" :class="empty ? 'pointer-events-none absolute start-3 top-2 form-hint' : 'form-visually-hidden'">{{ placeholder }}</span>
            <EditorContent :editor="editor" @focusin="onFocus" @focusout="onBlur" />
        </div>

        <input v-if="name && !unavailable" type="hidden" :name="name" :value="serialized">
        <input v-if="required && !locked" type="text" class="form-visually-hidden" tabindex="-1" aria-hidden="true"
            autocomplete="off" :value="text.trim()" required @focus="editor?.commands.focus()" @invalid.prevent="validateRequired">
        <FormError v-if="localError" :id="errorId" :messages="localError" />
    </div>
</template>
