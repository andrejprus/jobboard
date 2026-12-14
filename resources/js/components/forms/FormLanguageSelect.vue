<script setup>
import { computed, ref, watch } from 'vue';
import { errorMessage } from '@/localization/apiErrors';
import { fieldProps, useFormControl } from './formContext';
import { fetchReferenceOptions } from './formCatalog';
import { useReferenceName } from './referenceNames';
import FormSelect from './FormSelect.vue';
import FormError from './FormError.vue';
import { useLanguageStore } from '@/stores/language';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    options: Array,
    locale: String,
    valueKey: { type: String, default: 'code' },
    placeholder: String,
    allowLegacy: { type: Boolean, default: true },
});
const language = useLanguageStore();
const model = defineModel();
const control = useFormControl(props);
const { id, loading } = control;
const choices = ref([]);
const pending = ref(false);
defineExpose({ optionsLoading: pending });
const error = ref('');
const revision = ref(0);
const locale = computed(() => props.locale || language.current);
const languageName = useReferenceName('language', locale);
const optionsWithSelection = computed(() => {
    const options = props.options ?? choices.value;
    const value = model.value;
    if (props.options || !props.allowLegacy || value == null || value === ''
        || options.some((option) => String(option.value) === String(value))) {
        return options;
    }

    return [...options, { value, label: languageName(value), disabled: true }];
});

watch(() => [props.options, locale.value, props.valueKey, revision.value], async (_, __, onCleanup) => {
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
            locale: locale.value, valueKey: props.valueKey, signal: controller.signal,
        });
        if (!controller.signal.aborted) choices.value = options;
    } catch (reason) {
        if (!controller.signal.aborted) error.value = errorMessage(reason, language.text('components.languages.loadError'));
    } finally {
        if (!controller.signal.aborted) pending.value = false;
    }
}, { immediate: true });
</script>

<template>
    <div class="form-stack">
        <FormSelect v-model="model" flag-kind="language" v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: error ? `${id}-language-error` : undefined }) }"
            :options="optionsWithSelection" :loading="loading" :options-loading="pending" :options-failed="Boolean(error)" @retry="revision++" :placeholder="placeholder ?? language.text('common.selectLanguage')">
            <template v-if="$slots.options" #options><slot name="options" /></template>
        </FormSelect>
        <FormError v-if="error" :id="`${id}-language-error`" :messages="error" />
    </div>
</template>
