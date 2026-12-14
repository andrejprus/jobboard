<script setup>
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormDatePicker from '@/components/forms/FormDatePicker.vue';
import FormField from '@/components/forms/FormField.vue';
import FormNumberInput from '@/components/forms/FormNumberInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { resolveFieldActionAppearance } from '@/components/forms/fieldActionAppearance';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import { useLanguageStore } from '@/stores/language';
import { jobActionFields } from '@/modules/jobs/schemas/jobFieldActions';
import actionAppearance from '../../../../../database/data/forms/input-actions.json';
import registry from '../../../../../database/data/forms/candidate-professional.json';

const EditorFields = defineAsyncComponent(() => import('@/components/candidates/EditorFields.vue'));
const JobField = defineAsyncComponent(() => import('@/components/jobs/JobField.vue'));
const props = defineProps({ job: Boolean, headlineClearable: Boolean, headlineLabel: String, busy: Boolean, error: [Array, String] });
const model = defineModel({ type: Object, required: true });
const { text: t } = useLanguageStore();
const preview = ref(false);
const sample = ref({});
const formFields = computed(() => props.job ? jobActionFields : registry.fields);
const sampleKey = ref(formFields.value[0].key);
const sampleField = computed(() => formFields.value.find((field) => field.key === sampleKey.value) ?? formFields.value[0]);
const prefix = computed(() => props.job ? 'job' : 'candidate');
const override = computed(() => model.value.overrides?.find((entry) => entry.field === sampleField.value.key));
const sampleValue = ref('');
const jobControls = { number: FormNumberInput, date: FormDatePicker, select: FormSelect };
const variantOptions = computed(() => actionAppearance.variants.map((value) => ({
    value, label: t(value === 'outline' ? 'admin.settings.fieldActionOutline' : 'admin.appearance.radiusStandard'),
})));
const iconOptions = computed(() => actionAppearance.clear_icons.map((value) => ({
    value, label: t(value === 'close' ? 'admin.settings.fieldClearCross' : 'admin.settings.fieldClearCircle'),
})));
const tooltipOptions = computed(() => actionAppearance.clear_tooltips.map((value) => ({
    value, label: t(value === 'field' ? 'admin.settings.fieldActionNameTooltip' : 'components.clearField'),
})));
const previewFields = computed(() => {
    const field = sampleField.value;

    return [{
        ...field,
        labelKey: labelKey(field),
        clearable: field.key === 'headline' ? props.headlineClearable : !model.value.hide_clear.includes(field.key),
        catalog: undefined,
        options: [{ value: 'sample', label: t(labelKey(field)) }],
        copyable: model.value.enable_copy.includes(field.key),
        ...resolveFieldActionAppearance(field.key, model.value),
    }];
});
watch([preview, sampleField], ([open, field]) => {
    if (!open) return;
    const label = t(labelKey(field));
    sampleValue.value = { number: (field.reset ?? 1) + 1, date: '2026-03-15', select: 'sample' }[field.type] ?? label;
    sample.value = { [field.key]: { number: 2, reference: 'sample', 'reference-multi': ['sample'], tags: [label] }[field.type] ?? label };
}, { immediate: true });

function labelKey(field) {
    return field.key === 'headline' ? registry.headline_labels[props.headlineLabel] ?? field.labelKey : field.labelKey;
}

function canCopy(field) {
    return props.job ? field.copy === true : registry.input_actions.copy_types.includes(field.type);
}

function inherited(options) {
    return [{ value: '', label: t('admin.settings.fieldActionInherit') }, ...options];
}

function setOverride(key, value) {
    const field = sampleField.value.key;
    const next = { ...override.value, field };
    if (value === '') delete next[key];
    else next[key] = value;

    const previous = model.value.overrides ?? [];
    const overrides = Object.keys(next).length === 1 ? previous.filter((entry) => entry.field !== field)
        : override.value ? previous.map((entry) => entry.field === field ? next : entry) : [...previous, next];
    model.value = { ...model.value, overrides };
}

function showClear(field, show) {
    const hide = model.value.hide_clear.filter((key) => key !== field);
    model.value = { ...model.value, hide_clear: show ? hide : [...hide, field] };
}
</script>

