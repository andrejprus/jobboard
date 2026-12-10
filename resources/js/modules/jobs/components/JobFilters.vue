<script setup lang="ts">
import { computed, ref, watch, watchEffect } from 'vue';
import { loadReferencePage } from '@/api/references';
import { JobDateFilter } from '@/generated/enums';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormSkillsSelect from '@/components/forms/FormSkillsSelect.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import JobFilterLookup from './JobFilterLookup.vue';
import JobSearchCatalog from '@/components/jobs/JobSearchCatalog.vue';
import { fieldLabels, flagFilters, isSalarySort, listFilters, payPeriods, scalarFilters, withoutFilter, type FilterLabels, type FlagFilter, type SearchSelection } from '../utils/searchFilters';

const props = defineProps<{ filters: SearchSelection }>();
const emit = defineEmits<{ apply: [filters: SearchSelection]; labels: [labels: FilterLabels] }>();
const language = useLanguageStore();
const { text: t } = language;
const locale = () => language.current;
const draft = ref<SearchSelection>({ ...props.filters });
const parentId = ref<number | null>(null);
const advanced = ref(false);
const salaryOpen = ref(false);
const labels = ref<FilterLabels>({});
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
const currencies = catalog(() => salaryOpen.value || Boolean(draft.value.salary_currency), 'currencies');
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

watch(() => props.filters, (next) => {
    draft.value = { ...next };
    if (!next.salary_currency || !next.salary_period) salaryOpen.value ||= Boolean(next.salary_min || next.salary_max || isSalarySort(next.sort));
}, { immediate: true });

watch([storedSkills, locale], async ([serialized], _, onCleanup) => {
    const ids = serialized ? serialized.split(',') : [];
    const available = new Map(skills.value.map((skill) => [String(skill.id), skill]));
    skills.value = ids.map((id) => available.get(id) ?? { id: Number(id), name: id });
    if (!ids.some((id) => !available.has(id))) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        const { data } = await loadReferencePage('skills', { params: { ids, per_page: 20, locale: locale() }, signal: controller.signal });
        if (controller.signal.aborted) return;
        const names = new Map(data.data.map((skill) => [skill.id, skill.name]));
        skills.value = skills.value.map((skill) => ({ ...skill, name: names.get(skill.id) ?? skill.name }));
    } catch {
        // IDs remain removable even when the reference lookup is unavailable.
    }
}, { immediate: true });

watchEffect(() => {
    const next = { ...labels.value };
    const displayed = [
        ['salary_currency', currencyOptions.value],
        ['experience_level', experienceOptions.value], ['education_level', educationOptions.value],
    ] as const;
    for (const [field, options] of displayed) {
        next[field] = options.find((option) => option.value === draft.value[field])?.label;
    }
    for (const language of languageOptions.value) next[`languages:${language.value}`] = language.label;
    for (const benefit of benefitOptions.value) next[`benefits:${benefit.value}`] = benefit.label;
    for (const skill of skills.value) next[`skills:${skill.id}`] = skill.name;
    emit('labels', next);
});

function setCatalog(selection: { parentId: number | null; category?: string; employment?: string; mode?: string }) {
    parentId.value = selection.parentId;
    Object.assign(labels.value, { category_id: selection.category, employment_type: selection.employment, work_mode: selection.mode });
}

function updateLocation(selection: { country: string | null; region: number | null; city: number | null }) {
    if (normalized(selection.city) !== draft.value.city_id) draft.value.radius_km = undefined;
    Object.assign(draft.value, {
        country_code: normalized(selection.country), region_id: normalized(selection.region), city_id: normalized(selection.city),
        country: undefined, city: undefined, location: undefined,
    });
}

function toggleFlag(field: FlagFilter, enabled: boolean) {
    draft.value[field] = enabled ? '1' : undefined;
}

function setSalaryUnit(field: 'salary_currency' | 'salary_period', value: string) {
    if (value) draft.value[field] = value;
    else draft.value = withoutFilter(draft.value, field);
}

function apply() {
    const selection: SearchSelection = {};
    for (const field of scalarFilters) if (draft.value[field]?.trim()) selection[field] = draft.value[field]?.trim();
    for (const field of listFilters) if (draft.value[field]?.length) selection[field] = draft.value[field];
    for (const field of flagFilters) if (draft.value[field]) selection[field] = '1';
    if (draft.value.sort) selection.sort = draft.value.sort;
    emit('apply', selection);
}
</script>

