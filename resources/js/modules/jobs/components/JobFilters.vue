<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { jobReferences } from '../utils/jobReferences';
import type { PublicReferenceEntry } from '@/types/openapi.generated';
import { JobDateFilter, JobScheduleType } from '@/generated/enums';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormCurrencyInput from '@/components/forms/FormCurrencyInput.vue';
import FormError from '@/components/forms/FormError.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import FormReferenceLookup from '@/components/forms/FormReferenceLookup.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormSkillsSelect from '@/components/forms/FormSkillsSelect.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import { useFieldValidation, validationControl, validationErrors } from '@/components/forms/validationErrors';
import UiButton from '@/components/ui/UiButton.vue';
import UiAccordion from '@/components/ui/UiAccordion.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUi } from '@/composables/usePlatformUi';
import JobFilterLookup from './JobFilterLookup.vue';
import JobSearchCatalog from '@/components/jobs/JobSearchCatalog.vue';
import {
    defaultSalarySearch, fieldLabels, isSalarySort, jobSearchFilterFormId, payModelLabels, payPeriods, professionParent, salaryAmount, sameFilter, sameSidebarFilters, scalarFilters,
    searchSelection, selectedIds, taxonomyFields, withLocation, withOccupations, withoutFilter, withProfession, withSalaryUnits,
    type FilterKey, type FilterLabels, type FlagFilter, type ScalarFilter, type SearchSelection,
} from '../utils/searchFilters';

import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import type { OccupationSelection } from '@/components/forms/occupationSelection';
const props = defineProps<{ validationRoute?: string; filters: SearchSelection; errors?: ReturnType<typeof validationErrors>; externalSubmit?: boolean }>();
const emit = defineEmits<{
    apply: [filters: SearchSelection];
    draft: [filters: SearchSelection];
    labels: [labels: FilterLabels];
    parents: [parents: Record<string, string>];
}>();
const language = useLanguageStore();
const platform = usePlatformUi();
const { text: t } = language;
const locale = () => language.current;
const filterForm = useTemplateRef<InstanceType<typeof UiForm>>('filterForm');
const draft = ref<SearchSelection>({ ...props.filters });
const { messages, id: errorId } = useFieldValidation(() => props.errors);
const fieldError = (field: FilterKey) => sameFilter(draft.value[field], props.filters[field]) ? messages(field) : [];
const parentId = ref<number | null>(null);
const locationFields = ['country_code', 'region_id', 'city_id', 'country', 'city', 'location'] as const;
const groupFields = {
    basics: ['min_openings', 'max_weekly_hours', 'workload_percent', 'category_id', 'subcategory_id', 'employment_type', 'work_mode', 'schedule_type', 'contract_type', 'profession_id', 'specialization_id', 'company_id'],
    occupations: taxonomyFields.map(({ field }) => field),
    location: [...locationFields, 'radius_km', 'relocation', 'visa_sponsorship', 'business_travel_required'],
    salary: ['salary_type', 'salary_currency', 'salary_period', 'salary_min', 'salary_max', 'has_salary'],
    qualifications: ['experience_required', 'driving_license_required', 'access_to_own_car', 'experience_level', 'education_level', 'skills', 'certifications', 'languages', 'benefits'],
    publication: ['published_within', 'only_new', 'verified_company', 'internship', 'no_experience'],
} as const satisfies Record<string, readonly FilterKey[]>;
type FilterGroup = keyof typeof groupFields;
const groupNames = Object.keys(groupFields) as FilterGroup[];
const openGroups = ref<FilterGroup[]>([]);
const visibleGroups = computed(() => groupNames.filter((group) => group !== 'salary' || platform.settings.ui_search_salary));
const groupPresentation = {
    basics: { label: 'common.ui.vacancy-details', icon: 'briefcase' },
    occupations: { label: 'jobs.search.occupationGroups', icon: 'category' },
    location: { label: 'geography.location', icon: 'location' },
    salary: { label: 'jobForm.ui.salary', icon: 'currency' },
    qualifications: { label: 'jobs.search.qualifications', icon: 'skills' },
    publication: { label: 'jobs.search.moreFilters', icon: 'calendar' },
} as const;
const groups = computed(() => visibleGroups.value.map((id) => ({
    id,
    label: t(groupPresentation[id].label),
    icon: groupPresentation[id].icon,
    count: groupFields[id].filter((field) => {
        const value = props.filters[field];
        return Array.isArray(value) ? value.length : Boolean(value);
    }).length,
})));
type AccordionGroup = (typeof groups.value)[number];
const appliedGroups = computed(() => groups.value.filter(({ count, id }) => count || (id === 'salary' && isSalarySort(props.filters.sort)))
    .map(({ id }) => id));