<template>
    <SettingsSection :title="t(job ? 'common.ui.vacancy-details' : 'admin.settings.fieldActions')">
        <fieldset :disabled="busy" class="form-stack">
            <FormField icon="edit" :id="`${prefix}-action-field`" :label="t('admin.settings.fieldActionField')">
                <FormSelect v-model="sampleKey" :clearable="false"
                    :options="formFields.map((field) => ({ value: field.key, label: t(labelKey(field)) }))" />
            </FormField>
            <FormField :name="job ? 'job_field_actions' : 'candidate_field_actions'" :error="error">
                <fieldset class="min-w-0 rounded-md border border-subtle p-3">
                    <legend class="px-1 text-sm font-medium wrap-anywhere"><UiIcon name="document" class="me-1" decorative /> {{ t(labelKey(sampleField)) }}</legend>
                    <div class="flex flex-wrap gap-x-4 gap-y-1">
                        <FormCheckbox icon="confirm" v-if="sampleField.key !== 'headline'" :label="t('components.clearField')"
                            :id="`field-action-clear-${sampleField.key}`" :model-value="!model.hide_clear.includes(sampleField.key)"
                            @update:model-value="showClear(sampleField.key, $event)" />
                        <FormCheckbox icon="copy" v-if="canCopy(sampleField)" v-model="model.enable_copy"
                            :id="`field-action-copy-${sampleField.key}`" :label="t('components.inputActions.copy')" :value="sampleField.key" />
                        <FormCheckbox icon="restore" v-if="job && sampleField.reset !== undefined" v-model="model.enable_reset"
                            :id="`job-field-action-reset-${sampleField.key}`" :label="t('components.inputActions.reset')" :value="sampleField.key" />
                    </div>
                </fieldset>
            </FormField>
            <div class="grid gap-4 md:grid-cols-2">
                <FormField icon="palette" :id="job ? 'job-action-variant' : 'candidate-action-variant'" :label="t('admin.settings.fieldActionStyle')">
                    <FormSelect v-model="model.variant" :clearable="false" :options="variantOptions" />
                </FormField>
                <FormField icon="palette" :id="job ? 'job-clear-icon' : 'candidate-clear-icon'" :label="t('admin.settings.fieldClearIcon')">
                    <FormSelect v-model="model.clear_icon" :clearable="false" :options="iconOptions" />
                </FormField>
                <FormCheckbox icon="copy" :id="job ? 'job-action-copy-first' : 'candidate-action-copy-first'"
                    v-model="model.copy_first" :label="t('admin.settings.fieldActionCopyFirst')" />
            </div>
            <fieldset class="min-w-0 rounded-md border border-subtle p-3">
                <legend class="px-1 text-sm font-medium"><UiIcon name="category" class="me-1" decorative /> {{ t('admin.settings.fieldActionOverrides') }}</legend>
                <div class="grid gap-3 md:grid-cols-2">
                    <FormField icon="palette" :id="`${prefix}-action-field-variant`" :label="t('admin.settings.fieldActionStyle')">
                        <FormSelect :model-value="override?.variant ?? ''" :clearable="false" :options="inherited(variantOptions)"
                            @update:model-value="setOverride('variant', $event)" />
                    </FormField>
                    <FormField icon="palette" :id="`${prefix}-action-field-icon`" :label="t('admin.settings.fieldClearIcon')">
                        <FormSelect :model-value="override?.clear_icon ?? ''" :clearable="false" :options="inherited(iconOptions)"
                            @update:model-value="setOverride('clear_icon', $event)" />
                    </FormField>
                    <FormField icon="info" :id="`${prefix}-action-field-tooltip`" :label="t('admin.settings.fieldActionTooltip')">
                        <FormSelect :model-value="override?.clear_tooltip ?? ''" :clearable="false" :options="inherited(tooltipOptions)"
                            @update:model-value="setOverride('clear_tooltip', $event)" />
                    </FormField>
                    <FormField icon="sort" v-if="canCopy(sampleField)" :id="`${prefix}-action-field-order`" :label="t('admin.settings.fieldActionOrder')">
                        <FormSelect :model-value="override?.copy_first == null ? '' : override.copy_first ? 'before' : 'after'" :clearable="false"
                            :options="inherited([{ value: 'before', label: t('admin.settings.fieldActionCopyFirst') },
                                { value: 'after', label: t('admin.settings.fieldActionCopyLast') }])"
                            @update:model-value="setOverride('copy_first', $event === '' ? '' : $event === 'before')" />
                    </FormField>
                </div>
            </fieldset>
            <UiDisclosure class="rounded-md border border-subtle p-3" @toggle="preview = $event.currentTarget.open" summary-class="cursor-pointer text-sm font-medium" :summary="t('common.ui.preview')">
                <div v-if="preview && job" class="form-stack mt-3">
                    <JobField v-model="sampleValue" :name="sampleField.key" :label="t(sampleField.labelKey)"
                        :control="jobControls[sampleField.type]" :action-settings="model"
                        v-bind="sampleField.type === 'select' ? { options: [{ value: 'sample', label: t(sampleField.labelKey) }] } : {}" />
                </div>
                <EditorFields v-else-if="preview" v-model="sample" :fields="previewFields" class="mt-3" />
            </UiDisclosure>
        </fieldset>
    </SettingsSection>
</template>
