<script setup>
import { pagePath } from '../../../router/pagePath.ts';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useCandidateEditor } from '@/modules/candidate-profile/useCandidateEditor';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import FormGroup from '@/components/forms/FormGroup.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import { loadPrivacySettings } from '@/modules/settings/api';
import { loadWorkPreferences, saveWorkPreferences } from '../api';
import { validationErrors } from '@/components/forms/validationErrors';
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import FormDatePicker from '@/components/forms/FormDatePicker.vue';
import FormCurrencyInput from '@/components/forms/FormCurrencyInput.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormReferenceLookup from '@/components/forms/FormReferenceLookup.vue';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import { useGeographyLabels } from '@/modules/geography/labels';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import FormNumberInput from '@/components/forms/FormNumberInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import InputActionButton from '@/components/forms/InputActionButton.vue';
import InputSelections from '@/components/forms/InputSelections.vue';
import { fetchReferenceOptions } from '@/components/forms/formCatalog';
import PageHeader from '@/components/layouts/PageHeader.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import EnumSelect from '@/components/forms/EnumSelect.vue';
import { PublicEnumGroup } from '@/generated/enums';
import { fieldDefaults, references, remotePreferences, salaryPeriodKeys, salaryTaxTypes, searchStatusKeys, willingness } from '../schemas/workPreferences';

defineProps({ embedded: Boolean });
const emit = defineEmits(['saved']);

const language = useLanguageStore();
const { text: uiText } = language;
const { text: geoText, locale } = useGeographyLabels();
const form = reactive(structuredClone(fieldDefaults));
const origin = reactive({ latitude: null, longitude: null });
const saved = ref(null);
const options = reactive({});
const catalogsLoading = ref(false);
const catalogError = ref(false);
let catalogRequest;
const loading = ref(true);
const saving = ref(false);
const loadError = ref('');
const saveError = ref('');
const confirmation = ref('');
const errors = ref({});
const geoError = ref('');
const locating = ref(false);
const recommendationsEnabled = ref(null);
const emptyLocation = () => ({ country: null, region: null, city: null });
const locationChoice = ref(emptyLocation());
const locationDetails = ref({});
const locations = reactive({ countries: {}, regions: {}, cities: {} });
const locationFields = [
    { field: 'country', kind: 'countries' }, { field: 'region', kind: 'regions' }, { field: 'city', kind: 'cities' },
];
const additions = computed(() => locationFields.flatMap(({ field, kind }) => {
    const value = locationChoice.value[field];
    return value === null || form[`preferred_${kind}`].includes(value) ? [] : [{ field, kind, value }];
}));
const canAddLocation = computed(() => additions.value.length > 0);

const locationFieldIds = {
    preferred_countries: 'preferred_countries', preferred_regions: 'preferred_countries-region',
    preferred_cities: 'preferred_countries-city',
};
const fieldIds = computed(() => Object.fromEntries(Object.keys(errors.value).map((field) => [
    field,
    field === 'search_origin.latitude' ? 'search_origin' : field === 'search_origin.longitude' ? 'search_origin_longitude' : (locationFieldIds[field.split('.')[0]] ?? field.split('.')[0]),
])));

function focusPreference(field) {
    focusControl(fieldIds.value[field]);
}

function focusControl(target) {
    const locationIds = Object.values(locationFieldIds);
    const locationIndex = locationIds.indexOf(target);
    const candidates = locationIndex === -1 ? [target] : locationIds.slice(0, locationIndex + 1).reverse();
    candidates.map((id) => document.getElementById(id)).find((element) => element && !element.matches(':disabled'))?.focus();
}

const originState = computed(() => origin.latitude === null && origin.longitude === null ? null : { ...origin });
const pendingPatch = computed(() => saved.value === null ? {} : Object.fromEntries(
    Object.keys(fieldDefaults).map((key) => {
        if (key === 'search_origin') return [key, originState.value];
        const value = form[key];
        if ((key === 'expected_salary_min' || key === 'expected_salary_max') && typeof value === 'string') {
            return [key, value.replace(',', '.') || null];
        }
        return [key, value === '' ? null : value ?? null];
    }).filter(([key, value]) => JSON.stringify(value) !== JSON.stringify(saved.value[key])),
));

