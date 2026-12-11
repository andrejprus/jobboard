<script setup>
import { computed, ref, watch } from 'vue';
import { FormCombobox, FormField, FormInput, FormSelect } from '@/components/forms';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { fetchReferenceOptions, useReferenceOptions } from '@/components/forms/formCatalog';
import { useGeographyLabels } from '@/modules/geography/labels';
import { useLanguageStore } from '@/stores/language';

defineProps({ errors: { type: Object, default: () => ({}) } });

const filters = defineModel('filters', { type: Object, required: true });
const location = defineModel('location', { type: Object, required: true });
const open = defineModel('open', { type: Boolean, default: false });
const language = useLanguageStore();
const { text: t } = language;
const { text: geography } = useGeographyLabels();

const groups = [
    { title: 'candidate.search.professional', fields: {
        profession_code: { label: 'candidate.search.profession', combobox: true },
        headline: { label: 'candidate.profile.headline', maxlength: 150 },
        specialization: { label: 'candidate.profile.specialization', maxlength: 150 },
        skill_level: { label: 'candidate.search.skillLevel', choices: {
            beginner: 'candidate.records.fields.beginner', intermediate: 'candidate.records.fields.intermediate',
            advanced: 'candidate.records.fields.advanced', expert: 'candidate.records.fields.expert',
        } },
        experience_level_code: { label: 'jobForm.ui.career-level', kind: 'experience_levels' },
        qualification: { label: 'candidate.search.qualification', maxlength: 100 },
        experience: { label: 'candidate.search.minimumExperience', type: 'number', min: 0, max: 100, step: 0.1 },
        experience_max: { label: 'candidate.search.maximumExperience', type: 'number', min: 0, max: 100, step: 0.1 },
        education_level_code: { label: 'jobForm.ui.education-level', kind: 'education_levels' },
        education: { label: 'candidate.profile.degreeTitle', maxlength: 150 },
        certificate: { label: 'candidate.search.certificate', maxlength: 150 },
        language_code: { label: 'candidate.settings.language', kind: 'languages' },
        language_level: { label: 'candidate.search.languageLevel', kind: 'language_levels' },
    } },
    { title: 'candidate.search.workPreferences', fields: {
        work_format_code: { label: 'jobForm.ui.work-format', kind: 'work_formats' },
        employment_type_id: { label: 'candidate.profile.employmentType', kind: 'employment_types', native: true },
        available_by: { label: 'candidate.search.availableBy', type: 'date' },
        relocate: { label: 'candidate.search.relocation', boolean: true },
        salary_max: { label: 'candidate.search.salaryBudget', inputmode: 'decimal', maxlength: 16 },
        currency: { label: 'candidate.search.currency', kind: 'currencies' },
        salary_period: { label: 'candidate.search.payPeriod', choices: {
            hourly: 'jobs.search.salary_period.hourly', daily: 'jobs.search.salary_period.daily',
            weekly: 'jobs.search.salary_period.weekly', monthly: 'jobs.search.salary_period.monthly',
            yearly: 'jobs.search.salary_period.yearly',
        } },
    } },
    { title: 'candidate.search.profileDocuments', fields: {
        updated_since: { label: 'candidate.search.updatedSince', type: 'date' },
        has_resume: { label: 'candidate.search.accessibleResume', boolean: true },
        has_portfolio: { label: 'candidate.search.visiblePortfolio', boolean: true },
    } },
];

const catalogOptions = Object.fromEntries(groups.flatMap(({ fields }) => Object.values(fields))
    .flatMap(({ kind, native }) => kind ? [[kind, useReferenceOptions(() => open.value ? kind : null, {
        locale: () => language.current, valueKey: native ? 'id' : 'code',
    })]] : []));
const booleanOptions = computed(() => [
    { value: '1', label: t('candidate.search.yes') }, { value: '0', label: t('candidate.search.no') },
]);
const professionOptions = ref([]);
const professionSearch = ref('');
const selectedProfessionLabel = ref('');
const professionLoading = ref(false);
const professionError = ref(false);
const retry = ref(0);
const catalogError = computed(() => professionError.value || Object.values(catalogOptions).some(({ error }) => error.value));

