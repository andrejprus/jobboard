<script setup lang="ts">
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import type { OccupationSelection } from '@/components/forms/occupationSelection';
import { fieldIcon } from '@/components/forms/fieldIcons';
import { computed, ref, watch } from 'vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import FormReferenceLookup from '@/components/forms/FormReferenceLookup.vue';
import type { PublicReferenceEntry } from '@/types/openapi.generated';
import FormSelect from '@/components/forms/FormSelect.vue';
import InputActionButton from '@/components/forms/InputActionButton.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import UiHeading from '@/components/ui/UiHeading.vue';
import { CompanySize, CompanyType, JobScheduleType, JobWorkMode, SalaryPeriod, SalaryTaxType, SalaryTransparency } from '@/generated/enums';
import { geographyPath } from '@/modules/geography/api';
import { useGeographyPage } from '@/modules/geography/composables/useGeographyPage';
import { localizedPlace, type Place } from '@/modules/geography/searchPlaces';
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
const registry = ref<number | null>(null);
const occupations = computed(() => [
    { field: 'category_id' as const, kind: 'categories', parent: null },
    { field: 'subcategory_id' as const, kind: 'subcategories', parent: registry.value },
    { field: 'profession_id' as const, kind: 'professions', parent: draft.value.subcategory_id ?? registry.value },
    ...(draft.value.profession_id ? [{ field: 'specialization_id' as const, kind: 'positions', parent: draft.value.profession_id }] : []),
]);
const languages = referenceOptions('languages', 'code');
const cityQuery = ref('');
const cityPath = computed<string | null>(() => geographyPath('cities', { region: draft.value.region_id, country: draft.value.country_code }));
const citySource = useGeographyPage({
    path: cityPath, scope: () => 'public', locale: () => language.current, query: cityQuery,
});
const chosenCities = ref(new Map<number, Place>());
const regionCountry = ref<string>();
const detailError = ref(false);
const detailRevision = ref(0);
const cityResults = computed<Place[]>(() => citySource.records.value);
const cities = computed(() => {
    const options = new Map(chosenCities.value);
    for (const city of cityResults.value) options.set(city.id, city);
    return [...options.values()].map((city) => ({ value: city.id, label: city.name, country: city.country?.code ?? draft.value.country_code ?? regionCountry.value }));
});

watch([cityPath, () => language.current], () => {
    cityQuery.value = '';
    regionCountry.value = undefined;
    chosenCities.value.clear();
}, { flush: 'sync' });

// Keep selected names while the next search replaces the page, including selections restored from the URL.
watch([() => draft.value.city_ids, cityPath, () => language.current, detailRevision], async ([ids, path, locale], previous, onCleanup) => {
    const request = new AbortController();
    onCleanup(() => request.abort());
    detailError.value = false;
    const selected = new Set<number>(ids?.slice(0, 20) ?? []);
    const choices = chosenCities.value;
    for (const id of choices.keys()) if (!selected.has(id)) choices.delete(id);
    if (!path) return;
    if (previous[1] === path && previous[2] === locale) {
        for (const city of cityResults.value) if (selected.has(city.id)) choices.set(city.id, city);
    }
    try {
        if (draft.value.region_id && !draft.value.country_code && !regionCountry.value) {
            const region = await localizedPlace({ id: draft.value.region_id, name: '', kind: 'region' }, locale, request.signal);
            if (request.signal.aborted) return;
            regionCountry.value = region?.country?.code;
        }
        for (const id of selected) {
            if (choices.has(id)) continue;
            const city = await localizedPlace({ id, name: '', kind: 'city' }, locale, request.signal);
            if (request.signal.aborted) return;
            if (city) choices.set(id, city);
        }
    } catch {
        if (!request.signal.aborted) detailError.value = true;
    }
}, { immediate: true, flush: 'sync' });

function retryCities() {
    if (citySource.error.value) citySource.reload();
    if (detailError.value) detailRevision.value++;
}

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

function applyBranch({ categories, subcategories }: OccupationSelection) {
    const category_id = Number(categories[0]) || undefined;
    const subcategory_id = Number(subcategories[0]) || undefined;
    if (draft.value.category_id === category_id && draft.value.subcategory_id === subcategory_id) return;
    draft.value = { ...draft.value, category_id, subcategory_id, profession_id: undefined, specialization_id: undefined };
}

function selectOccupation(field: typeof occupations.value[number]['field'], entry?: PublicReferenceEntry) {
    const next = { ...draft.value };
    if (next[field] === entry?.id) return;
    if (field === 'profession_id' && entry?.category_id) {
        next.category_id = entry.category_id;
        next.subcategory_id = entry.subcategory_id;
    }
    next.specialization_id = undefined;
    next[field] = entry?.id;
    draft.value = next;
}

function updated(field: typeof selectFields.value[number]['field'], value: string | number | undefined | null) {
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
            <FormField v-for="{ field, kind, parent } in occupations" :key="field" :id="'company-filter-' + field"
                :label="label(field)" :name="field" :error="errors[field]">
                <OccupationPicker v-if="kind === 'categories' || kind === 'subcategories'" filter
                    :display="kind === 'categories' ? 'category' : 'subcategory'" :category="draft.category_id" :subcategory="draft.subcategory_id"
                    @apply="applyBranch" @resolved="registry = $event.category?.registry_id ?? null" />
                <FormReferenceLookup v-else :kind="kind" :parent-id="parent" :model-value="String(draft[field] ?? '')"
                    @selection="selectOccupation(field, $event)" />
            </FormField>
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
            <FormField v-if="cityPath" id="company-filter-cities" name="city_ids" :label="t('geography.cities')"
                :error="errors.city_ids ?? (citySource.error.value || detailError ? t('geography.fetchError') : undefined)">
                <FormMultiSelect v-model="draft.city_ids" icon="location" :missing-label="t('geography.city')" :options="cities" :filter="false" aria-autocomplete="list"
                    :options-loading="citySource.loading.value" :empty-message="t(citySource.loading.value ? 'geography.loading' : 'geography.empty')"
                    @search="cityQuery = $event">
                    <template v-if="citySource.error.value || detailError" #actions>
                        <InputActionButton action="refresh" :label="t('common.retry')" @click="retryCities" />
                    </template>
                    <template #option="{ option }">
                        <span class="flex items-center gap-2"><UiCountryFlag :code="option.country ?? draft.country_code" />{{ option.label }}</span>
                    </template>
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
