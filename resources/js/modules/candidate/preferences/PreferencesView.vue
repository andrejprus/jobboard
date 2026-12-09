<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import FormDatePicker from '@/components/forms/FormDatePicker.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import FormNumberInput from '@/components/forms/FormNumberInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { fetchReferenceOptions } from '@/components/forms/formCatalog';
import PageHeader from '@/components/ui/PageHeader.vue';
import SettingsSection from '@/components/ui/SettingsSection.vue';
import UiButton from '@/components/ui/UiButton.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { errorMessage } from '@/services/api';
import { useLanguageStore } from '@/stores/language';
import { candidateApi } from '../api';
import { fieldDefaults, references, remotePreferences, salaryPeriods, salaryTaxTypes, searchStatuses, willingness } from './options';

const language = useLanguageStore();
const form = reactive(structuredClone(fieldDefaults));
const origin = reactive({ latitude: null, longitude: null });
const saved = ref(null);
const options = reactive({});
const catalogsLoading = ref(false);
const catalogError = ref('');
const loading = ref(true);
const saving = ref(false);
const loadError = ref('');
const saveError = ref('');
const confirmation = ref('');
const errors = ref({});
const geoError = ref('');
const locating = ref(false);
const recommendationsEnabled = ref(null);

const fieldIds = computed(() => Object.fromEntries(Object.keys(errors.value).map((field) => [
    field,
    field === 'search_origin.latitude' ? 'search_origin' : field === 'search_origin.longitude' ? 'search_origin_longitude' : field.split('.')[0],
])));
const originState = computed(() => origin.latitude === null && origin.longitude === null ? null : { ...origin });
const pendingPatch = computed(() => saved.value === null ? {} : Object.fromEntries(
    Object.keys(fieldDefaults).map((key) => {
        if (key === 'search_origin') return [key, originState.value];
        return [key, form[key] === '' ? null : form[key] ?? null];
    }).filter(([key, value]) => JSON.stringify(value) !== JSON.stringify(saved.value[key])),
));

const selectedCountryIds = computed(() => new Set((options.preferred_countries ?? [])
    .filter((country) => form.preferred_countries.includes(country.value)).map((country) => country.id)));
const regionOptions = computed(() => (options.preferred_regions ?? [])
    .filter((region) => selectedCountryIds.value.size === 0 || selectedCountryIds.value.has(region.parent_id)));
const cityOptions = computed(() => {
    const regionsById = new Map((options.preferred_regions ?? []).map((region) => [region.id, region.parent_id]));
    const regionsByCountry = new Map();
    for (const id of form.preferred_regions) {
        const country = regionsById.get(id);
        const regions = regionsByCountry.get(country) ?? [];
        regions.push(id);
        regionsByCountry.set(country, regions);
    }
    return (options.preferred_cities ?? []).filter((city) => {
        const country = regionsById.get(city.parent_id) ?? city.parent_id;
        const regions = regionsByCountry.get(country) ?? [];
        return (selectedCountryIds.value.size === 0 || selectedCountryIds.value.has(country))
            && (!regionsById.has(city.parent_id) || regions.length === 0 || regions.includes(city.parent_id));
    });
});

function matches(field) {
    return Object.entries(errors.value).flatMap(([path, messages]) =>
        path === field || path.startsWith(`${field}.`) ? messages : []);
}

function apply(data) {
    const next = Object.fromEntries(Object.keys(fieldDefaults).map((key) => [key, data[key] ?? fieldDefaults[key]]));
    saved.value = structuredClone(next);
    Object.assign(form, next);
    origin.latitude = next.search_origin?.latitude ?? null;
    origin.longitude = next.search_origin?.longitude ?? null;
}

async function loadPreferences() {
    loading.value = true;
    loadError.value = '';
    try {
        const { data } = await candidateApi.get('/preferences');
        apply(data);
    } catch (failure) {
        loadError.value = errorMessage(failure, 'Could not load preferences.');
    } finally {
        loading.value = false;
    }

    try {
        recommendationsEnabled.value = (await candidateApi.get('/privacy')).data.recommendations_enabled;
    } catch {
        recommendationsEnabled.value = null;
    }
}

