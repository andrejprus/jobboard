<script setup>
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import { computed, ref, watch, watchEffect } from 'vue';
import { fieldProps, useCompositeField, useFormControl } from './formContext';
import FormError from './FormError.vue';
import FormClearButton from './FormClearButton.vue';
import InputActionButton from './lazyInputActionButton';
import InputGroup from './InputGroup.vue';
import FileIcon from '@/components/data-display/FileIcon.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    accept: { type: String, default: '' },
    multiple: Boolean,
    maxSize: Number,
    clearable: { type: Boolean, default: true },
    clearLabel: String,
    dropzone: Boolean,
    picker: Boolean,
});
const model = defineModel({ type: [Object, Array], default: null });
const emit = defineEmits(['reject', 'pick']);
const control = useFormControl(props);
const { locked, readonly, required, id } = control;
const input = ref(null);
const rejection = ref(null);
const dragging = ref(false);
const chosen = computed(() => Array.isArray(model.value) ? model.value : model.value ? [model.value] : []);
const acceptList = computed(() => props.accept.toLowerCase().split(',').map((item) => item.trim()).filter(Boolean));
const { text: uiText } = useLanguageStore();
const error = computed(() => {
    if (!rejection.value) return '';
    const { key, values } = rejection.value;
    return uiText(key, undefined, key === 'components.files.tooLarge' ? { ...values, limit: formatNumber(props.maxSize) } : values);
});
const { onFocus, onBlur } = useCompositeField(control, () => input.value,
    () => chosen.value.map((file) => [file.name, file.type, file.size, file.lastModified]), () => Boolean(error.value));
const canReplaceFiles = typeof DataTransfer === 'function';

function displaySize(bytes) {
    if (!Number.isFinite(bytes) || bytes < 0) return '';
    const [divisor, unit] = bytes >= 1024 ** 2 ? [1024 ** 2, 'megabyte'] : bytes >= 1024 ? [1024, 'kilobyte'] : [1, 'byte'];
    return formatNumber(bytes / divisor, { style: 'unit', unit, maximumFractionDigits: 1 });
}

watch(chosen, (files) => {
    if (!files.length && input.value) input.value.value = '';
});

watchEffect(() => {
    input.value?.setCustomValidity(error.value);
});

function accepted(file) {
    const name = file.name.toLowerCase();
    const type = file.type.toLowerCase();
    return !acceptList.value.length || acceptList.value.some((rule) => {
        if (rule.startsWith('.')) return name.endsWith(rule);
        if (rule.endsWith('/*')) return type.startsWith(rule.slice(0, -1));
        return type === rule;
    });
}

function clear() {
    if (input.value) input.value.value = '';
    model.value = props.multiple ? [] : null;
    rejection.value = null;
}

function clearSelection() {
    clear();
    input.value?.focus();
}

function reflectFiles(files) {
    if (!input.value) return;
    if (!files.length) { input.value.value = ''; return; }
    if (!canReplaceFiles) return;
    const selection = new DataTransfer();
    files.forEach((file) => selection.items.add(file));
    input.value.files = selection.files;
}

function removeFile(index) {
    if (locked.value) return;
    const remaining = chosen.value.filter((_, position) => position !== index);
    reflectFiles(remaining);
    model.value = remaining;
    rejection.value = null;
    input.value?.focus();
}

function replaceFile() {
    if (!locked.value) input.value?.click();
}

defineExpose({ showSelection: reflectFiles });

function update(files, fromDrop = false) {
    if (locked.value) return;
    if (props.picker) {
        if (input.value) input.value.value = '';
        emit('pick', props.multiple ? files : (files[0] ?? null));
        return;
    }
    const invalidType = files.find((file) => !accepted(file));
    const tooLarge = props.maxSize != null ? files.find((file) => file.size > props.maxSize) : null;
    const issue = invalidType ? { key: 'components.files.wrongType', values: { name: invalidType.name } }
        : tooLarge ? { key: 'components.files.tooLarge', values: { name: tooLarge.name } } : null;

    if (issue) {
        clear();
        rejection.value = issue;
        emit('reject', { message: error.value, files });
        return;
    }

    rejection.value = null;
    if (fromDrop) reflectFiles(props.multiple ? files : files.slice(0, 1));
    model.value = props.multiple ? files : (files[0] ?? null);
}

function drag(event) {
    if (!props.dropzone || !event.dataTransfer?.types.includes('Files')) return;
    event.preventDefault();
    event.dataTransfer.dropEffect = locked.value ? 'none' : 'copy';
    dragging.value = !locked.value;
}

function leave(event) {
    if (!event.currentTarget.contains(event.relatedTarget)) dragging.value = false;
}

function drop(event) {
    if (!props.dropzone || !event.dataTransfer?.files.length) return;
    event.preventDefault();
    dragging.value = false;
    if (locked.value) return;
    if (input.value) input.value.value = '';
    update(Array.from(event.dataTransfer.files), true);
}

</script>

<template>
    <div class="form-stack" :class="{ 'form-file-drop': dropzone }" :data-dragging="dragging || undefined"
        @dragover="drag" @dragleave="leave" @drop="drop">
        <p v-if="dropzone" :id="`${id}-drop-hint`" class="form-description">{{ uiText('components.files.dropHint') }}</p>
        <InputGroup :icon="picker ? undefined : icon ?? 'attachment'">
            <input ref="input" v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: error ? `${id}-file-error` : undefined, describedBy: dropzone ? `${id}-drop-hint` : undefined }) }"
                type="file" :class="picker && $slots.trigger ? 'peer sr-only' : 'form-control form-file'" :disabled="locked"
                :required="!picker && required && !chosen.length && !readonly"
                :accept="accept" :multiple="multiple" @focus="onFocus" @blur="onBlur" @change="update(Array.from($event.target.files ?? []))">
            <slot v-if="picker" name="trigger" :id="id" />
            <template #actions>
                <FormClearButton v-if="clearable && chosen.length && !locked" :label="clearLabel ?? uiText('components.inputActions.clearFile')" @click="clearSelection" />
                <InputActionButton v-if="!picker && chosen.length && !locked" action="replace" @click="replaceFile" />
                <slot name="actions" :locked="locked" />
            </template>
        </InputGroup>
        <FormError v-if="error" :id="`${id}-file-error`" :messages="error" data-control-error />
        <template v-if="chosen.length">
            <ul class="form-stack form-description" :aria-label="uiText('components.ui.selected-files')">
                <li v-for="(file, index) in chosen" :key="index" class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <slot name="file" :file="file">
                            <span class="ui-row min-w-0">
                                <FileIcon :mime="file.type" :filename="file.name" />
                                <span class="min-w-0 wrap-anywhere">{{ file.name }}</span>
                                <span v-if="displaySize(file.size)" class="shrink-0 text-muted">{{ displaySize(file.size) }}</span>
                            </span>
                        </slot>
                    </div>
                    <InputActionButton v-if="multiple && chosen.length > 1 && clearable && !locked && canReplaceFiles"
                        action="remove" :label="uiText('common.actions.removeNamed', undefined, { name: file.name })" @click="removeFile(index)" />
                </li>
            </ul>
        </template>
    </div>
</template>
