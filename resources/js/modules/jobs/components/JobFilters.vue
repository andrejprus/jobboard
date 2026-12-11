<script setup lang="ts">
import { fieldIcon } from '@/components/forms/fieldIcons';
import UiForm from '@/components/forms/UiForm.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed, ref, watch } from 'vue';
import { loadReferencePage } from '@/api/references';
import { JobDateFilter } from '@/generated/enums';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormCurrencyInput from '@/components/forms/FormCurrencyInput.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormSkillsSelect from '@/components/forms/FormSkillsSelect.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUi } from '@/composables/usePlatformUi';
import JobFilterLookup from './JobFilterLookup.vue';
import JobSearchCatalog from '@/components/jobs/JobSearchCatalog.vue';
import { fieldLabels, flagFilters, isSalarySort, jobSearchFilterFormId, listFilters, payPeriods, scalarFilters, withoutFilter, type FilterKey, type FilterLabels, type FlagFilter, type ScalarFilter, type SearchSelection } from '../utils/searchFilters';

const props = defineProps<{ filters: SearchSelection; errors?: ReturnType<typeof validationErrors>; externalSubmit?: boolean }>();
const emit = defineEmits<{ apply: [filters: SearchSelection]; draft: [filters: SearchSelection]; labels: [labels: FilterLabels] }>();
const language = useLanguageStore();
const platform = usePlatformUi();
const { text: t } = language;
const locale = () => language.current;
const draft = ref<SearchSelection>({ ...props.filters });
const { messages } = useFieldValidation(() => props.errors);
const fieldError = (field: FilterKey) => draft.value[field] === props.filters[field] ? messages(field) : [];
const parentId = ref<number | null>(null);
const advanced = ref(false);
const salaryOpen = ref(false);
const locationOpen = ref(false);
const radiusCity = ref<number>();
const hasCoordinates = computed(() => radiusCity.value !== undefined && String(radiusCity.value) === draft.value.city_id);
const labels = ref<Partial<Record<ScalarFilter, { value: string; label: string }>>>({});
const normalized = (value: string | number | null | undefined) => value == null || value === '' ? undefined : String(value);
const location = computed(() => ({ country: draft.value.country_code ?? null, region: draft.value.region_id ?? null, city: draft.value.city_id ?? null }));

const category = computed({
    get: () => draft.value.category_id ?? '',
    set: (value) => {
        const next = normalized(value);
        if (next !== draft.value.category_id) draft.value.subcategory_id = undefined;
        draft.value.category_id = next;
    },
});
const employment = computed({ get: () => draft.value.employment_type ?? '', set: (value) => { draft.value.employment_type = normalized(value); } });
const mode = computed({ get: () => draft.value.work_mode ?? '', set: (value) => { draft.value.work_mode = normalized(value); } });
const catalog = (enabled: () => boolean, kind: string, valueKey: 'code' | 'id' = 'code') =>
    useReferenceOptions(() => enabled() ? kind : null, { locale, valueKey });
const experience = catalog(() => advanced.value || Boolean(draft.value.experience_level), 'experience_levels');
const education = catalog(() => advanced.value || Boolean(draft.value.education_level), 'education_levels');
const currencies = catalog(() => platform.settings.ui_search_salary && (salaryOpen.value || Boolean(draft.value.salary_currency)), 'currencies');
const languages = catalog(() => advanced.value || Boolean(draft.value.languages?.length), 'languages');
const benefits = catalog(() => advanced.value || Boolean(draft.value.benefits?.length), 'benefits');
const optionsOf = (source: typeof currencies, uppercase = false) => computed(() => source.options.value
    .filter((entry) => entry.value !== null)
    .map((entry) => ({ ...entry, value: uppercase ? String(entry.value).toUpperCase() : String(entry.value) })));
