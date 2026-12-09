<script setup>
import { computed } from 'vue';
import { FormCheckbox, FormMultiSelect, FormNumberInput, FormSelect } from '@/components/forms';
import { UiHeading } from '@/components/ui';
import JobField from './JobField.vue';
import { enumRows, optionRows } from './jobFormFields';

const props = defineProps({ form: Object, options: Object, errors: Object });
const data = computed(() => props.options.references);
const country = computed(() => data.value.countries.find((entry) => entry.code === props.form.location.country));
const regions = computed(() => data.value.regions.filter((entry) => entry.parent_id === country.value?.id));
const cities = computed(() => data.value.cities.filter((entry) => entry.parent_id === (props.form.location.region_id || country.value?.id)));
</script>

<template>
  <div class="grid gap-6">
    <section class="grid gap-4">
      <UiHeading as="h2" size="md">Work location</UiHeading>
      <div class="grid gap-4 sm:grid-cols-2">
        <JobField v-model="form.location.country" name="location.country" label="Workplace country" :errors="errors"
          :control="FormSelect" :options="optionRows(data.countries, 'code')" :required="form.work_format !== 'remote'"
          @update:model-value="form.location.region_id = null; form.location.city_id = null; form.location.city_name = ''" />
        <JobField v-if="regions.length || form.location.region_id" v-model="form.location.region_id" name="location.region_id"
          label="Region" :errors="errors" :control="FormSelect" :options="optionRows(regions)" @update:model-value="form.location.city_id = null" />
        <JobField v-if="cities.length || form.location.city_id" v-model="form.location.city_id" name="location.city_id"
          label="Registered city" :errors="errors" :control="FormSelect" :options="optionRows(cities)" :required="form.work_format !== 'remote'" />
        <JobField v-else-if="form.location.country || form.location.city_name" v-model="form.location.city_name" name="location.city_name" label="City"
          :errors="errors" :maxlength="120" :required="form.work_format !== 'remote'" />
        <JobField v-model="form.location.postal_code" name="location.postal_code" label="Postal code" :errors="errors" :maxlength="20" />
        <JobField v-model="form.location.latitude" name="location.latitude" label="Latitude"
          :errors="errors" :control="FormNumberInput" :min="-90" :max="90" step="any" />
        <JobField v-model="form.location.longitude" name="location.longitude" label="Longitude"
          :errors="errors" :control="FormNumberInput" :min="-180" :max="180" step="any" />
      </div>
      <JobField v-model="form.location.remote_countries" name="location.remote_countries" label="Countries eligible for remote work"
        description="Leave empty if eligible locations are unrestricted." :errors="errors" :control="FormMultiSelect" :options="optionRows(data.countries, 'code')" />
      <div class="flex flex-wrap gap-4">
        <FormCheckbox v-model="form.location.relocation" label="Relocation assistance" />
        <FormCheckbox v-model="form.location.visa_sponsorship" label="Visa sponsorship" />
      </div>
    </section>

    <section class="grid gap-4">
      <UiHeading as="h2" size="md">Salary</UiHeading>
      <p class="text-sm text-secondary">Specify either or both amounts. Use a decimal point for cents.</p>
      <div class="grid gap-4 sm:grid-cols-2">
        <JobField v-model="form.salary.min" name="salary.min" label="Minimum salary" :errors="errors" inputmode="decimal" :maxlength="12" />
        <JobField v-model="form.salary.max" name="salary.max" label="Maximum salary" :errors="errors" inputmode="decimal" :maxlength="12" />
        <JobField v-model="form.salary.currency" name="salary.currency" label="Currency" :errors="errors"
          :control="FormSelect" :options="optionRows(data.currencies, 'code')" />
        <JobField v-model="form.salary.period" name="salary.period" label="Pay period" :errors="errors"
          :control="FormSelect" :options="enumRows(options.salary_periods)" />
        <JobField v-model="form.salary.basis" name="salary.basis" label="Gross or net" :errors="errors"
          :control="FormSelect" :options="enumRows(options.salary_bases)" />
      </div>
      <div class="flex flex-wrap gap-4">
        <FormCheckbox v-model="form.salary.negotiable" label="Negotiable salary" />
        <FormCheckbox v-model="form.salary.visible" label="Show salary on the public listing" />
      </div>
    </section>
  </div>
</template>
