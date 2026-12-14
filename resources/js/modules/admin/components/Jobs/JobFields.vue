<script setup>
import { defineAsyncComponent, watch } from 'vue';
import { FormField, FormGroup, FormInput, FormSelect, FormTextarea } from '@/components/forms';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import AdminCatalogLookup from '../AdminCatalogLookup.vue';
import { completeValues } from './fields';

const JobFullFields = defineAsyncComponent(() => import('./JobFullFields.vue'));
defineProps({ creating: Boolean, errors: { type: Object, required: true }, types: Array });
const fields = defineModel({ type: Object, required: true });
const { text: t } = useLanguageStore();

watch(() => fields.value.company_id, () => {
    if (fields.value.form) Object.assign(fields.value.form, { recruiter_id: null, department_id: null, company_office_id: null });
});
</script>

<template>
    <FormGroup icon="jobs" :legend="t('common.ui.vacancy')" class="ui-editor-group ui-editor-grid">
        <FormField v-if="creating" class="ui-editor-wide" icon="companies" name="company_id"
            :label="t('navigation.employer.section.company')" required :error="errors.company_id">
            <AdminCatalogLookup v-model="fields.company_id" />
        </FormField>
        <JobFullFields v-if="fields.form" v-model="fields" :errors="errors" />
        <template v-else>
            <UiButton class="justify-self-start ui-editor-wide" variant="secondary" icon="edit"
                :disabled="!fields.company_id" data-test="job-full-form" @click="fields = completeValues(fields)">
                {{ t('admin.catalog.jobFullForm') }}
            </UiButton>
            <FormField icon="jobs" class="ui-editor-wide" name="title" :label="t('common.ui.title')" required :error="errors.title">
                <FormInput v-model.trim="fields.title" maxlength="255" />
            </FormField>
            <FormField icon="category" name="category_id" :label="t('common.ui.category')" required :error="errors.category_id">
                <OccupationPicker category-only :category="fields.category_id" required
                    @apply="fields.category_id = Number($event.categories[0]) || null" />
            </FormField>
            <FormField icon="jobs" name="job_type_id" :label="t('candidate.profile.employmentType')" required :error="errors.job_type_id">
                <FormSelect v-model="fields.job_type_id" :options="types" :empty-value="null" :placeholder="t('candidate.search.select')" />
            </FormField>
            <FormField icon="location" name="location" :label="t('common.ui.location')" required :error="errors.location">
                <FormInput v-model.trim="fields.location" maxlength="255" />
            </FormField>
            <FormField icon="salary" name="salary_range" :label="t('admin.record.fields.salary')" :error="errors.salary_range">
                <FormInput v-model.trim="fields.salary_range" maxlength="255" />
            </FormField>
            <FormField class="ui-editor-wide" icon="document" name="description" :label="t('editor.referenceDescription')" required :error="errors.description">
                <FormTextarea v-model="fields.description" rows="6" maxlength="30000" />
            </FormField>
        </template>
    </FormGroup>
</template>
