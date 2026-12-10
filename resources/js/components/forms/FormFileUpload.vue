<script setup>
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import { computed, ref, watch, watchEffect } from 'vue';
import { fieldProps, useFormControl } from './formContext';
import FormError from './FormError.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    accept: { type: String, default: '' },
    multiple: Boolean,
    maxSize: Number,
    maxFiles: Number,
    clearLabel: String,
});
const model = defineModel({ default: null });
const emit = defineEmits(['reject']);
const control = useFormControl(props);
const { locked, readonly, required, id } = control;
const input = ref(null);
const error = ref('');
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

function update(event) {
    if (locked.value) return;
    const files = Array.from(event.target.files ?? []);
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

</script>

<template>
    <div class="form-stack">
        <input ref="input" v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: error ? `${id}-file-error` : undefined }) }"
            type="file" class="form-control form-file" :disabled="locked" :required="required && !chosen.length && !readonly"
            :accept="accept" :multiple="multiple" @change="update">
        <FormError v-if="error" :id="`${id}-file-error`" :messages="error" />
        <template v-if="chosen.length">
            <ul class="form-stack form-description" :aria-label="uiText('components.ui.selected-files')">
                <li v-for="(file, index) in chosen" :key="index"><slot name="file" :file="file">{{ file.name }}</slot></li>
            </ul>
            <button v-if="!locked" type="button" class="form-action justify-self-start" @click="clear">{{ clearLabel ?? uiText('components.combobox.clear') }}</button>
        </template>
    </div>
</template>
