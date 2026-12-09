<script setup>
import { computed, ref } from 'vue';
import { FormInput, FormNumberInput, FormSelect } from '@/components/forms';
import { UiButton, UiHeading } from '@/components/ui';
import { employerApi } from '../api';
import JobField from './JobField.vue';
import { enumRows, optionRows } from './jobFormFields';

const props = defineProps({
    form: { type: Object, required: true },
    options: { type: Object, required: true },
    errors: { type: Object, required: true },
    params: { type: Object, required: true },
});
const choices = computed(() => props.options.references);
const category = computed(() => choices.value.categories.find((entry) => entry.id === props.form.category_id));
const subcategories = computed(() => (choices.value.subcategories ?? []).filter((entry) => category.value?.registry_id && entry.parent_id === category.value.registry_id));
const departments = ref([...props.options.departments]);
const departmentName = ref('');
const adding = ref(false);
const departmentError = ref('');

async function addDepartment() {
    if (adding.value) return;
    adding.value = true;
    departmentError.value = '';
    try {
        const { data } = await employerApi.post('/job-form/departments', { name: departmentName.value }, { params: props.params });
        departments.value.push(data);
        props.options.departments.push(data);
        props.form.department_id = data.id;
        departmentName.value = '';
    } catch (reason) {
        departmentError.value = reason?.response?.data?.message ?? 'The department could not be added.';
    } finally {
        adding.value = false;
    }
}
</script>

<template>
  <section class="grid gap-4">
    <UiHeading as="h2" size="md">Vacancy details</UiHeading>
    <p class="text-sm text-secondary">{{ options.company.name }}</p>
    <JobField v-model="form.title" name="title" label="Job title" :errors="errors" :maxlength="150" required />
    <div class="grid gap-4 sm:grid-cols-2">
      <JobField v-model="form.category_id" name="category_id" label="Professional category" :errors="errors"
        :control="FormSelect" :options="optionRows(choices.categories)" required @update:model-value="form.subcategory_id = null" />
      <JobField v-if="subcategories.length || form.subcategory_id" v-model="form.subcategory_id" name="subcategory_id"
        label="Subcategory" :errors="errors" :control="FormSelect" :options="optionRows(subcategories)" />
      <JobField v-model="form.job_type_id" name="job_type_id" label="Employment type" :errors="errors"
        :control="FormSelect" :options="optionRows(choices.employment_types)" required />
      <JobField v-model="form.language" name="language" label="Vacancy language" :errors="errors"
        :control="FormSelect" :options="optionRows(choices.languages, 'code')" required />
      <JobField v-model="form.work_format" name="work_format" label="Work format" :errors="errors"
        :control="FormSelect" :options="optionRows(choices.work_formats, 'code')" required />
      <JobField v-model="form.career_level" name="career_level" label="Career level" :errors="errors"
        :control="FormSelect" :options="enumRows(options.career_levels)" required />
      <JobField v-model="form.openings" name="openings" label="Open positions" :errors="errors"
        :control="FormNumberInput" :min="1" :max="1000" :step="1" required />
      <JobField v-model="form.priority" name="priority" label="Recruitment priority" :errors="errors"
        :control="FormSelect" :options="enumRows(options.priorities)" required />
      <JobField v-model="form.department_id" name="department_id" label="Department" :errors="errors"
        :control="FormSelect" :options="optionRows(departments)" />
      <JobField v-model="form.recruiter_id" name="recruiter_id" label="Responsible recruiter" :errors="errors"
        :control="FormSelect" :options="optionRows(options.recruiters)" />
    </div>

    <details v-if="options.can_manage_departments" class="rounded-md border border-line p-3">
      <summary class="cursor-pointer text-sm font-semibold">Add a company department</summary>
      <div class="mt-3 flex flex-wrap items-end gap-3">
        <JobField v-model="departmentName" name="new_department" label="Department name" :control="FormInput" :maxlength="120" />
        <UiButton variant="secondary" :disabled="departmentName.trim().length < 2" :loading="adding" @click="addDepartment">Add department</UiButton>
      </div>
      <p v-if="departmentError" class="mt-2 text-sm text-danger" role="alert">{{ departmentError }}</p>
    </details>
  </section>
</template>