async function loadCatalogs() {
    catalogsLoading.value = true;
    catalogError.value = '';
    const results = await Promise.allSettled(Object.entries(references).map(async ([field, definition]) => {
        const values = await fetchReferenceOptions(definition.kind, { locale: language.current, valueKey: definition.valueKey });
        options[field] = definition.upper ? values.map((value) => ({ ...value, value: value.value.toUpperCase() })) : values;
    }));
    catalogsLoading.value = false;
    if (results.some((result) => result.status === 'rejected')) {
        catalogError.value = 'Some choice lists could not be loaded.';
    }
}

function updateCountries(value) {
    form.preferred_countries = value;
    form.preferred_regions = form.preferred_regions.filter((id) => regionOptions.value.some((option) => option.id === id));
    form.preferred_cities = form.preferred_cities.filter((id) => cityOptions.value.some((option) => option.id === id));
}

function updateRegions(value) {
    form.preferred_regions = value;
    form.preferred_cities = form.preferred_cities.filter((id) => cityOptions.value.some((option) => option.id === id));
}

function approximateLocation() {
    geoError.value = '';
    if (!navigator.geolocation) {
        geoError.value = 'Browser location is unavailable. You can enter approximate coordinates instead.';
        return;
    }
    locating.value = true;
    navigator.geolocation.getCurrentPosition(({ coords }) => {
        origin.latitude = Number(coords.latitude.toFixed(3));
        origin.longitude = Number(coords.longitude.toFixed(3));
        locating.value = false;
    }, () => {
        geoError.value = 'The browser could not share your location. You can enter approximate coordinates instead.';
        locating.value = false;
    }, { enableHighAccuracy: false, maximumAge: 300000, timeout: 8000 });
}

async function save() {
    if (saving.value || !Object.keys(pendingPatch.value).length) return;
    saving.value = true;
    confirmation.value = '';
    saveError.value = '';
    errors.value = {};
    try {
        const { data } = await candidateApi.patch('/preferences', pendingPatch.value);
        apply(data);
        confirmation.value = 'Work preferences saved.';
    } catch (failure) {
        errors.value = failure?.response?.data?.errors ?? {};
        if (Object.keys(errors.value).length === 0) saveError.value = errorMessage(failure, 'Could not save your preferences.');
    } finally {
        saving.value = false;
    }
}

onMounted(() => {
    loadPreferences();
    loadCatalogs();
});
</script>

