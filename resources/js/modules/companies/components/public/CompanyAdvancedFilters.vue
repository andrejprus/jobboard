<script setup lang="ts">
import { fieldIcon } from '@/components/forms/fieldIcons';
import { computed } from 'vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import UiHeading from '@/components/ui/UiHeading.vue';
import { CompanySize, CompanyType, JobScheduleType, JobWorkMode, SalaryPeriod, SalaryTaxType, SalaryTransparency } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import CompanyReferenceMultiFilter from './CompanyReferenceMultiFilter.vue';
import { references } from './directoryCriteria';
import type { CompanyDirectorySelection } from './directoryCriteria';

defineProps<{ errors: Record<string, string[]> }>();
const draft = defineModel<CompanyDirectorySelection>({ required: true });
const language = useLanguageStore();
const { text: t } = language;
const referenceOptions = (kind: string, valueKey: 'code' | 'id' = 'id') =>
    useReferenceOptions(kind, { locale: () => language.current, valueKey, maxPages: 12 }).options;
const ownership = referenceOptions('ownership_types');
const categories = referenceOptions('categories');
const subcategories = useReferenceOptions(() => draft.value.category_id ? 'subcategories' : null,
    { locale: () => language.current, parentId: () => draft.value.category_id ?? null }).options;
const professions = useReferenceOptions(() => draft.value.subcategory_id ? 'professions' : null,
    { locale: () => language.current, parentId: () => draft.value.subcategory_id ?? null, maxPages: 12 }).options;
const specializations = useReferenceOptions(() => draft.value.profession_id ? 'positions' : null,
    { locale: () => language.current, parentId: () => draft.value.profession_id ?? null, maxPages: 12 }).options;
const languages = referenceOptions('languages', 'code');
const cities = useReferenceOptions(() => draft.value.region_id ? 'cities' : null,
    { locale: () => language.current, parentId: () => draft.value.region_id ?? null, maxPages: 12 }).options;
const jobTypes = referenceOptions('employment_types');
const contractTypes = referenceOptions('contract_types', 'code');
const currencies = referenceOptions('currencies', 'code');
const select = (group: string, values: readonly string[]) => values.map((value) => ({ value, label: t('enums.' + group + '.' + value + '.label') }));
const sizes = Object.values(CompanySize).filter((value) => !/^\d/u.test(value));
const selectFields = computed(() => [
    { field: 'size_group' as const, options: select('company_size', sizes) },
    { field: 'company_type' as const, options: select('company_type', Object.values(CompanyType)) },
    { field: 'ownership_type_id' as const, options: ownership.value },
    { field: 'work_mode' as const, options: select('work_mode', Object.values(JobWorkMode)) },
    { field: 'job_work_mode' as const, options: select('work_mode', Object.values(JobWorkMode)) },
    { field: 'schedule_type' as const, options: select('job_schedule_type', Object.values(JobScheduleType)) },
    { field: 'category_id' as const, options: categories.value },
    ...(draft.value.category_id ? [{ field: 'subcategory_id' as const, options: subcategories.value }] : []),
    ...(draft.value.subcategory_id ? [{ field: 'profession_id' as const, options: professions.value }] : []),
    ...(draft.value.profession_id ? [{ field: 'specialization_id' as const, options: specializations.value }] : []),
    { field: 'job_type_id' as const, options: jobTypes.value },
    { field: 'contract_type' as const, options: contractTypes.value },
    { field: 'salary_policy' as const, options: select('salary_transparency', Object.values(SalaryTransparency)) },
    { field: 'salary_currency' as const, options: currencies.value },
    { field: 'salary_period' as const, options: select('salary_period', Object.values(SalaryPeriod)) },
    { field: 'salary_tax_type' as const, options: select('salary_tax_type', [SalaryTaxType.Gross, SalaryTaxType.Net]) },
]);
const integerFields = ['employees_min', 'employees_max', 'founded_from', 'founded_to', 'jobs_min'] as const;
const flags = ['headquarters_only', 'has_branches', 'international_offices', 'public_salary', 'internships_available',
    'apprenticeships_available', 'junior_positions_available', 'mentorship_available', 'internal_training_available',
    'international_transfer_available'] as const;
const label = (name: string) => t('company.directory.field.' + name);

function updated(field: typeof selectFields.value[number]['field'], value: string | number | undefined | null) {
    if (field === 'category_id' && draft.value.category_id !== value) {
        draft.value.subcategory_id = undefined;
        draft.value.profession_id = undefined;
        draft.value.specialization_id = undefined;
    } else if (field === 'subcategory_id' && draft.value.subcategory_id !== value) {
        draft.value.profession_id = undefined;
        draft.value.specialization_id = undefined;
    } else if (field === 'profession_id' && draft.value.profession_id !== value) {
        draft.value.specialization_id = undefined;
    }
    const next = Object.assign({ ...draft.value }, { [field]: value === '' || value === null ? undefined : value });
    draft.value = next;
}

function intUpdated(field: typeof integerFields[number], value: string | number | undefined | null) {
    draft.value[field] = value == null || value === '' ? undefined : Number(value);
}
</script>

<template>
    <div class="space-y-5">
        <div class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <FormField v-for="{ field, options } in selectFields" :key="field" :id="'company-filter-' + field"
                :label="label(field)" :name="field" :error="errors[field]">
                <FormSelect :model-value="draft[field]" :options="options" :placeholder="t('jobs.ui.any')" @update:model-value="updated(field, $event)" />
            </FormField>
            <FormField v-for="field in integerFields" :key="field" :id="'company-filter-' + field"
                :label="label(field)" :name="field" :error="errors[field]">
                <FormInput type="number" min="1" :model-value="draft[field]" @update:model-value="intUpdated(field, $event)" />
            </FormField>
            <FormField v-for="field in ['salary_min', 'salary_max'] as const" :key="field" :id="'company-filter-' + field"
                :label="label(field)" :name="field" :error="errors[field]">
                <FormInput v-model="draft[field]" inputmode="decimal" maxlength="14" />
            </FormField>
        </div>
        <fieldset class="space-y-3">
            <UiHeading as="legend" size="sm">{{ t('company.directory.workingOptions') }}</UiHeading>
            <div class="grid items-start gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <FormCheckbox :icon="fieldIcon(field)" v-for="field in flags" :key="field" v-model="draft[field]" :label="label(field)" />
            </div>
        </fieldset>
        <div class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <FormField v-if="draft.region_id" id="company-filter-cities" name="city_ids" :label="t('geography.cities')" :error="errors.city_ids">
                <FormMultiSelect v-model="draft.city_ids" :options="cities">
                    <template #option="{ option }">{{ option.label }}</template>
                </FormMultiSelect>
            </FormField>
            <FormField id="company-filter-language-codes"  name="language_codes" :label="label('language_codes')" :error="errors.language_codes">
                <FormMultiSelect v-model="draft.language_codes" :options="languages">
                    <template #option="{ option }">{{ option.label }}</template>
                </FormMultiSelect>
            </FormField>
            <CompanyReferenceMultiFilter v-for="(kind, field) in references" :key="field" v-model="draft[field]"
                :name="field" :kind="kind" :label="label(field)" :error="errors[field]" :allow-search="kind === 'industries'" />
        </div>
    </div>
</template>
