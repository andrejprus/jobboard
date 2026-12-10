<script setup>
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import { computed, ref, watch, watchEffect } from 'vue';
import { fieldProps, useFormControl } from './formContext';
import FormError from './FormError.vue';
import FormClearButton from './FormClearButton.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    accept: { type: String, default: '' },
    multiple: Boolean,
    maxSize: Number,
    maxFiles: Number,
    clearLabel: String,
    dropzone: Boolean,
    picker: Boolean,
});
const model = defineModel({ type: [Object, Array], default: null });
const emit = defineEmits(['reject', 'pick']);
const control = useFormControl(props);
const { locked, readonly, required, id } = control;
const input = ref(null);
const error = ref('');
const dragging = ref(false);
const chosen = computed(() => Array.isArray(model.value) ? model.value : model.value ? [model.value] : []);
const acceptList = computed(() => props.accept.toLowerCase().split(',').map((item) => item.trim()).filter(Boolean));
const { text: uiText } = useLanguageStore();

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
    error.value = '';
}

function clearSelection() {
    clear();
    input.value?.focus();
}

function update(files) {
    if (locked.value) return;
    if (props.picker) {
        if (input.value) input.value.value = '';
        emit('pick', props.multiple ? files : (files[0] ?? null));
        return;
    }
    const invalidType = files.find((file) => !accepted(file));
    const tooLarge = props.maxSize != null ? files.find((file) => file.size > props.maxSize) : null;
    const message = invalidType ? uiText('components.files.wrongType', undefined, { name: invalidType.name })
        : tooLarge ? uiText('components.files.tooLarge', undefined, { name: tooLarge.name, limit: formatNumber(props.maxSize) })
            : props.maxFiles && files.length > props.maxFiles ? uiText('components.files.tooMany', undefined, { count: props.maxFiles }) : '';

    if (message) {
        clear();
        error.value = message;
        emit('reject', { message, files });
        return;
    }

    error.value = '';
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
    update(Array.from(event.dataTransfer.files));
}

</script>

<template>
    <div class="form-stack" :class="{ 'form-file-drop': dropzone }" :data-dragging="dragging || undefined"
        @dragover="drag" @dragleave="leave" @drop="drop">
        <p v-if="dropzone" :id="`${id}-drop-hint`" class="form-description">{{ uiText('components.files.dropHint') }}</p>
        <div class="form-input-layout">
            <input ref="input" v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: error ? `${id}-file-error` : undefined, describedBy: dropzone ? `${id}-drop-hint` : undefined }) }"
                type="file" :class="picker && $slots.trigger ? 'peer sr-only' : 'form-control form-file'" :disabled="locked"
                :required="!picker && required && !chosen.length && !readonly"
                :accept="accept" :multiple="multiple" @change="update(Array.from($event.target.files ?? []))">
            <slot v-if="picker" name="trigger" :id="id" />
            <FormClearButton v-if="chosen.length && !locked" :label="clearLabel ?? uiText('components.combobox.clear')" @click="clearSelection" />
        </div>
        <FormError v-if="error" :id="`${id}-file-error`" :messages="error" />
        <template v-if="chosen.length">
            <ul class="form-stack form-description" :aria-label="uiText('components.ui.selected-files')">
                <li v-for="(file, index) in chosen" :key="index"><slot name="file" :file="file">{{ file.name }}</slot></li>
            </ul>
        </template>
    </div>
</template>