const currencyOptions = optionsOf(currencies, true);
const experienceOptions = optionsOf(experience);
const educationOptions = optionsOf(education);
const languageOptions = optionsOf(languages);
const benefitOptions = optionsOf(benefits);
const periods = computed(() => payPeriods.map((value) => ({ value, label: t('jobs.search.salary_period.' + value) })));
const dates = computed(() => Object.values(JobDateFilter).map((value) => ({ value: String(value), label: t('jobs.search.published_within.' + value) })));
const skills = ref<{ id: number; name: string }[]>([]);
const storedSkills = computed(() => draft.value.skills?.join(',') ?? '');
const skillsModel = computed({
    get: () => skills.value,
    set: (value) => {
        skills.value = value;
        draft.value.skills = value.map((skill) => String(skill.id));
    },
});

// Keyword and sorting have their own controls. Preserve pending sidebar edits when only those change.
watch(() => JSON.stringify({ ...props.filters, q: undefined, sort: undefined }), () => {
    const next = props.filters;
    draft.value = { ...next };
    if (!next.salary_currency || !next.salary_period) salaryOpen.value ||= Boolean(next.salary_min || next.salary_max || isSalarySort(next.sort));
}, { immediate: true });

watch([() => props.filters.q, () => props.filters.sort], ([q, sort]) => {
    Object.assign(draft.value, { q, sort });
});

watch([storedSkills, locale], async ([serialized, currentLocale], [, previousLocale], onCleanup) => {
    const ids = serialized ? serialized.split(',') : [];
    const available = new Map(skills.value.map((skill) => [String(skill.id), skill]));
    skills.value = ids.map((id) => available.get(id) ?? { id: Number(id), name: id });
    if (!ids.length || (currentLocale === previousLocale && ids.every((id) => available.has(id)))) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        const { data } = await loadReferencePage('skills', { params: { ids, per_page: 20, locale: currentLocale }, signal: controller.signal });
        if (controller.signal.aborted) return;
        const names = new Map(data.data.map((skill) => [skill.id, skill.name]));
        skills.value = skills.value.map((skill) => ({ ...skill, name: names.get(skill.id) ?? skill.name }));
    } catch {
        // IDs remain removable even when the reference lookup is unavailable.
    }
}, { immediate: true });

const displayedLabels = computed(() => {
    const next: FilterLabels = {};
    for (const field of scalarFilters) {
        const entry = labels.value[field];
        if (entry) next[`${field}:${entry.value}`] = entry.label;
    }
    const displayed = [
        ['salary_currency', currencyOptions.value],
        ['experience_level', experienceOptions.value], ['education_level', educationOptions.value],
    ] as const;
    for (const [field, options] of displayed) {
        const value = draft.value[field];
        if (value) next[`${field}:${value}`] = options.find((option) => option.value === value)?.label;
    }
    for (const language of languageOptions.value) next[`languages:${language.value}`] = language.label;
    for (const benefit of benefitOptions.value) next[`benefits:${benefit.value}`] = benefit.label;
    for (const skill of skills.value) next[`skills:${skill.id}`] = skill.name;
    return next;
});

watch(displayedLabels, (next) => emit('labels', next), { immediate: true });

function recordLabel(field: ScalarFilter, label?: string) {
    const value = draft.value[field];
    if (!value || !label) {
        delete labels.value[field];
    } else if (labels.value[field]?.value !== value || labels.value[field]?.label !== label) {
        labels.value[field] = { value, label };
    }
}

function setCatalog(selection: { parentId: number | null; category?: string; employment?: string; mode?: string }) {
    parentId.value = selection.parentId;
    recordLabel('category_id', selection.category);
    recordLabel('employment_type', selection.employment);
    recordLabel('work_mode', selection.mode);
}

function updateLocation(selection: { country: string | null; region: number | null; city: number | null }) {
    if (normalized(selection.city) !== draft.value.city_id) draft.value.radius_km = undefined;
    Object.assign(draft.value, {
        country_code: normalized(selection.country), region_id: normalized(selection.region), city_id: normalized(selection.city),
        country: undefined, city: undefined, location: undefined,
    });
}

function resolveLocation(selection: {
    country?: { name: string };
    region?: { name: string };
    city?: { id: number; name: string; latitude?: number | null; longitude?: number | null };
}) {
    recordLabel('country_code', selection.country?.name);
    recordLabel('region_id', selection.region?.name);
    recordLabel('city_id', selection.city?.name);
    const city = selection.city;
    radiusCity.value = city && Number.isFinite(city.latitude) && Number.isFinite(city.longitude) ? city.id : undefined;
}

