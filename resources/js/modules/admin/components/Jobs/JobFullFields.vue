<script setup>
import { computed, onScopeDispose, provide, ref, shallowRef, watch } from 'vue';
import { FormField, FormInput } from '@/components/forms';
import UiAccordion from '@/components/ui/UiAccordion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiErrorState from '@/components/feedback/UiErrorState.vue';
import { audienceAdminJobsFormOptions } from '@/generated/apiRoutes';
import { useLanguageStore } from '@/stores/language';
import { jobFieldActionsKey } from '@/modules/jobs/schemas/jobFieldActions';
import { fieldStage, steps } from '@/modules/jobs/schemas/jobFormFields';
import JobApplication from '@/modules/jobs/components/editor/JobApplication.vue';
import JobBasics from '@/modules/jobs/components/editor/JobBasics.vue';
import JobCompensation from '@/modules/jobs/components/editor/JobCompensation.vue';
import JobConditions from '@/modules/jobs/components/editor/JobConditions.vue';
import JobDescription from '@/modules/jobs/components/editor/JobDescription.vue';
import JobQualifications from '@/modules/jobs/components/editor/JobQualifications.vue';
import { listCatalog } from '../../api';

const props = defineProps({ errors: { type: Object, required: true } });
const fields = defineModel({ type: Object, required: true });
const language = useLanguageStore();
const { text: t } = language;
const form = computed(() => fields.value.form);
const options = shallowRef(null);
const pending = ref(false);
const failed = ref(false);
const nextPage = ref(null);
const review = ref(false);
const open = ref(['basics']);
const sections = computed(() => steps.filter(step => step.value !== 'preview')
    .map(step => ({ id: step.value, label: t(step.labelKey), icon: step.icon })));
const issues = computed(() => Object.fromEntries(Object.entries(props.errors).map(([field, messages]) =>
    [field.replace(/^form\./, ''), messages])));
provide(jobFieldActionsKey, computed(() => options.value?.field_actions));
watch(issues, errors => {
    const affected = Object.keys(errors).map(field => field === 'salary_range' ? 'location' : fieldStage(field));
    open.value = [...new Set([...open.value, ...affected])];
});

let request;
watch([() => fields.value.company_id, () => language.current], () => {
    request?.abort();
    fields.value.optionsReady = false;
    options.value = null;
    nextPage.value = null;
    failed.value = false;
    if (fields.value.company_id) load();
}, { immediate: true });

onScopeDispose(() => request?.abort());

async function load() {
    const controller = request = new AbortController();
    const { department_id, recruiter_id, company_office_id } = form.value;
    pending.value = true;
    failed.value = false;
    try {
        const { data } = await listCatalog(audienceAdminJobsFormOptions(), {
            params: { company_id: fields.value.company_id, department_id: department_id || undefined,
                company_office_id: company_office_id || undefined,
                recruiter_id: recruiter_id || undefined, page: nextPage.value || 1, locale: language.current },
            signal: controller.signal, cache: false,
        });
        if (controller.signal.aborted) return;
        // Only offer the actions served by the administrator's routes. Company
        // suggestions and department creation belong to the employer editor.
        const { company, next_page, ...choices } = data;
        if (Number(company.id) !== Number(fields.value.company_id)) throw new Error();
        for (const [key, selected] of [['departments', 'selected_department'], ['recruiters', 'selected_recruiter'], ['company_offices']]) {
            const rows = [...(options.value?.[key] ?? []), ...(choices[key] ?? []), selected && choices[selected]].filter(Boolean);
            choices[key] = [...new Map(rows.map(row => [row.id, row])).values()];
        }
        nextPage.value = next_page;
        options.value = { ...choices, can_manage_departments: false };
        fields.value.optionsReady = true;
    } catch {
        if (!controller.signal.aborted) failed.value = true;
    } finally {
        if (controller === request) pending.value = false;
    }
}
</script>

<template>
    <div v-if="fields.company_id" class="grid min-w-0 gap-4 sm:col-span-2" data-test="job-full-fields">
        <UiLoadingState v-if="pending && !options" layout="form" :label="t('jobForm.ui.opening-vacancy-editor')" />
        <UiErrorState v-if="failed" :title="t('jobForm.companyOptionsUnavailable')" :action-label="t('common.retry')" @retry="load" />
        <UiAccordion v-if="options" v-model="open" multiple :items="sections">
            <template #title="{ item }"><UiIcon :name="item.icon" size="inline" /> {{ item.label }}</template>
            <template #basics>
                <JobBasics :form="form" :options="options" :params="{}" :errors="issues"
                    @occupation-change="review = Boolean(form.required_skill_ids.length || form.preferred_skill_ids.length)" />
            </template>
            <template #description>
                <JobDescription :form="form" :options="options" :errors="issues" @change="Object.assign(form, $event)" />
            </template>
            <template #location>
                <JobCompensation :form="form" :options="options" :errors="issues" />
                <FormField v-if="form.salary.visible && form.salary.min == null && form.salary.max == null" class="mt-4"
                    icon="salary" name="salary_range" :label="t('admin.record.fields.salary')" :error="issues.salary_range">
                    <FormInput v-model.trim="fields.salary_range" maxlength="255" />
                </FormField>
            </template>
            <template #qualifications>
                <JobQualifications v-model:selected-skills="fields.skills" :form="form" :options="options" :errors="issues"
                    :review-skills="review" @update:selected-skills="review = false" />
            </template>
            <template #conditions><JobConditions :form="form" :options="options" :errors="issues" /></template>
            <template #application><JobApplication :form="form" :options="options" :errors="issues" /></template>
        </UiAccordion>
        <UiButton v-if="nextPage" class="justify-self-start" variant="secondary" icon="forward" :loading="pending" @click="load">
            {{ t('jobForm.moreCompanyOptions') }} · {{ t('company.management.vacancyOffice') }}
        </UiButton>
    </div>
</template>