const locationErrors = computed(() => [...new Set(locationFields.flatMap(fieldError))]);

function revealGroups(groups: FilterGroup[]) {
    const closed = groups.filter((group) => !openGroups.value.includes(group));
    if (closed.length) openGroups.value = [...openGroups.value, ...closed];
}

watch(appliedGroups, (groups, previous = []) => revealGroups(groups.filter((group) => !previous.includes(group))), { immediate: true });
watch([() => props.errors, visibleGroups], () => revealGroups(visibleGroups.value.filter((group) =>
    groupFields[group].some((field) => messages(field).length) || (group === 'salary' && messages('sort').length))), { immediate: true });

const fieldControls: Partial<Record<FilterKey, string>> = {
    category_id: 'category', category_ids: 'category', category_key: 'category',
    subcategory_id: 'category', subcategory_ids: 'category', subcategory_code: 'category',
    country_code: 'job-search-location', region_id: 'job-search-location-region', city_id: 'job-search-location-city',
    skills: 'job-search-skills',
};
// Wait for the accordion and any lazy drawer to be mounted before moving focus.
watch([filterForm, () => props.errors], ([form, errors], _, onCleanup) => {
    if (!form || !errors || !Object.keys(errors).length) return;
    const entries = Object.keys(errors).map((field) => ({
        field,
        id: fieldControls[field.split('.')[0] as FilterKey],
    }));
    const focus = () => validationControl(form.$el, entries)?.focus();
    if (!props.externalSubmit) return focus();
    // The drawer runs showModal() and assigns its initial focus on the next Vue tick.
    const frame = requestAnimationFrame(focus);
    onCleanup(() => cancelAnimationFrame(frame));
}, { flush: 'post' });

let invalidFocusPending = false;
function focusInvalidField(event: Event) {
    const field = event.target;
    if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement)) return;
    const group = groupNames.find((name) => name === field.closest<HTMLElement>('[data-filter-group]')?.dataset.filterGroup);
    if (!group || openGroups.value.includes(group)) return;

    event.preventDefault();
    revealGroups([group]);
    if (invalidFocusPending) return;
    invalidFocusPending = true;
    void nextTick(() => {
        invalidFocusPending = false;
        if (field.isConnected) {
            field.focus();
            field.reportValidity();
        }
    });
}

const qualificationsOpen = computed(() => openGroups.value.includes('qualifications'));
const salaryOpen = computed(() => openGroups.value.includes('salary'));
const locationOpen = computed(() => openGroups.value.includes('location'));
const radiusCity = ref<number>();
const hasCoordinates = computed(() => radiusCity.value !== undefined && String(radiusCity.value) === draft.value.city_id);
const groupLabels = ref<Partial<Record<(typeof taxonomyFields)[number]['field'] | 'certifications', Record<string, string>>>>({});
const labels = ref<Partial<Record<ScalarFilter, { value: string; label: string }>>>({});
const normalized = (value: string | number | null | undefined) => value == null || value === '' ? undefined : String(value);
const location = computed(() => ({ country: draft.value.country_code ?? null, region: draft.value.region_id ?? null, city: draft.value.city_id ?? null }));