const hasChanges = computed(() => Object.keys(pendingPatch.value).length > 0);
const { confirmation: discardPrompt } = useCandidateEditor(() => hasChanges.value, () => saving.value);

const salaryIssues = computed(() => {
    const issues = {};
    for (const field of ['expected_salary_min', 'expected_salary_max']) {
        const value = form[field];
        if (value == null || value === '') continue;
        if (!/^[0-9]{1,10}([.,][0-9]{1,4})?$/u.test(value) || Number(String(value).replace(',', '.')) > 1_000_000_000) {
            issues[field] = uiText('jobForm.errors.salaryAmount');
        }
    }
    const min = form.expected_salary_min;
    const max = form.expected_salary_max;
    if (!Object.keys(issues).length && min != null && min !== '' && max != null && max !== ''
        && Number(String(min).replace(',', '.')) > Number(String(max).replace(',', '.'))) {
        issues.expected_salary_max = uiText('components.validation.minimum', undefined, { min });
    }
    return issues;
});

function matches(field) {
    return Object.entries(errors.value).flatMap(([path, messages]) =>
        path === field || path.startsWith(`${field}.`) ? messages : []);
}

function selectBranches({ categories, subcategories }) {
    form.desired_categories = categories.map(Number);
    form.desired_subcategory_codes = subcategories;
}

function apply(data, places = {}) {
    for (const { kind } of locationFields) locations[kind] = places[kind] ?? {};
    const next = Object.fromEntries(Object.keys(fieldDefaults).map((key) => [key, data[key] ?? fieldDefaults[key]]));
    saved.value = structuredClone(next);
    Object.assign(form, structuredClone(next));
    origin.latitude = next.search_origin?.latitude ?? null;
    origin.longitude = next.search_origin?.longitude ?? null;
}

async function loadPreferences() {
    loading.value = true;
    loadError.value = '';
    try {
        const { data, places } = await loadWorkPreferences();
        apply(data, places);
    } catch (failure) {
        loadError.value = errorMessage(failure, uiText('candidate.ui.could-not-load-preferences'));
    } finally {
        loading.value = false;
    }

    try {
        recommendationsEnabled.value = (await loadPrivacySettings()).data.recommendations_enabled;
    } catch {
        recommendationsEnabled.value = null;
    }
}

async function loadCatalogs() {
    catalogRequest?.abort();
    catalogRequest = new AbortController();
    const { signal } = catalogRequest;
    const locale = language.current;
    catalogsLoading.value = true;
    catalogError.value = false;
    const results = await Promise.allSettled(Object.entries(references).map(async ([field, definition]) => {
        const values = await fetchReferenceOptions(definition.kind, { locale, valueKey: definition.valueKey, signal });
        if (!signal.aborted) {
            options[field] = definition.upper ? values.map((value) => ({ ...value, value: value.value.toUpperCase() })) : values;
        }
    }));
    if (signal.aborted) return;
    catalogsLoading.value = false;
    catalogError.value = results.some((result) => result.status === 'rejected');
}

function catalogOptions(field) {
    const current = form[field];
    const values = Array.isArray(current) ? current : [current];
    const active = options[field] ?? [];
    const prior = values.filter((value) => value != null && !active.some((option) => String(option.value) === String(value)));
    const fallback = uiText(catalogsLoading.value ? 'common.ui.loading' : 'common.reference.unavailable');
    return [...active, ...prior.map((value) => ({
        value, label: field === 'expected_salary_currency' ? value : fallback, disabled: !Array.isArray(current),
    }))];
}

function localizedOptions(options) {
    return options.map(({ value, labelKey }) => ({ value, label: uiText(labelKey) }));
}

function addLocation() {
    if (!canAddLocation.value) return;
    for (const { field, kind, value } of additions.value) {
        form[`preferred_${kind}`].push(value);
        locations[kind][value] = locationDetails.value[field];
    }
    locationChoice.value = emptyLocation();
}

