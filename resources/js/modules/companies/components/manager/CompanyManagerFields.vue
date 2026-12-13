<script setup>
import { fieldIcon } from '@/components/forms/fieldIcons';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import FormPhoneInput from '@/components/forms/FormPhoneInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { useLanguageStore } from '@/stores/language';

defineProps({
    fields: { type: Object, required: true },
    options: { type: Object, default: () => ({}) },
    errors: { type: Object, default: () => ({}) },
    prefix: { type: String, default: '' },
});
const model = defineModel({ type: Object, required: true });
const { text: t } = useLanguageStore();

const common = {
    website: 'company.editor.field.website',
    email: 'company.public.email', phone: 'company.public.phone', opening_hours: 'company.public.field.office_hours',
    postal_code: 'company.editor.postalCode', latitude: 'company.public.field.office_latitude', longitude: 'company.public.field.office_longitude',
    short_description: 'company.editor.summary', logo: 'company.editor.field.logo', industry_id: 'company.editor.field.industry',
    mission: 'company.public.field.mission', culture: 'company.editor.field.culture', history: 'company.editor.field.history',
    work_conditions: 'company.public.field.work_conditions', benefits: 'company.public.field.benefits',
    development: 'company.public.field.development', products_services: 'company.public.field.products_services',
    employees_count: 'company.editor.field.employee_count', platform: 'company.manager.field.platform',
};

function inputError(errors, prefix, field) {
    if (field !== 'geography') return errors[prefix + field];
    return ['country_code', 'region_id', 'city_id'].flatMap((key) => errors[prefix + key] ?? []);
}

function update(field, value) {
    model.value = { ...model.value, [field]: value };
    if (field === 'registration_country_id') model.value.legal_form_id = null;
}

function updateGeography(location) {
    model.value = {
        ...model.value, country_code: location.country, country_id: null, region_id: location.region, city_id: location.city,
    };
}

</script>

<template>
    <div class="grid min-w-0 items-start gap-4 sm:grid-cols-2">
        <FormField :icon="fieldIcon(field)" v-for="([type, limit, labelKey], field) in fields" :id="`company-manager-${prefix}${field}`" :key="field"
            :label="type === 'checkbox' ? undefined : t(labelKey ?? common[field] ?? `company.manager.field.${field}`)"
            :name="prefix + field" :error="inputError(errors, prefix, field)" :class="{ 'sm:col-span-2': ['geography', 'textarea'].includes(type) }">
            <FormCheckbox :icon="fieldIcon(field)" v-if="type === 'checkbox'" :model-value="model[field]" @update:model-value="update(field, $event)" :label="t(labelKey ?? common[field] ?? `company.manager.field.${field}`)" />
            <FormCombobox v-else-if="type === 'country'" icon="location" selected-label="" :model-value="model[field]" :options="options[field] ?? []"
                :placeholder="t('company.manager.select')" @update:model-value="update(field, $event)">
                <template #prefix><UiCountryFlag :code="options[field]?.find((country) => country.value === model[field])?.code" /></template>
                <template #option="{ option }">
                    <span class="flex items-center gap-2"><UiCountryFlag :code="option.code" />{{ option.label }}</span>
                </template>
            </FormCombobox>
            <FormSelect v-else-if="type === 'select'" :model-value="model[field]" @update:model-value="update(field, $event)" :options="options[field] ?? []"
                :empty-value="null" :placeholder="t('company.manager.select')" />
            <FormMultiSelect v-else-if="field === 'remote_work_countries' || field === 'remote_work_regions'" icon="location"
                :disabled="field === 'remote_work_regions' && !model.remote_work_countries?.length"
                :placeholder="field === 'remote_work_regions' && !model.remote_work_countries?.length ? t('geography.chooseCountryFirst') : undefined"
                :missing-label="field === 'remote_work_regions' ? t('geography.region') : t('geography.country')"
                :model-value="model[field]" :options="options[field] ?? []" @update:model-value="update(field, $event)">
                <template #option="{ option }">
                    <span class="flex items-center gap-2"><UiCountryFlag :code="option.country_code ?? option.code" />{{ option.label }}</span>
                </template>
            </FormMultiSelect>
            <FormMultiSelect v-else-if="type === 'multi'" :model-value="model[field]" @update:model-value="update(field, $event)" :options="options[field] ?? []" />
            <FormLocationSelect v-else-if="type === 'geography'" :model-value="{ country: model.country_code, region: model.region_id, city: model.city_id }"
                @update:model-value="updateGeography" />
            <FormTextarea v-else-if="type === 'textarea'" :model-value="model[field]" @update:model-value="update(field, $event)" :maxlength="limit" :rows="3" />
            <FormPhoneInput v-else-if="type === 'tel'" :model-value="model[field]" @update:model-value="update(field, $event)" :maxlength="limit" />
            <FormInput v-else :model-value="model[field]" @update:model-value="update(field, $event)" :type="type === 'decimal' ? 'number' : type"
                :step="type === 'decimal' ? 'any' : undefined" :maxlength="limit" />
        </FormField>
    </div>
</template>
