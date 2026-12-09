<script setup>
import { FormDatePicker, FormNumberInput, FormSelect } from '@/components/forms';
import { UiHeading } from '@/components/ui';
import JobField from './JobField.vue';
import { optionRows } from './jobFormFields';

defineProps({ form: Object, options: Object, errors: Object });
</script>

<template>
  <section class="grid gap-4">
    <UiHeading as="h2" size="md">Working conditions</UiHeading>
    <div class="grid gap-4 sm:grid-cols-2">
      <JobField v-model="form.conditions.weekly_hours" name="conditions.weekly_hours" label="Hours per week"
        :control="FormNumberInput" :min="1" :max="168" step="any" :errors="errors" />
      <JobField v-model="form.conditions.schedule" name="conditions.schedule" label="Work schedule" :maxlength="150" :errors="errors" />
      <JobField v-if="options.references.contract_types.length || form.conditions.contract_type" v-model="form.conditions.contract_type"
        name="conditions.contract_type" label="Contract type" :control="FormSelect"
        :options="optionRows(options.references.contract_types, 'code')" :errors="errors" />
      <JobField v-model="form.conditions.starts_on" name="conditions.starts_on" label="Expected start date" :control="FormDatePicker" :errors="errors" />
      <JobField v-model="form.conditions.application_deadline" name="conditions.application_deadline" label="Application deadline"
        :control="FormDatePicker" :errors="errors" />
      <JobField v-model="form.conditions.probation_months" name="conditions.probation_months" label="Probation in months"
        :control="FormNumberInput" :min="0" :max="24" :step="1" :errors="errors" />
      <JobField v-model="form.conditions.travel_percent" name="conditions.travel_percent" label="Travel requirement (%)"
        :control="FormNumberInput" :min="0" :max="100" :step="1" :errors="errors" />
    </div>
  </section>
</template>