<template>
    <form class="job-filter-form" :aria-label="t('home.search.filters')" @submit.prevent="apply">
        <div class="job-filter-group">
            <JobSearchCatalog v-model:category="category" v-model:employment="employment" v-model:mode="mode" @selection="setCatalog" />
            <JobFilterLookup v-if="!draft.category_id || parentId || draft.subcategory_id"
                v-model="draft.subcategory_id" id="job-search-subcategory" kind="subcategories" :parent-id="parentId"
                :label="t(fieldLabels.subcategory_id)" @label="labels.subcategory_id = $event" />
            <JobFilterLookup v-model="draft.profession_id" id="job-search-profession" kind="professions" :label="t(fieldLabels.profession_id)"
                @label="labels.profession_id = $event" />
            <JobFilterLookup v-model="draft.company_id" id="job-search-company" kind="companies" :label="t(fieldLabels.company_id)"
                @label="labels.company_id = $event" />
        </div>

        <details class="job-filter-group" :open="Boolean(draft.country_code || draft.radius_km)">
            <summary>{{ t('geography.location') }}</summary>
            <div class="job-filter-group-fields">
                <FormLocationSelect :model-value="location" :label="t('geography.location')" @update:model-value="updateLocation"
                    @selection-change="labels.country_code = $event.country?.name; labels.region_id = $event.region?.name; labels.city_id = $event.city?.name" />
                <FormField id="job-search-radius" :label="t(fieldLabels.radius_km)" :description="t('jobs.search.radiusHint')">
                    <FormInput v-model="draft.radius_km" :disabled="!draft.city_id" inputmode="numeric" pattern="[0-9]{1,3}" maxlength="3" />
                </FormField>
                <FormCheckbox v-for="field in ['relocation', 'visa_sponsorship'] as const" :key="field" :model-value="Boolean(draft[field])"
                    :label="t(fieldLabels[field])" @update:model-value="toggleFlag(field, $event)" />
            </div>
        </details>

        <details class="job-filter-group" :open="salaryOpen || Boolean(draft.salary_currency || draft.salary_period || draft.has_salary || draft.salary_min || draft.salary_max)"
            @toggle="salaryOpen = ($event.target as HTMLDetailsElement).open">
            <summary>{{ t('jobForm.ui.salary') }}</summary>
            <div class="job-filter-group-fields">
                <FormField id="job-search-currency" :label="t(fieldLabels.salary_currency)" :required="Boolean(draft.salary_min || draft.salary_max)">
                    <FormSelect :model-value="draft.salary_currency ?? ''" :options="currencyOptions" :placeholder="t('jobs.ui.any')"
                        @update:model-value="setSalaryUnit('salary_currency', $event)" />
                </FormField>
                <FormField id="job-search-period" :label="t(fieldLabels.salary_period)" :required="Boolean(draft.salary_min || draft.salary_max)">
                    <FormSelect :model-value="draft.salary_period ?? ''" :options="periods" :placeholder="t('jobs.ui.any')"
                        @update:model-value="setSalaryUnit('salary_period', $event)" />
                </FormField>
                <FormField v-for="field in ['salary_min', 'salary_max'] as const" :key="field" :id="'job-search-' + field" :label="t(fieldLabels[field])">
                    <FormInput v-model="draft[field]" :disabled="!draft.salary_currency || !draft.salary_period"
                        inputmode="decimal" maxlength="14" pattern="(?:0|[1-9][0-9]{0,8})(?:[.][0-9]{1,4})?" />
                </FormField>
                <FormCheckbox :model-value="Boolean(draft.has_salary)" :label="t(fieldLabels.has_salary)" @update:model-value="toggleFlag('has_salary', $event)" />
            </div>
        </details>

        <details class="job-filter-group" :open="advanced || Boolean(draft.experience_level || draft.education_level || draft.skills?.length || draft.languages?.length || draft.benefits?.length)"
            @toggle="advanced = ($event.target as HTMLDetailsElement).open">
            <summary>{{ t('jobs.search.qualifications') }}</summary>
            <div v-if="advanced || draft.experience_level || draft.education_level || draft.skills?.length || draft.languages?.length || draft.benefits?.length" class="job-filter-group-fields">
                <FormField id="job-search-experience" :label="t(fieldLabels.experience_level)">
                    <FormSelect v-model="draft.experience_level" :options="experienceOptions" :placeholder="t('jobs.ui.any')" />
                </FormField>
                <FormField id="job-search-education" :label="t(fieldLabels.education_level)">
                    <FormSelect v-model="draft.education_level" :options="educationOptions" :placeholder="t('jobs.ui.any')" />
                </FormField>
                <FormSkillsSelect v-model="skillsModel" id="job-search-skills" :label="t(fieldLabels.skills)" :max-skills="20" />
                <FormField id="job-search-languages" :label="t(fieldLabels.languages)" :description="t('jobs.search.multiple')">
                    <FormMultiSelect v-model="draft.languages" :options="languageOptions" :size="4" />
                </FormField>
                <FormField id="job-search-benefits" :label="t(fieldLabels.benefits)" :description="t('jobs.search.multiple')">
                    <FormMultiSelect v-model="draft.benefits" :options="benefitOptions" :size="4" />
                </FormField>
            </div>
        </details>

        <details class="job-filter-group" :open="Boolean(draft.published_within || draft.only_new || draft.verified_company || draft.internship || draft.no_experience)">
            <summary>{{ t('jobs.search.moreFilters') }}</summary>
            <div class="job-filter-group-fields">
                <FormField id="job-search-published" :label="t(fieldLabels.published_within)">
                    <FormSelect v-model="draft.published_within" :options="dates" :placeholder="t('jobs.ui.any')" />
                </FormField>
                <FormCheckbox v-for="field in ['only_new', 'verified_company', 'internship', 'no_experience'] as const" :key="field" :model-value="Boolean(draft[field])"
                    :label="t(fieldLabels[field])" @update:model-value="toggleFlag(field, $event)" />
            </div>
        </details>

        <p v-if="experience.error.value || education.error.value || currencies.error.value || languages.error.value || benefits.error.value"
            role="alert" class="text-sm text-danger">{{ t('common.reference.unavailable') }}</p>
        <UiButton type="submit" class="w-full">{{ t('common.ui.apply-filters') }}</UiButton>
    </form>
</template>
