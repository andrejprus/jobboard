<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import { JobWorkMode } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { computed, shallowRef } from 'vue';
import { FormCheckbox, FormCurrencyInput, FormField, FormLocationSelect, FormMultiSelect, FormNumberInput, FormSelect } from '@/components/forms';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import { UiHeading, UiIcon } from '@/components/ui';
import JobField from '@/components/jobs/JobField.vue';
import JobAdditionalLocations from './JobAdditionalLocations.vue';
import { useGeographyLabels } from '@/modules/geography/labels';
import { enumRows, fieldId, optionRows } from '../../schemas/jobFormFields';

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

function applyOffice(id) {
    const office = props.options.company_offices?.find((item) => item.id === id);
    if (office?.location) Object.assign(props.form.location, office.location);
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <div class="ui-editor-form">
    <section class="ui-editor-form">
      <UiHeading as="h2" class="ui-editor-heading"><UiIcon name="map" decorative />{{ text('workLocation') }}</UiHeading>
      <JobField v-if="options.company_offices?.length" name="company_office_id" :label="uiText('company.management.vacancyOffice')" :errors="errors">
        <FormSelect icon="companies" v-model="form.company_office_id" :empty-value="null" :placeholder="uiText('candidate.search.select')"
            :options="options.company_offices.map((office) => ({ value: office.id, label: office.name }))"
            @update:model-value="applyOffice" />
      </JobField>
      <FormField :id="fieldId('location.country')" :error="locationErrors" :required="form.work_format !== JobWorkMode.Remote">
        <FormLocationSelect :model-value="location" :country-label="text('workCountry')" required-level="country"
          :region-id="fieldId('location.region_id')" :city-id="fieldId('location.city_id')"
          @update:model-value="updateLocation" @selection-change="updateSelection" />
      </FormField>
      <UiRegion class="ui-editor-grid">
        <JobField v-if="acceptsLegacyName" v-model="form.location.city_name" name="location.city_name" :label="text('legacyCity')"
          :errors="errors" :maxlength="120" :required="form.work_format !== JobWorkMode.Remote" />
        <JobField v-model="form.location.address" name="location.address" :label="uiText('jobForm.fields.address')" :errors="errors" :maxlength="255" />
        <JobField v-model="form.location.postal_code" name="location.postal_code" :label="uiText('jobForm.ui.postal-code')" :errors="errors" :maxlength="20" />
        <JobField v-model="form.location.latitude" name="location.latitude" :label="uiText('jobForm.ui.latitude')"
          :errors="errors" :control="FormNumberInput" :min="-90" :max="90" step="any" />
        <JobField v-model="form.location.longitude" name="location.longitude" :label="uiText('jobForm.ui.longitude')"
          :errors="errors" :control="FormNumberInput" :min="-180" :max="180" step="any" />
      </UiRegion>
      <JobAdditionalLocations v-model="form.additional_locations" :errors="errors" />
      <JobField name="location.remote_countries" :label="uiText('jobForm.location.remoteCountries')"
        :description="uiText('jobForm.location.remoteCountriesHint')" :errors="errors">
        <FormMultiSelect icon="location" :missing-label="uiText('geography.country')" v-model="form.location.remote_countries" :options="optionRows(data.countries, 'code')">
          <template #option="{ option }">
            <span class="flex items-center gap-2"><UiCountryFlag :code="option.value" />{{ option.label }}</span>
          </template>
        </FormMultiSelect>
      </JobField>
      <div class="flex flex-wrap gap-4">
        <FormCheckbox icon="location" v-model="form.location.relocation" :label="uiText('jobForm.ui.relocation-assistance')" />
        <FormCheckbox icon="map" v-model="form.location.visa_sponsorship" :label="uiText('jobForm.ui.visa-sponsorship')" />
      </div>
    </section>

    <section class="ui-editor-form">
      <UiHeading as="h2" class="ui-editor-heading"><UiIcon name="currency" decorative />{{ uiText('jobForm.ui.salary') }}</UiHeading>
      <p class="text-sm text-secondary">{{ uiText('jobForm.salary.amountHint') }}</p>
      <UiRegion class="ui-editor-grid">
        <JobField v-model="form.salary.min" name="salary.min" :label="uiText('jobForm.ui.minimum-salary')" :errors="errors"
          :control="FormCurrencyInput" :currency="form.salary.currency ?? ''" decimal-text :maxlength="15" />
        <JobField v-model="form.salary.max" name="salary.max" :label="uiText('jobForm.ui.maximum-salary')" :errors="errors"
          :control="FormCurrencyInput" :currency="form.salary.currency ?? ''" decimal-text :maxlength="15" />
        <JobField v-model="form.salary.currency" name="salary.currency" :label="uiText('common.ui.currency')" :errors="errors"
          :control="FormSelect" :options="optionRows(data.currencies, 'code')" />
        <JobField v-model="form.salary.period" name="salary.period" :label="uiText('common.ui.pay-period')" :errors="errors"
          :control="FormSelect" :options="enumRows(options.salary_periods, uiText, 'jobs.search.salary_period.')" />
        <JobField v-model="form.salary.basis" name="salary.basis" :label="uiText('jobForm.ui.gross-or-net')" :errors="errors"
          :control="FormSelect" :options="enumRows(options.salary_bases, uiText)" />
      </UiRegion>
      <div class="flex flex-wrap gap-4">
        <FormCheckbox icon="salary" v-model="form.salary.negotiable" :label="uiText('jobForm.ui.negotiable-salary')" />
        <FormCheckbox icon="view" v-model="form.salary.visible" :label="uiText('jobForm.salary.publicVisibility')" />
      </div>
    </section>
  </div>
</template>
