<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import UiButton from '@/components/ui/UiButton.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { platformUiChoices, platformUiDefaults, platformUiSwitches, usePlatformUi } from '@/composables/usePlatformUi';
import { validationErrors } from '@/components/forms/validationErrors';
import { loadPlatformSettings, savePlatformSettings } from '@/modules/settings/api';
import { useLanguageStore } from '@/stores/language';
import { defineAsyncComponent, onMounted, reactive, ref } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import SystemDatasetStatusPanel from '../components/SystemDatasetStatusPanel.vue';
import PublicHeaderOrderEditor from '../components/PublicHeaderOrderEditor.vue';
import { publicNav, publicNavIds } from '@/modules/public/nav';
import { errorMessage } from '@/localization/apiErrors';
import { useCopy } from '../../../localization/cabinets/admin';
import professionalProfileForm from '../../../../../database/data/forms/candidate-professional.json';
import actionAppearance from '../../../../../database/data/forms/input-actions.json';
import { DATE_FORMAT_OPTIONS, DATE_FORMAT_PREVIEW } from '@/localization/format';

const copy = useCopy();
const platform = usePlatformUi();
const IconPicker = defineAsyncComponent(() => import('@/components/icon-picker/IconPicker.vue'));
const FieldActionsEditor = defineAsyncComponent(() => import('../components/FieldActionsEditor.vue'));
const actionDefaults = { hide_clear: [], enable_copy: [], copy_first: false, overrides: [],
    variant: actionAppearance.variants[0], clear_icon: actionAppearance.clear_icons[0] };
const values = reactive({
    registration_enabled: true, maintenance_banner: '', max_active_jobs_per_employer: 0,
    public_header_order: [...publicNavIds],
    public_header_hidden: [],
    public_header_icons: Object.fromEntries(publicNav.map(({ id, icon }) => [id, icon])),
    candidate_headline_label: 'headline',
    candidate_headline_clearable: true,
    candidate_field_actions: { ...actionDefaults },
    job_field_actions: { ...actionDefaults, enable_reset: [] },
    date_formats: {},
    ...platformUiDefaults,
});
const headlineBounds = ref(null);
const choiceLabels = {
    ui_density: ['admin.appearance.density', 'admin.appearance.compact', 'admin.appearance.comfortable'],
    ui_card_radius: ['admin.appearance.radius', 'admin.appearance.radiusStandard', 'admin.appearance.radiusSoft'],
    ui_motion: ['admin.appearance.motion', 'admin.appearance.motionStandard', 'admin.appearance.motionFast'],
    ui_sidebar_default: ['admin.appearance.sidebar', 'navigation.expand', 'navigation.collapse'],
};
const switchLabels = {
    ui_navigation_search: 'navigation.workspaceSearch',
    ui_company_navigation: 'admin.appearance.companyNavigation',
    ui_home_categories: 'admin.appearance.homeCategories',
    ui_home_companies: 'admin.appearance.homeCompanies',
    ui_job_preview: 'admin.appearance.jobPreview',
    ui_search_salary: 'admin.appearance.salaryFilter',
};
const loading = ref(true);
const loaded = ref(false);
const error = ref('');
const saved = ref(false);
const conflict = ref(false);
const errors = ref({});
const busy = ref(false);
const jobActionsOpen = ref(false);

function applySettings({ candidate_headline_bounds, ...settings }) {
    headlineBounds.value = candidate_headline_bounds;
    Object.assign(values, settings);
}

async function load() {
    loading.value = true;
    error.value = '';
    saved.value = false;
    errors.value = {};
    try {
        applySettings((await loadPlatformSettings({ fresh: true })).data);
        loaded.value = true;
        conflict.value = false;
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        loading.value = false;
    }
}