function toggleFlag(field: FlagFilter, enabled: boolean) {
    draft.value[field] = enabled ? '1' : undefined;
}

function setSalaryUnit(field: 'salary_currency' | 'salary_period', value: string) {
    if (value) draft.value[field] = value;
    else draft.value = withoutFilter(draft.value, field);
}

const selection = computed(() => {
    const result: SearchSelection = {};
    for (const field of scalarFilters) if (draft.value[field]?.trim()) result[field] = draft.value[field]?.trim();
    for (const field of listFilters) if (draft.value[field]?.length) result[field] = draft.value[field];
    for (const field of flagFilters) if (draft.value[field]) result[field] = '1';
    if (draft.value.sort) result.sort = draft.value.sort;
    return result;
});

watch(selection, (next) => emit('draft', next));
</script>

<template>
    <UiForm :id="jobSearchFilterFormId" class="job-filter-form" :aria-label="t('home.search.filters')" @submit="emit('apply', selection)">
        <div class="job-filter-group">
            <JobSearchCatalog v-model:category="category" v-model:employment="employment" v-model:mode="mode" @selection="setCatalog">
                <template v-if="!externalSubmit" #actions>
                    <UiButton icon="filters" type="submit">{{ t('common.ui.apply-filters') }}</UiButton>
                </template>
            </JobSearchCatalog>
            <JobFilterLookup v-if="!draft.category_id || parentId || draft.subcategory_id"
                v-model="draft.subcategory_id" id="job-search-subcategory" kind="subcategories" :parent-id="parentId"
                :label="t(fieldLabels.subcategory_id)" @label="recordLabel('subcategory_id', $event)" />
            <JobFilterLookup v-model="draft.profession_id" id="job-search-profession" kind="professions" :label="t(fieldLabels.profession_id)"
                @label="recordLabel('profession_id', $event)" />
            <JobFilterLookup v-model="draft.company_id" id="job-search-company" kind="companies" :label="t(fieldLabels.company_id)"
                @label="recordLabel('company_id', $event)" />
        </div>

        <details class="job-filter-group" :open="locationOpen || Boolean(draft.country_code || draft.city_id || draft.region_id || draft.radius_km)"
            @toggle="locationOpen = ($event.target as HTMLDetailsElement).open">
            <summary>{{ t('geography.location') }}</summary>
            <div class="job-filter-group-fields">
                <FormLocationSelect v-if="locationOpen || draft.country_code || draft.city_id || draft.region_id" :model-value="location"
                    :label="t('geography.location')" @update:model-value="updateLocation" @selection-change="resolveLocation" />
                <FormField icon="location" id="job-search-radius" :label="t(fieldLabels.radius_km)" :description="t('jobs.search.radiusHint')" :error="fieldError('radius_km')">
                    <FormInput v-model="draft.radius_km" :disabled="!hasCoordinates" inputmode="numeric" pattern="[0-9]{1,3}" maxlength="3" />
                </FormField>
                <FormCheckbox :icon="fieldIcon(field)" v-for="field in ['relocation', 'visa_sponsorship'] as const" :key="field" :model-value="Boolean(draft[field])"
                    :label="t(fieldLabels[field])" @update:model-value="toggleFlag(field, $event)" />
            </div>
        </details>

        <details v-if="platform.settings.ui_search_salary" class="job-filter-group" :open="salaryOpen || Boolean(draft.salary_currency || draft.salary_period || draft.has_salary || draft.salary_min || draft.salary_max)"
            @toggle="salaryOpen = ($event.target as HTMLDetailsElement).open">
            <summary>{{ t('jobForm.ui.salary') }}</summary>
            <div class="job-filter-group-fields">
                <FormField icon="currency" id="job-search-currency" :label="t(fieldLabels.salary_currency)" :required="Boolean(draft.salary_min || draft.salary_max)" :error="fieldError('salary_currency')">
                    <FormSelect :model-value="draft.salary_currency ?? ''" :options="currencyOptions" :placeholder="t('jobs.ui.any')"
                        @update:model-value="setSalaryUnit('salary_currency', $event)" />
                </FormField>
                <FormField icon="calendar" id="job-search-period" :label="t(fieldLabels.salary_period)" :required="Boolean(draft.salary_min || draft.salary_max)" :error="fieldError('salary_period')">
                    <FormSelect :model-value="draft.salary_period ?? ''" :options="periods" :placeholder="t('jobs.ui.any')"
                        @update:model-value="setSalaryUnit('salary_period', $event)" />
                </FormField>
                <FormField icon="salary" v-for="field in ['salary_min', 'salary_max'] as const" :key="field" :id="'job-search-' + field" :label="t(fieldLabels[field])" :error="fieldError(field)">
                    <FormCurrencyInput v-model="draft[field]" :currency="draft.salary_currency ?? ''" :disabled="!draft.salary_currency || !draft.salary_period"
                        decimal-text maxlength="14" pattern="(?:0|[1-9][0-9]{0,8})(?:[.][0-9]{1,4})?" />
                </FormField>
                <FormCheckbox icon="salary" :model-value="Boolean(draft.has_salary)" :label="t(fieldLabels.has_salary)" @update:model-value="toggleFlag('has_salary', $event)" />
            </div>
        </details>

        <details class="job-filter-group" :open="advanced || Boolean(draft.experience_level || draft.education_level || draft.skills?.length || draft.languages?.length || draft.benefits?.length)"
            @toggle="advanced = ($event.target as HTMLDetailsElement).open">
            <summary>{{ t('jobs.search.qualifications') }}</summary>
            <div v-if="advanced || draft.experience_level || draft.education_level || draft.skills?.length || draft.languages?.length || draft.benefits?.length" class="job-filter-group-fields">
                <FormField icon="jobs" id="job-search-experience" :label="t(fieldLabels.experience_level)">
                    <FormSelect v-model="draft.experience_level" :options="experienceOptions" :placeholder="t('jobs.ui.any')" />
                </FormField>
                <FormField icon="education" id="job-search-education" :label="t(fieldLabels.education_level)">
                    <FormSelect v-model="draft.education_level" :options="educationOptions" :placeholder="t('jobs.ui.any')" />
                </FormField>
                <FormSkillsSelect v-model="skillsModel" id="job-search-skills" :label="t(fieldLabels.skills)" :max-skills="20" />
                <FormField icon="languages" id="job-search-languages" :label="t(fieldLabels.languages)" :description="t('jobs.search.multiple')" :error="fieldError('languages')">
                    <FormMultiSelect v-model="draft.languages" :options="languageOptions">
                        <template #option="{ option }"><UiFlagLabel :locale="option.value" :label="option.label" /></template>
                    </FormMultiSelect>
                </FormField>
                <FormField icon="gift" id="job-search-benefits" :label="t(fieldLabels.benefits)" :description="t('jobs.search.multiple')" :error="fieldError('benefits')">
                    <FormMultiSelect v-model="draft.benefits" :options="benefitOptions" :size="4" />
                </FormField>
            </div>
        </details>

        <details class="job-filter-group" :open="Boolean(draft.published_within || draft.only_new || draft.verified_company || draft.internship || draft.no_experience)">
            <summary>{{ t('jobs.search.moreFilters') }}</summary>
            <div class="job-filter-group-fields">
                <FormField icon="calendar" id="job-search-published" :label="t(fieldLabels.published_within)">
                    <FormSelect v-model="draft.published_within" :options="dates" :placeholder="t('jobs.ui.any')" />
                </FormField>
                <FormCheckbox :icon="fieldIcon(field)" v-for="field in ['only_new', 'verified_company', 'internship', 'no_experience'] as const" :key="field" :model-value="Boolean(draft[field])"
                    :label="t(fieldLabels[field])" @update:model-value="toggleFlag(field, $event)" />
            </div>
        </details>

        <p v-if="experience.error.value || education.error.value || currencies.error.value || languages.error.value || benefits.error.value"
            role="alert" class="text-sm text-danger">{{ t('common.reference.unavailable') }}</p>
    </UiForm>
</template>