const categoryIds = computed(() => selectedIds(draft.value, 'category_id'));
const branchIds = computed(() => selectedIds(draft.value, 'subcategory_id'));
const branchParent = computed(() => professionParent(categoryIds.value, branchIds.value, parentId.value));
const employment = computed({ get: () => draft.value.employment_type ?? '', set: (value) => { draft.value.employment_type = normalized(value); } });
const mode = computed({ get: () => draft.value.work_mode ?? '', set: (value) => { draft.value.work_mode = normalized(value); } });
const catalog = (enabled: () => boolean, kind: string, valueKey: 'code' | 'id' = 'code') =>
    useReferenceOptions(() => enabled() ? kind : null, { locale, valueKey });
const experience = catalog(() => qualificationsOpen.value || Boolean(draft.value.experience_level), 'experience_levels');
const education = catalog(() => qualificationsOpen.value || Boolean(draft.value.education_level), 'education_levels');
const currencies = catalog(() => platform.settings.ui_search_salary && (salaryOpen.value || Boolean(draft.value.salary_currency)), 'currencies');
const languages = catalog(() => qualificationsOpen.value || Boolean(draft.value.languages?.length), 'languages');
const benefits = catalog(() => qualificationsOpen.value || Boolean(draft.value.benefits?.length), 'benefits');
const contracts = catalog(() => openGroups.value.includes('basics') || Boolean(draft.value.contract_type), 'contract_types');
const optionsOf = (source: typeof currencies, uppercase = false) => computed(() => source.options.value
    .filter((entry) => entry.value !== null)
    .map((entry) => ({ ...entry, value: uppercase ? String(entry.value).toUpperCase() : String(entry.value) })));
const currencyOptions = optionsOf(currencies, true);
const experienceOptions = optionsOf(experience);
const educationOptions = optionsOf(education);
const languageOptions = optionsOf(languages);
const benefitOptions = optionsOf(benefits);
const contractOptions = optionsOf(contracts);
const schedules = computed(() => Object.values(JobScheduleType).map((value) => ({ value, label: t('enums.job_schedule_type.' + value + '.label') })));
const salaryTypes = computed(() => Object.entries(payModelLabels).map(([value, key]) => ({ value, label: t(key) })));
const requirements = [
    { field: 'experience_required', icon: 'briefcase' },
    { field: 'driving_license_required', icon: 'lucide:id-card' },
    { field: 'access_to_own_car', icon: 'lucide:car' },
] as const;
const workingTime = [
    { field: 'min_openings', icon: 'lucide:users-round' },
    { field: 'max_weekly_hours', icon: 'lucide:clock' },
    { field: 'workload_percent', icon: 'lucide:percent' },
] as const;
const periods = computed(() => payPeriods.map((value) => ({ value, label: t('jobs.search.salary_period.' + value) })));
const dates = computed(() => Object.values(JobDateFilter).map((value) => ({ value: String(value), label: t('jobs.search.published_within.' + value) })));
const skills = ref<{ id: number; name: string }[]>([]);
const storedSkills = computed<string[]>((previous) => {
    const ids = draft.value.skills ?? [];
    return previous && sameFilter(previous, ids) ? previous : ids;
});
const skillsModel = computed({
    get: () => skills.value,
    set: (value) => {
        skills.value = value;
        draft.value.skills = value.map((skill) => String(skill.id));
    },
});

// Keyword and sorting have their own controls. Preserve pending sidebar edits when only those change.
watch(() => props.filters, (next, previous) => {
    if (sameSidebarFilters(next, previous)) Object.assign(draft.value, { q: next.q, sort: next.sort });
    else draft.value = { ...next };
});

watch(locale, () => {
    labels.value = {};
    groupLabels.value = {};
}, { flush: 'sync' });