async function save() {
    if (busy.value || conflict.value) return;
    busy.value = true;
    saved.value = false;
    error.value = '';
    errors.value = {};
    try {
        applySettings((await savePlatformSettings({ ...values })).data);
        platform.apply(values);
        saved.value = true;
    } catch (failure) {
        errors.value = validationErrors(failure);
        conflict.value = failure?.status === 409 || failure?.response?.status === 409;
        error.value = conflict.value ? uiText('admin.settings.conflict') : errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

onMounted(load);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <section class="space-y-5">
    <PageHeader :title="copy.pages.settings.title" :description="copy.pages.settings.description" />
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="error && !loaded" state="error" :message="error" :action-label="uiText('admin.ui.reload-settings')" @action="load" />
    <UiForm validation-route="audience.admin.settings.update" v-else class="space-y-5" @submit="save">
      <FormErrorSummary :errors="errors" focus-on-error />
      <SettingsSection :title="uiText('admin.ui.platform-settings')">
        <div class="grid gap-4 md:grid-cols-2">
          <FormField name="registration_enabled" :error="errors.registration_enabled">
            <FormCheckbox icon="register" v-model="values.registration_enabled" :label="uiText('admin.ui.allow-new-registrations')" />
          </FormField>
          <FormField icon="jobs" :label="uiText('admin.settings.vacancyLimit')" name="max_active_jobs_per_employer"
            :description="uiText('admin.settings.unlimitedLimit')" :error="errors.max_active_jobs_per_employer" required>
            <FormInput v-model.number="values.max_active_jobs_per_employer" type="number" min="0" max="10000" :clearable="false" />
          </FormField>
          <FormField icon="statistics" v-if="headlineBounds" :label="uiText('admin.settings.headlineLimit')" name="candidate_headline_max"
            :error="errors.candidate_headline_max" required>
            <FormInput v-model.number="values.candidate_headline_max" type="number" :min="headlineBounds.min"
              :max="headlineBounds.max" :clearable="false" />
          </FormField>
          <FormField icon="document" :label="uiText('admin.settings.headlineLabel')" name="candidate_headline_label"
            :error="errors.candidate_headline_label" required>
            <FormSelect v-model="values.candidate_headline_label" :options="Object.entries(professionalProfileForm.headline_labels)
              .map(([value, key]) => ({ value, label: uiText(key) }))" />
          </FormField>
          <FormField name="candidate_headline_clearable" :error="errors.candidate_headline_clearable">
            <FormCheckbox icon="close" v-model="values.candidate_headline_clearable" :label="uiText('admin.settings.headlineClearable')" />
          </FormField>
          <FormField icon="document" class="md:col-span-2" :label="uiText('admin.ui.maintenance-banner')" name="maintenance_banner" :error="errors.maintenance_banner">
            <FormTextarea v-model="values.maintenance_banner" maxlength="500" rows="3" />
          </FormField>
        </div>
      </SettingsSection>
      <FieldActionsEditor v-model="values.candidate_field_actions" :headline-clearable="values.candidate_headline_clearable"
        :headline-label="values.candidate_headline_label" :busy="busy" :error="errors.candidate_field_actions" />
      <details class="ui-surface p-4" @toggle="jobActionsOpen = $event.currentTarget.open">
        <summary class="cursor-pointer font-semibold">{{ uiText('admin.settings.jobFieldActions') }}</summary>
        <FieldActionsEditor v-if="jobActionsOpen" v-model="values.job_field_actions" job :busy="busy" :error="errors.job_field_actions" />
      </details>
      <SettingsSection :title="uiText('admin.appearance.title')">
        <div class="grid gap-4 md:grid-cols-2">
          <FormField v-for="(options, key) in platformUiChoices" :key="key" :label="uiText(choiceLabels[key][0])" :name="key" :error="errors[key]" required>
            <FormSelect v-model="values[key]" :options="options.map((value, index) => ({ value, label: uiText(choiceLabels[key][index + 1]) }))" />
          </FormField>
          <FormField :label="uiText('admin.appearance.icon')" name="ui_brand_icon" :error="errors.ui_brand_icon" :loading="busy" required>
            <IconPicker v-model="values.ui_brand_icon" :default-code="platformUiDefaults.ui_brand_icon" />
          </FormField>
        </div>
        <div class="grid gap-x-4 border-t border-subtle pt-2 md:grid-cols-2">
          <FormField v-for="key in platformUiSwitches" :key="key" :name="key" :error="errors[key]">
            <FormCheckbox :icon="fieldIcon(key)" v-model="values[key]" :label="uiText(switchLabels[key])" />
          </FormField>
        </div>
      </SettingsSection>
      <SettingsSection :title="uiText('admin.settings.dateFormats')">
        <p class="mb-4 text-sm text-secondary">{{ uiText('admin.settings.dateFormatsDescription') }}</p>
        <div class="grid gap-4 md:grid-cols-2">
          <FormField v-for="locale in Object.keys(values.date_formats)" :key="locale" icon="calendar"
            :label="String(locale).toUpperCase()" :name="`date_formats.${locale}`" :error="errors.date_formats">
            <FormSelect v-model="values.date_formats[locale]" :options="DATE_FORMAT_OPTIONS.map((value) => ({
              value, label: `${uiText(`admin.settings.dateFormat.${value}`)} · ${DATE_FORMAT_PREVIEW[value]}`,
            }))" />
          </FormField>
        </div>
      </SettingsSection>
      <SettingsSection :title="uiText('navigation.order.title')">
        <PublicHeaderOrderEditor v-model="values.public_header_order" v-model:icons="values.public_header_icons"
          v-model:hidden="values.public_header_hidden" :disabled="busy" />
      </SettingsSection>
      <div class="form-save-bar flex flex-wrap items-center justify-between gap-2">
        <div>
          <p v-if="error" role="alert" class="text-sm text-danger">{{ error }}</p>
          <p v-if="saved" role="status" class="text-sm text-success">{{ uiText('admin.ui.settings-saved') }}</p>
        </div>
        <UiButton icon="refresh" v-if="conflict" variant="secondary" @click="load">{{ uiText('admin.ui.reload-settings') }}</UiButton>
        <UiButton icon="save" v-else :loading="busy" type="submit">{{ uiText('common.ui.save-settings') }}</UiButton>
      </div>
    </UiForm>
    <SystemDatasetStatusPanel v-if="loaded" />
  </section>
</template>
