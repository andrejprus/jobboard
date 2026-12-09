<script setup>
import { ref, watch } from 'vue';
import { errorMessage } from '@/services/api';
import { fieldProps, useFormControl } from './formContext';
import { fetchReferenceOptions } from './formCatalog';
import FormSelect from './FormSelect.vue';
import FormError from './FormError.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    options: Array,
    locale: String,
    valueKey: { type: String, default: 'code' },
    placeholder: { type: String, default: 'Select language' },
});
const model = defineModel();
const control = useFormControl(props);
const { id, loading } = control;
const choices = ref([]);
const pending = ref(false);
const error = ref('');

watch(() => [props.options, props.locale, props.valueKey], async (_, __, onCleanup) => {
    error.value = '';
    if (props.options) {
        choices.value = [];
        pending.value = false;
        return;
    }
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    pending.value = true;
    try {
        const options = await fetchReferenceOptions('languages', {
            locale: props.locale, valueKey: props.valueKey, signal: controller.signal,
        });
        if (!controller.signal.aborted) choices.value = options;
    } catch (reason) {
        if (!controller.signal.aborted) error.value = errorMessage(reason, 'Languages could not be loaded.');
    } finally {
        if (!controller.signal.aborted) pending.value = false;
    }
}, { immediate: true });
</script>

<template>
    <div class="form-stack">
        <FormSelect v-model="model" v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: error ? `${id}-language-error` : undefined }) }"
            :options="options ?? choices" :loading="loading || pending" :placeholder="placeholder">
            <template v-if="$slots.options" #options><slot name="options" /></template>
        </FormSelect>
        <FormError v-if="error" :id="`${id}-language-error`" :messages="error" />
    </div>
</template>
