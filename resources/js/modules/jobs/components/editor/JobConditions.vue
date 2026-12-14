<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import { computed } from 'vue';
import { ProbationPeriodUnit } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { FormCheckbox, FormDatePicker, FormNumberInput, FormSelect } from '@/components/forms';
import { UiHeading, UiIcon } from '@/components/ui';
import JobField from '@/components/jobs/JobField.vue';
import { enumRows, optionRows } from '../../schemas/jobFormFields';
import { deadlineInputValue, deadlineTimestamp } from '../../utils/jobDates';

const props = defineProps({ form: Object, options: Object, errors: Object });

const { text: uiText } = useLanguageStore();
const deadline = computed({
    get: () => deadlineInputValue(props.form.conditions.application_deadline),
    set: (value) => { props.form.conditions.application_deadline = deadlineTimestamp(value); },
});

function updateTravel(required) {
    props.form.conditions.business_travel_required = required;
    if (!required) props.form.conditions.travel_percent = null;
}

const probationLimit = () => props.options.probation_limits?.[props.form.conditions.probation_period_unit || ProbationPeriodUnit.Days];
</script>

<template>
  <section class="ui-editor-form">
    <UiHeading as="h2" class="ui-editor-heading"><UiIcon name="calendar" decorative />{{ uiText('company.public.field.work_conditions') }}</UiHeading>
    <UiRegion class="ui-editor-grid">
      <JobField v-model="form.conditions.weekly_hours" name="conditions.weekly_hours" :label="uiText('jobForm.ui.hours-per-week')"
        :control="FormNumberInput" :max="168" step="any" :errors="errors" />
      <JobField v-model="form.conditions.schedule" name="conditions.schedule" :label="uiText('jobForm.ui.work-schedule')" :maxlength="150" :errors="errors" />
      <JobField v-model="form.conditions.schedule_type" name="conditions.schedule_type" :label="uiText('jobForm.fields.scheduleType')" :control="FormSelect"
        :options="enumRows(options.schedule_types, uiText)" :errors="errors" />
      <JobField v-if="options.references.contract_types.length || form.conditions.contract_type" v-model="form.conditions.contract_type"
        name="conditions.contract_type" :label="uiText('jobForm.ui.contract-type')" searchable :control="FormSelect"
        :options="optionRows(options.references.contract_types, 'code')" :errors="errors" />
      <JobField v-model="form.conditions.starts_on" name="conditions.starts_on" :label="uiText('jobForm.ui.expected-start-date')" :control="FormDatePicker" :errors="errors" />
      <JobField v-model="deadline" name="conditions.application_deadline" :label="uiText('jobForm.ui.application-deadline')"
        type="datetime-local" :errors="errors" />
      <JobField v-model="form.expires_on" name="expires_on" :label="uiText('jobForm.fields.expiresOn')"
        :description="uiText('jobForm.fields.expiryHint')" :control="FormDatePicker" :errors="errors" />
      <JobField v-model="form.conditions.probation_period" name="conditions.probation_period" :label="uiText('jobForm.fields.probation')"
        :control="FormNumberInput" :min="0" :max="probationLimit()" :step="1" :errors="errors" />
      <JobField v-model="form.conditions.probation_period_unit" name="conditions.probation_period_unit"
        :label="uiText('jobForm.fields.probationUnit')" :control="FormSelect"
        :options="enumRows(Object.keys(options.probation_limits ?? {}), uiText)" :errors="errors" />
      <FormCheckbox icon="map" :model-value="Boolean(form.conditions.business_travel_required)" :label="uiText('jobForm.fields.businessTravel')" @update:model-value="updateTravel" />
      <JobField v-if="form.conditions.business_travel_required" v-model="form.conditions.travel_percent" name="conditions.travel_percent" :label="uiText('jobForm.ui.travel-requirement')"
        :control="FormNumberInput" :min="0" :max="100" :step="1" :errors="errors" />
    </UiRegion>
  </section>
</template>