watch([storedSkills, locale], async ([ids, currentLocale], [, previousLocale], onCleanup) => {
    const available = new Map((currentLocale === previousLocale ? skills.value : [])
        .filter((skill) => skill.name !== t('common.reference.unavailable'))
        .map((skill) => [String(skill.id), skill]));
    skills.value = ids.map((id) => available.get(id) ?? { id: Number(id), name: t('common.reference.unavailable') });
    if (!ids.length || (currentLocale === previousLocale && ids.every((id) => available.has(id)))) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        const rows = await jobReferences('skills', ids, currentLocale, controller.signal);
        if (controller.signal.aborted) return;
        const names = new Map(rows.map((skill) => [skill.id, skill.name]));
        skills.value = skills.value.map((skill) => ({ ...skill, name: names.get(skill.id) || t('common.reference.unavailable') }));
    } catch {
        // IDs remain removable even when the reference lookup is unavailable.
    }
}, { immediate: true });

const displayedLabels = computed(() => {
    const next: FilterLabels = {};
    for (const field of [...taxonomyFields.map(({ field }) => field), 'certifications'] as const) {
        for (const [value, label] of Object.entries(groupLabels.value[field] ?? {})) {
            next[`${field}:${value}`] = label;
        }
    }
    for (const field of scalarFilters) {
        const entry = labels.value[field];
        if (entry) next[`${field}:${entry.value}`] = entry.label;
    }
    const displayed = [
        ['salary_currency', currencyOptions.value],
        ['contract_type', contractOptions.value],
        ['experience_level', experienceOptions.value], ['education_level', educationOptions.value],
    ] as const;
    for (const [field, options] of displayed) {
        const value = draft.value[field];
        if (value) next[`${field}:${value}`] = options.find((option) => option.value === value)?.label;
    }
    for (const language of languageOptions.value) next[`languages:${language.value}`] = language.label;
    for (const benefit of benefitOptions.value) next[`benefits:${benefit.value}`] = benefit.label;
    for (const skill of skills.value) {
        if (skill.name !== t('common.reference.unavailable')) next[`skills:${skill.id}`] = skill.name;
    }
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

function setCatalog(selection: { employment?: string; mode?: string }) {
    recordLabel('employment_type', selection.employment);
    recordLabel('work_mode', selection.mode);
}

function resolveOccupations(selection: OccupationSelection) {
    if (selection.subcategoryParents) emit('parents', selection.subcategoryParents);
    parentId.value = selection.categories.length === 1 ? selection.category?.registry_id ?? null : null;
    recordLabel('category_id', draft.value.category_id && selection.categoryLabels[draft.value.category_id]);
    recordLabel('subcategory_id', draft.value.subcategory_id && selection.subcategoryLabels[draft.value.subcategory_id]);
    groupLabels.value.category_ids = selection.categoryLabels;
    groupLabels.value.subcategory_ids = selection.subcategoryLabels;
}

function chooseProfession(entry?: PublicReferenceEntry) {
    draft.value = withProfession(draft.value, entry);
}

function updateLocation(selection: Parameters<typeof withLocation>[1]) {
    draft.value = withLocation(draft.value, selection);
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
    if (enabled && field === 'experience_required') delete draft.value.no_experience;
    if (enabled && field === 'no_experience') delete draft.value.experience_required;
    draft.value[field] = enabled ? '1' : undefined;
}

function setAmount(field: 'salary_min' | 'salary_max', value: string) {
    const amount = salaryAmount(value);
    if (amount) draft.value = withSalaryUnits(draft.value);
    draft.value[field] = amount || undefined;
}

function setSalaryUnit(field: 'salary_currency' | 'salary_period', value: string) {
    if (value) draft.value[field] = value;
    else draft.value = withoutFilter(draft.value, field);
}

const selection = computed(() => searchSelection(draft.value));

function applyOccupations({ categories, subcategories, subcategoryParents }: OccupationSelection) {
    if (subcategoryParents) emit('parents', subcategoryParents);
    draft.value = withOccupations(draft.value, categories, subcategories);
    emit('apply', selection.value);
}

watch(selection, (next) => emit('draft', next));
</script>

<template>
    <UiForm ref="filterForm" :validation-route="validationRoute ?? 'legacy.jobs.index'" :validation-values="draft" :id="jobSearchFilterFormId" class="job-filter-form" :data-drawer="externalSubmit || undefined" :aria-label="t('home.search.filters')"
        @submit="emit('apply', selection)" @invalid.capture="focusInvalidField">
        <div class="job-filter-action py-3">
            <OccupationPicker id="category" multiple filter :category="categoryIds" :subcategory="branchIds"
                @resolved="resolveOccupations" @apply="applyOccupations" />
            <FormError v-for="field in ['category_id', 'subcategory_id', 'category_ids', 'subcategory_ids'] as const" :key="field" :messages="fieldError(field)" />
        </div>
        <UiAccordion v-model="openGroups" :items="groups" class="job-filter-accordion" multiple>
            <template #title="{ item }">
                <span class="flex min-w-0 flex-1 items-center gap-2">
                    <UiIcon :name="(item as AccordionGroup).icon" size="navigation" class="text-primary" />
                    <span class="min-w-0 flex-1 wrap-anywhere">{{ (item as AccordionGroup).label }}</span>
                    <UiBadge v-if="(item as AccordionGroup).count" size="sm" variant="info" aria-hidden="true">{{ (item as AccordionGroup).count }}</UiBadge>
                </span>
            </template>
            <template #basics>
                <div class="job-filter-fields" data-filter-group="basics">
                    <JobSearchCatalog v-model:employment="employment" v-model:mode="mode"
                        :errors="{ employment: fieldError('employment_type'), mode: fieldError('work_mode') }" @selection="setCatalog" />
                    <FormField icon="calendar" id="job-search-schedule" name="schedule_type" :label="t(fieldLabels.schedule_type)" :error="fieldError('schedule_type')">
                        <FormSelect v-model="draft.schedule_type" :options="schedules" :placeholder="t('jobs.ui.any')" />
                    </FormField>
                    <FormField v-if="contractOptions.length || draft.contract_type" icon="document" id="job-search-contract" name="contract_type" :label="t(fieldLabels.contract_type)" :error="fieldError('contract_type')">
                        <FormSelect v-model="draft.contract_type" :options="contractOptions" :placeholder="t('jobs.ui.any')" />
                    </FormField>
                    <FormField v-for="{ field, icon } in workingTime" :key="field" :icon="icon" :id="'job-search-' + field"
                        :name="field" :label="t(fieldLabels[field])" :error="fieldError(field)">
                        <FormInput v-model="draft[field]" inputmode="numeric" pattern="[0-9]+" />
                    </FormField>
                    <JobFilterLookup :model-value="draft.profession_id" @selection="chooseProfession" :parent-id="branchParent" id="job-search-profession" name="profession_id" kind="professions" :label="t(fieldLabels.profession_id)"
                        :error="fieldError('profession_id')" @label="recordLabel('profession_id', $event)" />
                    <JobFilterLookup v-if="draft.profession_id || draft.specialization_id" v-model="draft.specialization_id"
                        id="job-search-specialization" name="specialization_id" kind="positions" :parent-id="Number(draft.profession_id) || null"
                        :label="t(fieldLabels.specialization_id)" :error="fieldError('specialization_id')" @label="recordLabel('specialization_id', $event)" />
                    <JobFilterLookup v-model="draft.company_id" id="job-search-company" name="company_id" kind="companies" :label="t(fieldLabels.company_id)"
                        :error="fieldError('company_id')" @label="recordLabel('company_id', $event)" />
                </div>
            </template>
            <template #occupations>
                <div class="job-filter-fields" data-filter-group="occupations">
                    <p class="text-sm text-secondary">{{ t('jobs.search.occupationGroupsHint') }}</p>
                    <FormField v-for="{ field, primary, kind } in taxonomyFields.filter(item => item.kind === 'professions')" :key="field" :name="field" :id="'job-search-' + field"
                        :icon="fieldIcon(kind, 'search')" :label="t(fieldLabels[field])" :error="fieldError(field)">
                        <FormReferenceLookup multiple :model-value="draft[field] ?? []" :kind="kind" :exclude="draft[primary] ? [draft[primary]] : []"
                            @update:model-value="draft[field] = Array.isArray($event) ? $event : []" @labels="groupLabels[field] = $event" />
                    </FormField>
                </div>
            </template>
            <template #location>
                <div class="job-filter-fields" data-filter-group="location">
                    <FormLocationSelect id="job-search-location" v-if="locationOpen || draft.country_code || draft.city_id || draft.region_id" :model-value="location"
                        :aria-label="t('geography.location')" :aria-invalid="locationErrors.length ? 'true' : undefined"
                        :aria-describedby="locationErrors.length ? errorId('location') : undefined" @update:model-value="updateLocation" @selection-change="resolveLocation" />
                    <FormError :id="errorId('location')" :messages="locationErrors" />
                    <FormField icon="location" id="job-search-radius" name="radius_km" :label="t(fieldLabels.radius_km)" :description="t('jobs.search.radiusHint')" :error="fieldError('radius_km')">
                        <FormInput v-model="draft.radius_km" :disabled="!hasCoordinates" inputmode="numeric" pattern="[0-9]{1,3}" maxlength="3" />
                    </FormField>
                    <FormCheckbox :icon="fieldIcon(field)" v-for="field in ['relocation', 'visa_sponsorship', 'business_travel_required'] as const" :key="field" :model-value="Boolean(draft[field])"
                        :label="t(fieldLabels[field])" @update:model-value="toggleFlag(field, $event)" />
                </div>
            </template>
            <template #salary>
                <div class="job-filter-fields" data-filter-group="salary">
                    <FormField icon="salary" id="job-search-pay-model" name="salary_type" :label="t(fieldLabels.salary_type)" :error="fieldError('salary_type')">
                        <FormSelect v-model="draft.salary_type" :options="salaryTypes" :placeholder="t('jobs.ui.any')" />
                    </FormField>
                    <FormField icon="currency" id="job-search-currency" name="salary_currency" :label="t(fieldLabels.salary_currency)"
                        :required="Boolean(draft.salary_min || draft.salary_max)" :loading="currencies.loading.value"
                        :error="currencies.error.value ? [t('common.reference.unavailable'), ...fieldError('salary_currency')] : fieldError('salary_currency')">
                        <FormSelect :model-value="draft.salary_currency ?? ''" :options="currencyOptions" :placeholder="t('jobs.ui.any')"
                            @update:model-value="setSalaryUnit('salary_currency', $event)" />
                        <UiButton v-if="currencies.error.value" icon="refresh" type="button" size="sm" variant="secondary"
                            @click="currencies.reload">{{ t('common.retry') }}</UiButton>
                    </FormField>
                    <FormField icon="calendar" id="job-search-period" name="salary_period" :label="t(fieldLabels.salary_period)" :required="Boolean(draft.salary_min || draft.salary_max)" :error="fieldError('salary_period')">
                        <FormSelect :model-value="draft.salary_period ?? ''" :options="periods" :placeholder="t('jobs.ui.any')"
                            @update:model-value="setSalaryUnit('salary_period', $event)" />
                    </FormField>
                    <FormField icon="search" v-for="field in ['salary_min', 'salary_max'] as const" :key="field" :id="'job-search-' + field" :name="field" :label="t(fieldLabels[field])" :error="fieldError(field)">
                        <FormCurrencyInput :model-value="draft[field] ?? ''" :currency="draft.salary_currency || defaultSalarySearch.salary_currency"
                            @update:model-value="setAmount(field, $event)"
                            decimal-text maxlength="14" pattern="(?:0|[1-9][0-9]{0,8})(?:[.][0-9]{1,4})?" />
                    </FormField>
                    <FormCheckbox icon="salary" :model-value="Boolean(draft.has_salary)" :label="t(fieldLabels.has_salary)" @update:model-value="toggleFlag('has_salary', $event)" />
                </div>
            </template>
            <template #qualifications>
                <div class="job-filter-fields" data-filter-group="qualifications">
                    <FormCheckbox v-for="{ field, icon } in requirements" :key="field" :icon="icon" :model-value="Boolean(draft[field])"
                        :label="t(fieldLabels[field])" @update:model-value="toggleFlag(field, $event)" />
                    <FormField icon="jobs" id="job-search-experience" name="experience_level" :label="t(fieldLabels.experience_level)" :error="fieldError('experience_level')">
                        <FormSelect v-model="draft.experience_level" :options="experienceOptions" :placeholder="t('jobs.ui.any')" />
                    </FormField>
                    <FormField icon="education" id="job-search-education" name="education_level" :label="t(fieldLabels.education_level)" :error="fieldError('education_level')">
                        <FormSelect v-model="draft.education_level" :options="educationOptions" :placeholder="t('jobs.ui.any')" />
                    </FormField>
                    <FormSkillsSelect v-if="qualificationsOpen || draft.skills?.length" v-model="skillsModel" id="job-search-skills" :label="t(fieldLabels.skills)"
                        :aria-invalid="fieldError('skills').length ? 'true' : undefined" :aria-describedby="fieldError('skills').length ? errorId('skills') : undefined" />
                    <FormError :id="errorId('skills')" :messages="fieldError('skills')" />
                    <FormField icon="certificate" id="job-search-certifications" name="certifications" :label="t(fieldLabels.certifications)" :description="t('jobs.search.multiple')" :error="fieldError('certifications')">
                        <FormReferenceLookup multiple kind="certifications" :model-value="draft.certifications ?? []"
                            @update:model-value="draft.certifications = Array.isArray($event) ? $event : []" @labels="groupLabels.certifications = $event" />
                    </FormField>
                    <FormField icon="languages" id="job-search-languages" name="languages" :label="t(fieldLabels.languages)" :description="t('jobs.search.multiple')" :error="fieldError('languages')">
                        <FormMultiSelect v-model="draft.languages" :options="languageOptions">
                            <template #option="{ option }"><UiFlagLabel :locale="option.value" :label="option.label" /></template>
                        </FormMultiSelect>
                    </FormField>
                    <FormField icon="search" id="job-search-benefits" name="benefits" :label="t(fieldLabels.benefits)" :description="t('jobs.search.multiple')" :error="fieldError('benefits')">
                        <FormMultiSelect v-model="draft.benefits" :options="benefitOptions" :size="4" />
                    </FormField>
                </div>
            </template>
            <template #publication>
                <div class="job-filter-fields" data-filter-group="publication">
                    <FormField icon="calendar" id="job-search-published" name="published_within" :label="t(fieldLabels.published_within)" :error="fieldError('published_within')">
                        <FormSelect v-model="draft.published_within" :options="dates" :placeholder="t('jobs.ui.any')" />
                    </FormField>
                    <FormCheckbox :icon="fieldIcon(field)" v-for="field in ['only_new', 'verified_company', 'internship', 'no_experience'] as const" :key="field" :model-value="Boolean(draft[field])"
                        :label="t(fieldLabels[field])" @update:model-value="toggleFlag(field, $event)" />
                </div>
            </template>
        </UiAccordion>

        <p v-if="experience.error.value || education.error.value || languages.error.value || benefits.error.value || contracts.error.value"
            role="alert" class="px-4 pb-4 text-sm text-danger">{{ t('common.reference.unavailable') }}</p>
        <div v-if="!externalSubmit" class="job-filter-submit sticky bottom-0 layer-sticky border-t border-subtle bg-surface px-4 py-3">
            <UiButton icon="filters" type="submit" class="w-full">{{ t('common.ui.apply-filters') }}</UiButton>
        </div>
    </UiForm>
</template>