watch([() => language.current, open, professionSearch, retry], ([locale, expanded, query], _, onCleanup) => {
    if (!expanded) return;
    const request = new AbortController();
    const { signal } = request;
    professionOptions.value = [];
    professionLoading.value = true;
    professionError.value = false;
    const timer = setTimeout(async () => {
        try {
            const choices = await fetchReferenceOptions('professions', { locale, valueKey: 'code', query, maxPages: 1, signal });
            if (!signal.aborted) {
                professionOptions.value = choices;
                const current = choices.find(({ value }) => value === filters.value.profession_code);
                if (current) selectedProfessionLabel.value = current.label;
            }
        } catch {
            if (!signal.aborted) professionError.value = true;
        } finally {
            if (!signal.aborted) professionLoading.value = false;
        }
    }, query ? 250 : 0);
    onCleanup(() => {
        clearTimeout(timer);
        request.abort();
    });
}, { immediate: true });

watch([() => filters.value.profession_code, () => language.current, open, retry], async ([code, locale, expanded], [, previousLocale], onCleanup) => {
    if (code == null || code === '') {
        selectedProfessionLabel.value = '';
        professionSearch.value = '';
        return;
    }

    selectedProfessionLabel.value = locale === previousLocale
        ? professionOptions.value.find(({ value }) => value === code)?.label ?? '' : '';
    if (!expanded || selectedProfessionLabel.value) return;

    const request = new AbortController();
    onCleanup(() => request.abort());
    try {
        const choices = await fetchReferenceOptions('professions', { locale, valueKey: 'code', query: code, signal: request.signal });
        if (!request.signal.aborted) selectedProfessionLabel.value = choices.find(({ value }) => value === code)?.label ?? '';
    } catch {
        if (!request.signal.aborted) professionError.value = true;
    }
}, { immediate: true });

function options(filter) {
    if (filter.boolean) return booleanOptions.value;
    if (filter.choices) return Object.entries(filter.choices).map(([value, key]) => ({ value, label: t(key) }));
    const rows = catalogOptions[filter.kind].options.value;
    if (filter.kind === 'language_levels') return rows.map((row) => ({
        ...row, value: row.value === 'native' ? 'native' : row.value.toUpperCase(),
    }));
    return rows;
}

function reloadCatalogs() {
    Object.values(catalogOptions).filter(({ error }) => error.value).forEach(({ reload }) => reload());
    if (professionError.value) retry.value++;
}
</script>

<template>
  <details :open="open" @toggle="open = $event.target.open">
    <summary class="min-h-11 cursor-pointer wrap-anywhere py-2 font-semibold text-strong">
      <UiIcon name="advanced-search" size="inline" class="me-1 inline" />
      {{ t('candidate.ui.advanced-filters') }}
    </summary>
    <div v-if="open" class="mt-4 grid min-w-0 gap-6">
      <div v-if="catalogError" class="flex flex-wrap items-center gap-2" role="status">
        <p class="text-sm text-danger">{{ t('common.reference.unavailable') }}</p>
        <UiButton icon="refresh" variant="secondary" size="sm" @click="reloadCatalogs">{{ t('jobs.search.retry') }}</UiButton>
      </div>
      <div>
        <FormLocationSelect v-model="location" id="candidate-search-location" :label="geography('location')" />
        <p v-for="field in ['country_code', 'region_id', 'city_id'].filter((key) => errors[key])" :key="field" class="text-sm text-danger">{{ errors[field][0] }}</p>
      </div>
      <fieldset v-for="group in groups" :key="group.title" class="min-w-0 border-t border-subtle pt-3">
        <legend class="pe-2 text-sm font-semibold text-strong"><UiIcon name="document" class="me-1" decorative /> {{ t(group.title) }}</legend>
        <div class="grid min-w-0 gap-3 sm:grid-cols-2 xl:grid-cols-1">
          <FormField v-for="(filter, name) in group.fields" :id="String(name)" :key="name" :name="name" :label="t(filter.label)"
            :error="errors[name]" :description="name === 'salary_period' ? t('candidate.search.payPeriodHint') : undefined">
            <FormCombobox v-if="filter.combobox" v-model="filters[name]" :options="professionOptions"
              :selected-label="selectedProfessionLabel || filters[name]" :filter="false" :maxlength="100" clearable
              :empty-message="professionLoading ? t('common.ui.loading') : undefined"
              @search="professionSearch = $event.trim()" @select="selectedProfessionLabel = $event.label" />
            <FormSelect v-else-if="filter.kind || filter.choices || filter.boolean" v-model="filters[name]" :options="options(filter)"
              :placeholder="t('candidate.search.any')" :loading="catalogOptions[filter.kind]?.loading.value" />
            <FormInput v-else v-model="filters[name]" :type="filter.type ?? 'text'" :min="filter.min" :max="filter.max"
              :step="filter.step" :inputmode="filter.inputmode" :maxlength="filter.maxlength" />
          </FormField>
        </div>
      </fieldset>
    </div>
  </details>
</template>