function removeLocation(kind, value) {
    const key = `preferred_${kind}`;
    form[key] = form[key].filter((selected) => selected !== value);
    if (kind === 'countries' && locations.countries[value]) {
        const country = locations.countries[value].id;
        form.preferred_regions = form.preferred_regions.filter((id) => locations.regions[id]?.country_id !== country);
        form.preferred_cities = form.preferred_cities.filter((id) => locations.cities[id]?.country_id !== country);
    }
    if (kind === 'regions') {
        form.preferred_cities = form.preferred_cities.filter((id) => locations.cities[id]?.region_id !== value);
    }
    focusControl(locationFieldIds[key]);
}

function locationItems(kind) {
    return form[`preferred_${kind}`].map((value) => {
        const record = locations[kind][value];
        const label = record?.labels?.[locale.value] ?? record?.name ?? geoText(kind);

        return { value, label, removeLabel: geoText('removePreference', { name: label }) };
    });
}

function approximateLocation() {
    geoError.value = '';
    if (!navigator.geolocation) {
        geoError.value = uiText('candidate.preferences.locationUnavailable');
        return;
    }
    locating.value = true;
    navigator.geolocation.getCurrentPosition(({ coords }) => {
        origin.latitude = Number(coords.latitude.toFixed(3));
        origin.longitude = Number(coords.longitude.toFixed(3));
        locating.value = false;
    }, () => {
        geoError.value = uiText('candidate.preferences.locationUnavailable');
        locating.value = false;
    }, { enableHighAccuracy: false, maximumAge: 300000, timeout: 8000 });
}

function clearSearchOrigin(id) {
    origin.latitude = null;
    origin.longitude = null;
    geoError.value = '';
    document.getElementById(id)?.focus();
}

async function save() {
    if (saving.value || !hasChanges.value) return;
    saving.value = true;
    confirmation.value = '';
    saveError.value = '';
    errors.value = {};
    try {
        const { data, places } = await saveWorkPreferences(pendingPatch.value);
        apply(data, places);
        confirmation.value = uiText('candidate.preferences.saved');
        emit('saved');
    } catch (failure) {
        errors.value = validationErrors(failure);
        if (Object.keys(errors.value).length === 0) saveError.value = errorMessage(failure, uiText('candidate.preferences.saveError'));
    } finally {
        saving.value = false;
    }
}

onMounted(loadPreferences);
watch(() => language.current, loadCatalogs, { immediate: true });
onUnmounted(() => catalogRequest?.abort());

</script>

