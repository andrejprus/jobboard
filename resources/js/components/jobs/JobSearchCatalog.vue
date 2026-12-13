<script setup lang="ts">
import { computed, watchEffect } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import { JobWorkMode } from '@/generated/enums';
import { onSiteWorkFormatCode } from '@/modules/jobs/utils/jobPresentation';
import { useLanguageStore } from '@/stores/language';

const employment = defineModel<string | number>('employment', { default: '' });
const mode = defineModel<string>('mode', { default: '' });
defineProps<{ errors?: Partial<Record<'employment' | 'mode', string[]>> }>();
const emit = defineEmits<{ selection: [selection: { employment?: string; mode?: string }] }>();
const language = useLanguageStore();
const { text: t } = language;
const locale = () => language.current;

const { options: types, loading: typesLoading, error: typeError } = useReferenceOptions('employment_types', { locale });
const { options: modes, loading: modesLoading, error: modeError } = useReferenceOptions('work_formats', { locale, valueKey: 'code' });
const modeOptions = computed(() => modes.value.flatMap((entry) => {
    const code = entry.value === onSiteWorkFormatCode ? JobWorkMode.Office : entry.value;
    const value = Object.values(JobWorkMode).find((mode) => mode === code);
    return value !== undefined ? [{ ...entry, value }] : [];
}));
watchEffect(() => {
    emit('selection', {
        employment: types.value.find((item) => String(item.value) === String(employment.value))?.label,
        mode: modeOptions.value.find((item) => item.value === mode.value)?.label,
    });
});
</script>

<template>
    <slot />
    <FormField icon="jobs" id="type" name="employment_type" :label="t('jobs.ui.job-type')" :error="errors?.employment">
        <FormSelect v-model="employment" :options="types" :placeholder="t('jobs.ui.all-types')" :loading="typesLoading" />
    </FormField>
    <FormField icon="jobs" id="work-mode" name="work_mode" :label="t('jobs.ui.work-format')" :error="errors?.mode">
        <FormSelect v-model="mode" :options="modeOptions" :placeholder="t('jobs.ui.all-work-formats')" :loading="modesLoading" />
    </FormField>
    <p v-if="typeError || modeError" class="col-span-full text-caption text-danger" role="alert">{{ t('common.reference.unavailable') }}</p>
</template>
