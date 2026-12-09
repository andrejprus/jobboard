<script setup>
import { computed, shallowRef } from 'vue';
import { FormCheckbox, FormField, FormMultiSelect, FormNumberInput, FormSelect, LocationSelector } from '@/components/forms';
import { UiHeading } from '@/components/ui';
import JobField from './JobField.vue';
import { useGeographyLabels } from '@/modules/geography/labels';
import { enumRows, fieldId, optionRows } from './jobFormFields';

const props = defineProps({ form: Object, options: Object, errors: Object });
const data = computed(() => props.options.references);
const { text } = useGeographyLabels();
const selection = shallowRef({});
const location = computed(() => ({
    country: props.form.location.country,
    region: props.form.location.region_id,
    city: props.form.location.city_id,
}));
const locationErrors = computed(() => ['country', 'region_id', 'city_id'].flatMap((key) => props.errors[`location.${key}`] ?? []));
const acceptsLegacyName = computed(() => {
    const { country, region } = selection.value;
    return !location.value.city && (props.form.location.city_name || region?.cities_count === 0
        || (country?.regions_count === 0 && country?.cities_count === 0));
});

function updateLocation({ country, region, city }) {
    const place = props.form.location;
    if (place.city_id !== city || place.country !== country || place.region_id !== region) place.city_name = '';
    Object.assign(place, { country, region_id: region, city_id: city });
}

function updateSelection(records) {
    selection.value = records;
    const city = records.city;
    if (city && city.id === props.form.location.city_id) props.form.location.city_name = city.native_name || city.name;
}
</script>

<template>
  <div class="grid gap-6">
    <section class="grid gap-4">
      <UiHeading as="h2" size="md">{{ text('workLocation') }}</UiHeading>
      <FormField :id="fieldId('location.country')" :error="locationErrors" :required="form.work_format !== 'remote'">
        <LocationSelector :model-value="location" :country-label="text('workCountry')" required-level="country"
          :region-id="fieldId('location.region_id')" :city-id="fieldId('location.city_id')"
          @update:model-value="updateLocation" @selection-change="updateSelection" />
      </FormField>
      <div class="grid gap-4 sm:grid-cols-2">
        <JobField v-if="acceptsLegacyName" v-model="form.location.city_name" name="location.city_name" :label="text('legacyCity')"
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