<template>
  <div class="min-w-0 space-y-5">
    <PageHeader :as="embedded ? 'h2' : 'h1'" :title="uiText('navigation.candidate.preferences')" :description="uiText('candidate.preferences.intro')">
      <template #actions><UiButton :to="{ name: 'candidate.recommendations' }" icon="jobs" variant="secondary">{{ uiText('candidate.ui.view-recommendations') }}</UiButton></template>
    </PageHeader>

    <StateBlock v-if="loading" state="loading" layout="form" :title="uiText('candidate.ui.loading-work-preferences')" />
    <StateBlock v-else-if="loadError" state="error" :message="loadError" :action-label="uiText('common.retry')" @action="loadPreferences" />
    <UiForm validation-route="audience.candidate.preferences.update" :validation-values="{ ...form, search_origin: originState }" :validation-issues="salaryIssues" v-else class="ui-editor-form" :aria-busy="saving" @submit="save">
      <p v-if="recommendationsEnabled === false" class="rounded-lg bg-info-surface p-3 text-sm text-info">
        {{ uiText('candidate.ui.recommendations-are-disabled-in') }}
        <UiLink :to="embedded ? { name: 'candidate.profile', query: { section: 'privacy' } } : pagePath('candidate.privacy')" purpose="text" class="font-semibold">{{ uiText('navigation.candidate.privacy') }}</UiLink>.
      </p>
      <StateBlock v-if="catalogsLoading" state="loading" layout="inline" :title="uiText('candidate.ui.loading-choice-lists')" />
      <div v-if="catalogError" class="flex flex-wrap items-center gap-2 rounded-lg bg-warning-surface p-3 text-sm text-warning" role="status">
        {{ uiText('common.reference.unavailable') }} <UiButton unstyled type="button" class="font-semibold underline" @click="loadCatalogs"><UiIcon name="refresh" size="inline" /> {{ uiText('candidate.ui.retry-choice-lists') }}</UiButton>
      </div>
      <FormErrorSummary :errors="errors" :field-ids="fieldIds" :on-field-focus="focusPreference" focus-on-error />

      <FormGroup :disabled="saving" class="ui-editor-form disabled:opacity-70">
        <SettingsSection icon="briefcase" :title="uiText('candidate.ui.roles-and-industries')">
          <div class="ui-editor-grid">
            <FormField icon="jobs" id="desired_job_title" name="desired_job_title" :label="uiText('candidate.ui.desired-job-title')" :error="matches('desired_job_title')" class="ui-editor-wide">
              <FormInput v-model.trim="form.desired_job_title" maxlength="150" />
            </FormField>
            <FormField icon="category" id="desired_categories" name="desired_categories" :label="uiText('candidate.ui.job-categories')" :error="matches('desired_categories')">
              <OccupationPicker multiple display="category" :category="form.desired_categories" :subcategory="form.desired_subcategory_codes"
                subcategory-key="code" @apply="selectBranches" />
            </FormField>
            <FormField icon="category" id="desired_subcategory_codes" name="desired_subcategory_codes" :label="uiText('candidate.preferences.desiredSubcategories')" :error="matches('desired_subcategory_codes')">
              <OccupationPicker multiple display="subcategory" :category="form.desired_categories" :subcategory="form.desired_subcategory_codes"
                subcategory-key="code" @apply="selectBranches" />
            </FormField>
            <FormField icon="jobs" id="desired_profession_codes" name="desired_profession_codes" :label="uiText('candidate.preferences.desiredProfessions')" :error="matches('desired_profession_codes')">
              <FormReferenceLookup v-model="form.desired_profession_codes" kind="professions" value-key="code" multiple preserve-legacy />
            </FormField>
            <FormField icon="companies" id="preferred_industries" name="preferred_industries" :label="uiText('candidate.ui.industries')" :error="matches('preferred_industries')">
              <FormMultiSelect searchable v-model="form.preferred_industries" :options="catalogOptions('preferred_industries')" :size="4" :loading="catalogsLoading" />
            </FormField>
          </div>
        </SettingsSection>

        <SettingsSection icon="location" :title="geoText('location')">
          <FormField icon="location" id="preferred_countries" :error="locationFields.flatMap(({ kind }) => matches(`preferred_${kind}`))">
            <FormLocationSelect v-model="locationChoice" @selection-change="locationDetails = $event" />
          </FormField>
          <UiButton icon="add" variant="secondary" :disabled="!canAddLocation" @click="addLocation">{{ geoText('addPreference') }}</UiButton>
          <template v-for="{ kind } in locationFields" :key="kind">
            <div v-if="form[`preferred_${kind}`].length">
              <p class="form-label mb-2">{{ geoText(kind) }}</p>
              <InputSelections :items="locationItems(kind)" :label="geoText(kind)" :locked="saving"
                @remove="removeLocation(kind, $event.value)">
                <template v-if="kind === 'countries'" #default="{ item }">
                  <span class="inline-flex items-center gap-2"><UiCountryFlag :code="item.value" />{{ item.label }}</span>
                </template>
              </InputSelections>
            </div>
          </template>
          <div class="ui-editor-grid">
            <FormField icon="map" id="search_radius" name="search_radius" :label="uiText('candidate.ui.search-radius-km')" :description="uiText('candidate.preferences.radiusHint')" :error="matches('search_radius')">
              <FormNumberInput v-model="form.search_radius" :min="0" :max="1000" :step="1" />
            </FormField>
            <FormField icon="remote" id="remote_work_preference" name="remote_work_preference" :label="uiText('candidate.ui.remote-work-preference')" :error="matches('remote_work_preference')">
              <FormSelect v-model="form.remote_work_preference" :empty-value="null" :placeholder="uiText('candidate.ui.no-preference')" :options="localizedOptions(remotePreferences)" />
            </FormField>
          </div>
          <UiDisclosure icon="map" :open="matches('search_origin').length > 0 || !!geoError"
            :summary="uiText('candidate.ui.search-point-for-distance')">
            <p class="mt-2 text-sm text-muted">{{ uiText('candidate.preferences.coordinatesPrivacy') }}</p>
            <div class="mt-2 flex flex-wrap gap-2">
              <UiButton icon="location" type="button" size="sm" variant="secondary" :disabled="locating" @click="approximateLocation">{{ locating ? uiText('candidate.ui.locating') : uiText('candidate.ui.use-my-approximate-location') }}</UiButton>
            </div>
            <p v-if="geoError" class="mt-2 text-sm text-danger" role="alert">{{ geoError }}</p>
            <div class="ui-editor-grid mt-3">
              <FormField icon="location" id="search_origin" name="search_origin.latitude" :label="uiText('candidate.ui.approximate-latitude')" :error="errors['search_origin.latitude'] ?? errors.search_origin">
                <FormNumberInput v-model="origin.latitude" :min="-90" :max="90" :step="0.001" :clearable="false" />
              </FormField>
              <FormField icon="location" id="search_origin_longitude" name="search_origin.longitude" :label="uiText('candidate.ui.approximate-longitude')" :error="errors['search_origin.longitude']">
                <FormNumberInput v-model="origin.longitude" :min="-180" :max="180" :step="0.001" :clearable="false">
                  <template #actions="{ id, locked }">
                    <InputActionButton v-if="originState" action="clear" :label="uiText('candidate.ui.clear-location')"
                      :disabled="locked || locating" @click="clearSearchOrigin(id)" />
                  </template>
                </FormNumberInput>
              </FormField>
            </div>
          </UiDisclosure>
        </SettingsSection>

        <SettingsSection icon="jobs" :title="uiText('candidate.ui.working-arrangements')">
          <div class="ui-editor-grid">
            <FormField icon="jobs" id="preferred_employment_types" name="preferred_employment_types" :label="uiText('candidate.ui.employment-types')" :error="matches('preferred_employment_types')">
              <FormMultiSelect v-model="form.preferred_employment_types" :options="catalogOptions('preferred_employment_types')" :size="4" :loading="catalogsLoading" />
            </FormField>
            <FormField icon="location" id="preferred_work_modes" name="preferred_work_modes" :label="uiText('candidate.ui.workplace-types')" :error="matches('preferred_work_modes')">
              <FormMultiSelect v-model="form.preferred_work_modes" :options="catalogOptions('preferred_work_modes')" :size="4" :loading="catalogsLoading" />
            </FormField>
            <FormField icon="document" id="preferred_contract_types" name="preferred_contract_types" :label="uiText('candidate.ui.contract-types')" :error="matches('preferred_contract_types')">
              <FormMultiSelect v-model="form.preferred_contract_types" :options="catalogOptions('preferred_contract_types')" :size="4" :loading="catalogsLoading" />
            </FormField>
            <FormField icon="calendar" id="preferred_schedule" name="preferred_schedule" :label="uiText('candidate.ui.preferred-schedule')" :error="matches('preferred_schedule')">
              <FormInput v-model.trim="form.preferred_schedule" maxlength="150" />
            </FormField>
            <FormField icon="location" id="willing_to_relocate" name="willing_to_relocate" :label="uiText('candidate.ui.open-to-relocation')" :error="matches('willing_to_relocate')">
              <FormSelect v-model="form.willing_to_relocate" :empty-value="null" :placeholder="uiText('candidate.ui.no-preference')" :options="localizedOptions(willingness)" />
            </FormField>
            <FormField icon="map" id="willing_to_travel" name="willing_to_travel" :label="uiText('candidate.ui.open-to-business-travel')" :error="matches('willing_to_travel')">
              <FormSelect v-model="form.willing_to_travel" :empty-value="null" :placeholder="uiText('candidate.ui.no-preference')" :options="localizedOptions(willingness)" />
            </FormField>
          </div>
        </SettingsSection>

        <SettingsSection icon="salary" :title="uiText('candidate.ui.expected-salary')" :description="uiText('candidate.preferences.salaryCurrencyHint')">
          <div class="ui-editor-grid">
            <FormField icon="salary" id="expected_salary_min" name="expected_salary_min" :label="uiText('candidate.ui.minimum')" :error="matches('expected_salary_min')">
              <FormCurrencyInput v-model="form.expected_salary_min" :currency="form.expected_salary_currency ?? ''" decimal-text maxlength="15" pattern="[0-9]{1,10}([.,][0-9]{1,4})?" />
            </FormField>
            <FormField icon="salary" id="expected_salary_max" name="expected_salary_max" :label="uiText('candidate.ui.maximum')" :error="matches('expected_salary_max')">
              <FormCurrencyInput v-model="form.expected_salary_max" :currency="form.expected_salary_currency ?? ''" decimal-text maxlength="15" pattern="[0-9]{1,10}([.,][0-9]{1,4})?" />
            </FormField>
          </div>
          <div class="ui-editor-grid">
            <FormField icon="currency" id="expected_salary_currency" name="expected_salary_currency" :label="uiText('common.ui.currency')" :error="matches('expected_salary_currency')">
              <FormSelect searchable v-model="form.expected_salary_currency" :empty-value="null" :placeholder="uiText('candidate.ui.select-currency')" :options="catalogOptions('expected_salary_currency')" :loading="catalogsLoading" />
            </FormField>
            <FormField icon="calendar" id="expected_salary_period" name="expected_salary_period" :label="uiText('common.ui.pay-period')" :error="matches('expected_salary_period')">
              <EnumSelect v-model="form.expected_salary_period" :group="PublicEnumGroup.SalaryPeriod" :fallback-keys="salaryPeriodKeys" :empty-value="null" :placeholder="uiText('candidate.ui.select-period')" />
            </FormField>
            <FormField class="ui-editor-wide" icon="salary" id="expected_salary_tax_type" name="expected_salary_tax_type" :label="uiText('candidate.ui.tax-basis')" :error="matches('expected_salary_tax_type')">
              <FormSelect v-model="form.expected_salary_tax_type" :empty-value="null" :placeholder="uiText('candidate.ui.no-preference')" :options="localizedOptions(salaryTaxTypes)" />
            </FormField>
          </div>
        </SettingsSection>

        <SettingsSection icon="calendar" :title="uiText('candidate.ui.availability')">
          <div class="ui-editor-grid">
            <FormField class="ui-editor-wide" icon="search" id="job_search_status" name="job_search_status" :label="uiText('candidate.ui.job-search-status')" :description="uiText('candidate.preferences.statusHint')" :error="matches('job_search_status')">
              <EnumSelect v-model="form.job_search_status" :group="PublicEnumGroup.JobSearchStatus" :fallback-keys="searchStatusKeys" :empty-value="null" :placeholder="uiText('candidate.ui.choose-a-status')" />
            </FormField>
            <FormField icon="calendar" id="availability_date" name="availability_date" :label="uiText('candidate.ui.available-from')" :error="matches('availability_date')">
              <FormDatePicker v-model="form.availability_date" />
            </FormField>
            <FormField icon="calendar" id="notice_period" name="notice_period" :label="uiText('candidate.ui.notice-period-days')" :error="matches('notice_period')">
              <FormNumberInput v-model="form.notice_period" :min="0" :max="365" :step="1" />
            </FormField>
          </div>
        </SettingsSection>
      </FormGroup>

      <p v-if="saveError" class="rounded-lg bg-danger-surface p-3 text-sm text-danger" role="alert">{{ saveError }}</p>
      <p v-if="confirmation" class="rounded-lg bg-success-surface p-3 text-sm text-success" role="status">{{ confirmation }}</p>
      <UiRegion class="ui-editor-actions">
        <UiButton icon="save" type="submit" :loading="saving" :disabled="!hasChanges">{{ uiText('candidate.ui.save-preferences') }}</UiButton>
      </UiRegion>
    </UiForm>
    <UiConfirmDialog v-bind="discardPrompt" />
  </div>
</template>
