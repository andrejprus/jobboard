<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import { createJobDepartment, loadJobEditorChoicePage } from '@/modules/jobs/api';
import { computed, onScopeDispose, ref } from 'vue';
import { FormAutocomplete, FormInput, FormNumberInput, FormSelect } from '@/components/forms';
import { UiButton, UiDisclosure, UiHeading, UiIcon } from '@/components/ui';
import { errorMessage } from '@/localization/apiErrors';
import { JobWorkMode } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { useProfessionalSuggestions } from '@/components/forms/useProfessionalSuggestions';
import JobField from '@/components/jobs/JobField.vue';
import JobCategorySelector from './JobCategorySelector.vue';
import ProfessionSuggestionForm from '../ProfessionSuggestionForm.vue';
import { canonicalWorkMode, enumRows, optionRows, workModeRows } from '../../schemas/jobFormFields';
import { onSiteWorkFormatCode } from '../../utils/jobPresentation';

const props = defineProps({
    form: { type: Object, required: true },
    options: { type: Object, required: true },
    errors: { type: Object, required: true },
    params: { type: Object, required: true },
});
const emit = defineEmits(['occupation-change']);
const { loadTitles, titleScope } = useProfessionalSuggestions({ filters: () => props.form });
const choices = computed(() => props.options.references);
const mode = computed({
    get: () => canonicalWorkMode(props.form.work_format) ?? props.form.work_format,
    set: (value) => { props.form.work_format = value === JobWorkMode.Office ? onSiteWorkFormatCode : value; },
});
const { text: t } = useLanguageStore();
const departmentName = ref('');
const adding = ref(false);
const departmentError = ref('');
const loadingOptions = ref(false);
const optionsError = ref(false);
const optionRequest = new AbortController();
onScopeDispose(() => optionRequest.abort());

function chooseTaxonomy(changes) {
    const changed = 'profession_id' in changes && props.form.profession_id !== changes.profession_id;
    Object.assign(props.form, changes);
    if (changed) emit('occupation-change');
}

async function loadOptions() {
    if (loadingOptions.value || !props.options.next_page) return;
    loadingOptions.value = true;
    optionsError.value = false;
    const options = props.options;
    const signal = optionRequest.signal;
    try {
        const { data } = await loadJobEditorChoicePage({
            signal, params: { company_id: options.company.id, page: options.next_page },
        });
        if (signal.aborted) return;
        for (const key of ['departments', 'recruiters']) {
            const existing = new Set(options[key].map(({ id }) => id));
            options[key].push(...data[key].filter(({ id }) => !existing.has(id)));
        }
        options.next_page = data.next_page;
    } catch {
        if (!signal.aborted) optionsError.value = true;
    } finally {
        loadingOptions.value = false;
    }
}

async function addDepartment() {
    if (adding.value) return;
    adding.value = true;
    departmentError.value = '';
    try {
        const { data } = await createJobDepartment({ name: departmentName.value }, { params: props.params });
        props.options.departments.push(data);
        props.form.department_id = data.id;
        departmentName.value = '';
    } catch (reason) {
        departmentError.value = errorMessage(reason, t('errors.saveFailed'));
    } finally {
        adding.value = false;
    }
}
</script>

<template>
  <section class="ui-editor-form">
    <UiHeading as="h2" class="ui-editor-heading"><UiIcon name="jobs" decorative />{{ t('common.ui.vacancy-details') }}</UiHeading>
    <JobField v-model="form.title" name="title" :control="FormAutocomplete" icon="jobs" :load-suggestions="loadTitles" :context-key="titleScope"
        :label="t('jobForm.ui.job-title')" :errors="errors" :minlength="3" :maxlength="150" required />
    <JobCategorySelector :form="form" :categories="choices.categories" :errors="errors" @change="chooseTaxonomy" />
    <ProfessionSuggestionForm v-if="options.company?.id" :key="options.company.id" :company-id="options.company.id"
        :category-id="form.category_id" :subcategory-id="form.subcategory_id" />
    <UiRegion class="ui-editor-grid">
      <JobField v-model="form.job_type_id" name="job_type_id" :label="t('jobForm.ui.employment-type')" :errors="errors"
        searchable :control="FormSelect" :options="optionRows(choices.employment_types)" required />
      <JobField v-model="form.language" name="language" :label="t('jobForm.ui.vacancy-language')" :errors="errors"
        :control="FormSelect" flag-kind="language" :options="optionRows(choices.languages, 'code')" required />
      <JobField v-model="mode" name="work_format" :label="t('jobForm.ui.work-format')" :errors="errors"
        :control="FormSelect" :options="workModeRows(choices.work_formats, form.work_format)" required />
      <JobField v-model="form.career_level" name="career_level" :label="t('jobForm.ui.career-level')" :errors="errors"
        searchable :control="FormSelect" :options="optionRows(choices.experience_levels, 'code', form.career_level)" required />
      <JobField v-model="form.openings" name="openings" :label="t('jobForm.ui.open-positions')" :errors="errors"
        :control="FormNumberInput" :min="1" :max="65535" :step="1" required />
      <JobField v-model="form.priority" name="priority" :label="t('jobForm.ui.recruitment-priority')" :errors="errors"
        :control="FormSelect" :options="enumRows(options.priorities, t, 'common.priority.')" required />
      <JobField v-model="form.department_id" name="department_id" :label="t('jobForm.ui.department')" :errors="errors"
        searchable :control="FormSelect" :options="optionRows(options.departments)" />
      <JobField v-model="form.recruiter_id" name="recruiter_id" :label="t('common.ui.responsible-recruiter')" :errors="errors"
        searchable :control="FormSelect" :options="optionRows(options.recruiters)" />
    </UiRegion>

    <div v-if="options.next_page">
      <UiButton icon="forward" variant="secondary" :loading="loadingOptions" @click="loadOptions">
        {{ t('jobForm.moreCompanyOptions') }}
      </UiButton>
      <p v-if="optionsError" class="mt-2 text-sm text-danger" role="alert">{{ t('jobForm.companyOptionsUnavailable') }}</p>
    </div>

    <UiDisclosure v-if="options.can_manage_departments" icon="list-tree" :summary="t('jobForm.ui.add-a-company-department')">
      <div class="mt-3 flex flex-wrap items-end gap-3">
        <JobField v-model="departmentName" name="new_department" :label="t('jobForm.ui.department-name')" :control="FormInput" :maxlength="120" />
        <UiButton icon="add" variant="secondary" :disabled="departmentName.trim().length < 2" :loading="adding" @click="addDepartment">{{ t('jobForm.ui.add-department') }}</UiButton>
      </div>
      <p v-if="departmentError" class="mt-2 text-sm text-danger" role="alert">{{ departmentError }}</p>
    </UiDisclosure>
  </section>
</template>
