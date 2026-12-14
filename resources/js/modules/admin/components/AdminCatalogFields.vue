<script setup>
import { computed } from 'vue';
import { FormField, FormInput, FormSelect, FormTextarea } from '@/components/forms';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import { useLanguageStore } from '@/stores/language';
import AdminCatalogLookup from './AdminCatalogLookup.vue';

const props = defineProps({
    kind: { type: String, required: true },
    creating: Boolean,
    errors: { type: Object, required: true },
    types: Array,
});
const form = defineModel({ type: Object, required: true });
const { text: t } = useLanguageStore();
const roles = computed(() => [
    { value: 'candidate', label: t('common.ui.candidate'), icon: 'candidate' },
    { value: 'employer', label: t('common.ui.employer'), icon: 'companies' },
]);
const account = computed(() => props.kind === 'users' || props.kind === 'candidates');
</script>

<template>
  <div class="grid min-w-0 gap-4 sm:grid-cols-2">
    <template v-if="account">
      <FormField icon="profile" name="first_name" :label="t('common.firstName')" required :error="errors.first_name">
        <FormInput v-model.trim="form.first_name" maxlength="100" />
      </FormField>
      <FormField icon="profile" name="last_name" :label="t('common.lastName')" required :error="errors.last_name">
        <FormInput v-model.trim="form.last_name" maxlength="100" />
      </FormField>
      <FormField v-if="creating" icon="email" name="email" :label="t('common.ui.email')" required :error="errors.email">
        <FormInput v-model.trim="form.email" type="email" maxlength="255" />
      </FormField>
      <FormField v-if="creating && kind === 'users'" icon="profile" name="role" :label="t('common.ui.role')" required :error="errors.role">
        <FormSelect v-model="form.role" :options="roles" />
      </FormField>
    </template>
    <template v-else-if="kind === 'companies'">
      <FormField v-if="creating" class="sm:col-span-2" icon="profile" name="owner_id" :label="t('admin.record.fields.owner')" required :error="errors.owner_id">
        <AdminCatalogLookup v-model="form.owner_id" owners />
      </FormField>
      <FormField icon="companies" name="name" :label="t('auth.companyName')" required :error="errors.name">
        <FormInput v-model.trim="form.name" minlength="2" maxlength="200" />
      </FormField>
      <FormField icon="link" name="website" :label="t('company.editor.field.website')" :error="errors.website">
        <FormInput v-model.trim="form.website" type="url" maxlength="255" />
      </FormField>
    </template>
    <template v-else-if="kind === 'jobs'">
      <FormField v-if="creating" class="sm:col-span-2" icon="companies" name="company_id"
        :label="t('navigation.employer.section.company')" required :error="errors.company_id">
        <AdminCatalogLookup v-model="form.company_id" />
      </FormField>
      <FormField icon="jobs" class="sm:col-span-2" name="title" :label="t('common.ui.title')" required :error="errors.title">
        <FormInput v-model.trim="form.title" maxlength="255" />
      </FormField>
      <FormField icon="category" name="category_id" :label="t('common.ui.category')" required :error="errors.category_id">
        <OccupationPicker category-only :category="form.category_id" required
          @apply="form.category_id = Number($event.categories[0]) || null" />
      </FormField>
      <FormField icon="jobs" name="job_type_id" :label="t('candidate.profile.employmentType')" required :error="errors.job_type_id">
        <FormSelect v-model="form.job_type_id" :options="types" :empty-value="null" :placeholder="t('candidate.search.select')" />
      </FormField>
      <FormField icon="location" name="location" :label="t('common.ui.location')" required :error="errors.location">
        <FormInput v-model.trim="form.location" maxlength="255" />
      </FormField>
      <FormField icon="salary" name="salary_range" :label="t('admin.record.fields.salary')" :error="errors.salary_range">
        <FormInput v-model.trim="form.salary_range" maxlength="255" />
      </FormField>
      <FormField class="sm:col-span-2" icon="document" name="description" :label="t('editor.referenceDescription')" required :error="errors.description">
        <FormTextarea v-model="form.description" rows="6" maxlength="30000" />
      </FormField>
    </template>
  </div>
</template>