<template>
  <div class="mx-auto max-w-4xl space-y-5">
    <PageHeader title="Work preferences" description="Choose the kinds of vacancies you want to find. You can leave any preference blank.">
      <template #actions><RouterLink to="/candidate/recommendations" class="workspace-action font-semibold text-primary">View recommendations</RouterLink></template>
    </PageHeader>

    <StateBlock v-if="loading" state="loading" title="Loading work preferences" />
    <StateBlock v-else-if="loadError" state="error" :message="loadError" action-label="Retry" @action="loadPreferences" />
    <form v-else class="space-y-5" :aria-busy="saving" @submit.prevent="save">
      <p v-if="recommendationsEnabled === false" class="rounded-lg bg-info-surface p-3 text-sm text-info">
        Recommendations are disabled in <RouterLink to="/candidate/privacy" class="font-semibold underline">Privacy</RouterLink>.
      </p>
      <p v-if="catalogsLoading" class="text-sm text-muted" role="status">Loading choice lists…</p>
      <div v-if="catalogError" class="flex flex-wrap items-center gap-2 rounded-lg bg-warning-surface p-3 text-sm text-warning" role="status">
        {{ catalogError }} <button type="button" class="font-semibold underline" @click="loadCatalogs">Retry choice lists</button>
      </div>
      <FormErrorSummary :errors="errors" :field-ids="fieldIds" focus-on-error />

      <fieldset :disabled="saving" class="space-y-5 disabled:opacity-70">
        <SettingsSection title="Roles and industries">
          <div class="grid gap-4 sm:grid-cols-2">
            <FormField id="desired_job_title" name="desired_job_title" label="Desired job title" :error="matches('desired_job_title')" class="sm:col-span-2">
              <FormInput v-model.trim="form.desired_job_title" maxlength="150" />
            </FormField>
            <FormField id="desired_categories" name="desired_categories" label="Job categories" :error="matches('desired_categories')">
              <FormMultiSelect v-model="form.desired_categories" :options="options.desired_categories ?? []" :size="4" :loading="catalogsLoading" />
            </FormField>
            <FormField id="preferred_industries" name="preferred_industries" label="Industries" :error="matches('preferred_industries')">
              <FormMultiSelect v-model="form.preferred_industries" :options="options.preferred_industries ?? []" :size="4" :loading="catalogsLoading" />
            </FormField>
          </div>
        </SettingsSection>

        <SettingsSection title="Locations">
          <div class="grid gap-4 sm:grid-cols-3">
            <FormField id="preferred_countries" name="preferred_countries" label="Countries" :error="matches('preferred_countries')">
              <FormMultiSelect :model-value="form.preferred_countries" :options="options.preferred_countries ?? []" :size="4" :loading="catalogsLoading" @update:model-value="updateCountries" />
            </FormField>
            <FormField id="preferred_regions" name="preferred_regions" label="Regions" :error="matches('preferred_regions')">
              <FormMultiSelect :model-value="form.preferred_regions" :options="regionOptions" :size="4" :loading="catalogsLoading" @update:model-value="updateRegions" />
            </FormField>
            <FormField id="preferred_cities" name="preferred_cities" label="Cities" :error="matches('preferred_cities')">
              <FormMultiSelect v-model="form.preferred_cities" :options="cityOptions" :size="4" :loading="catalogsLoading" />
            </FormField>
          </div>
          <div class="grid gap-4 sm:grid-cols-2">
            <FormField id="search_radius" name="search_radius" label="Search radius (km)" description="Distance is used when both your search point and the vacancy have coordinates." :error="matches('search_radius')">
              <FormNumberInput v-model="form.search_radius" :min="0" :max="1000" :step="1" />
            </FormField>
            <FormField id="remote_work_preference" name="remote_work_preference" label="Remote-work preference" :error="matches('remote_work_preference')">
              <FormSelect v-model="form.remote_work_preference" :empty-value="null" placeholder="No preference" :options="remotePreferences" />
            </FormField>
          </div>
          <details :open="matches('search_origin').length > 0 || !!geoError" class="rounded-lg border border-subtle p-3">
            <summary class="cursor-pointer text-sm font-semibold text-strong">Search point for distance</summary>
            <p class="mt-2 text-sm text-muted">The approximate coordinates are private to your account.</p>
            <div class="mt-2 flex flex-wrap gap-2">
              <UiButton type="button" size="sm" variant="secondary" :disabled="locating" @click="approximateLocation">{{ locating ? 'Locating…' : 'Use my approximate location' }}</UiButton>
              <UiButton v-if="originState" type="button" size="sm" variant="secondary" @click="origin.latitude = null; origin.longitude = null">Clear location</UiButton>
            </div>
            <p v-if="geoError" class="mt-2 text-sm text-danger" role="alert">{{ geoError }}</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
              <FormField id="search_origin" name="search_origin.latitude" label="Approximate latitude" :error="errors['search_origin.latitude'] ?? errors.search_origin">
                <FormNumberInput v-model="origin.latitude" :min="-90" :max="90" :step="0.001" />
              </FormField>
              <FormField id="search_origin_longitude" name="search_origin.longitude" label="Approximate longitude" :error="errors['search_origin.longitude']">
                <FormNumberInput v-model="origin.longitude" :min="-180" :max="180" :step="0.001" />
              </FormField>
            </div>
          </details>
        </SettingsSection>

        <SettingsSection title="Working arrangements">
          <div class="grid gap-4 sm:grid-cols-3">
            <FormField id="preferred_employment_types" name="preferred_employment_types" label="Employment types" :error="matches('preferred_employment_types')">
              <FormMultiSelect v-model="form.preferred_employment_types" :options="options.preferred_employment_types ?? []" :size="4" :loading="catalogsLoading" />
            </FormField>
            <FormField id="preferred_work_modes" name="preferred_work_modes" label="Workplace types" :error="matches('preferred_work_modes')">
              <FormMultiSelect v-model="form.preferred_work_modes" :options="options.preferred_work_modes ?? []" :size="4" :loading="catalogsLoading" />
            </FormField>
            <FormField id="preferred_contract_types" name="preferred_contract_types" label="Contract types" :error="matches('preferred_contract_types')">
              <FormMultiSelect v-model="form.preferred_contract_types" :options="options.preferred_contract_types ?? []" :size="4" :loading="catalogsLoading" />
            </FormField>
          </div>
          <div class="grid gap-4 sm:grid-cols-3">
            <FormField id="preferred_schedule" name="preferred_schedule" label="Preferred schedule" :error="matches('preferred_schedule')">
              <FormInput v-model.trim="form.preferred_schedule" maxlength="150" />
            </FormField>
            <FormField id="willing_to_relocate" name="willing_to_relocate" label="Open to relocation" :error="matches('willing_to_relocate')">
              <FormSelect v-model="form.willing_to_relocate" :empty-value="null" placeholder="No preference" :options="willingness" />
            </FormField>
            <FormField id="willing_to_travel" name="willing_to_travel" label="Open to business travel" :error="matches('willing_to_travel')">
              <FormSelect v-model="form.willing_to_travel" :empty-value="null" placeholder="No preference" :options="willingness" />
            </FormField>
          </div>
        </SettingsSection>

        <SettingsSection title="Expected salary" description="Choose a currency and pay period to compare your range with advertised salaries.">
          <div class="grid gap-4 sm:grid-cols-2">
            <FormField id="expected_salary_min" name="expected_salary_min" label="Minimum" :error="matches('expected_salary_min')">
              <FormInput v-model.trim="form.expected_salary_min" inputmode="decimal" maxlength="12" pattern="[0-9]{1,9}(\.[0-9]{1,2})?" />
            </FormField>
            <FormField id="expected_salary_max" name="expected_salary_max" label="Maximum" :error="matches('expected_salary_max')">
              <FormInput v-model.trim="form.expected_salary_max" inputmode="decimal" maxlength="12" pattern="[0-9]{1,9}(\.[0-9]{1,2})?" />
            </FormField>
          </div>
          <div class="grid gap-4 sm:grid-cols-3">
            <FormField id="expected_salary_currency" name="expected_salary_currency" label="Currency" :error="matches('expected_salary_currency')">
              <FormSelect v-model="form.expected_salary_currency" :empty-value="null" placeholder="Select currency" :options="options.expected_salary_currency ?? []" :loading="catalogsLoading" />
            </FormField>
            <FormField id="expected_salary_period" name="expected_salary_period" label="Pay period" :error="matches('expected_salary_period')">
              <FormSelect v-model="form.expected_salary_period" :empty-value="null" placeholder="Select period" :options="salaryPeriods" />
            </FormField>
            <FormField id="expected_salary_tax_type" name="expected_salary_tax_type" label="Tax basis" :error="matches('expected_salary_tax_type')">
              <FormSelect v-model="form.expected_salary_tax_type" :empty-value="null" placeholder="No preference" :options="salaryTaxTypes" />
            </FormField>
          </div>
        </SettingsSection>

        <SettingsSection title="Availability">
          <div class="grid gap-4 sm:grid-cols-3">
            <FormField id="job_search_status" name="job_search_status" label="Job search status" description="Recommendations pause when you are unavailable or not looking." :error="matches('job_search_status')">
              <FormSelect v-model="form.job_search_status" :empty-value="null" placeholder="Choose a status" :options="searchStatuses" />
            </FormField>
            <FormField id="availability_date" name="availability_date" label="Available from" :error="matches('availability_date')">
              <FormDatePicker v-model="form.availability_date" />
            </FormField>
            <FormField id="notice_period" name="notice_period" label="Notice period (days)" :error="matches('notice_period')">
              <FormNumberInput v-model="form.notice_period" :min="0" :max="365" :step="1" />
            </FormField>
          </div>
        </SettingsSection>
      </fieldset>

      <p v-if="saveError" class="rounded-lg bg-danger-surface p-3 text-sm text-danger" role="alert">{{ saveError }}</p>
      <p v-if="confirmation" class="rounded-lg bg-success-surface p-3 text-sm text-success" role="status">{{ confirmation }}</p>
      <div class="flex justify-end">
        <UiButton type="submit" :loading="saving" :disabled="!Object.keys(pendingPatch).length">Save preferences</UiButton>
      </div>
    </form>
  </div>
</template>
