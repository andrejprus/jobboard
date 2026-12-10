<script setup>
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
import { onMounted, reactive, ref } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useCopy } from '../../../localization/cabinets/admin';

const copy = useCopy();
const platform = usePlatformUi();
const values = reactive({ registration_enabled: true, maintenance_banner: '', max_active_jobs_per_employer: 0, ...platformUiDefaults });
const choiceLabels = {
    ui_density: ['admin.appearance.density', 'admin.appearance.compact', 'admin.appearance.comfortable'],
    ui_card_radius: ['admin.appearance.radius', 'admin.appearance.radiusStandard', 'admin.appearance.radiusSoft'],
    ui_motion: ['admin.appearance.motion', 'admin.appearance.motionStandard', 'admin.appearance.motionFast'],
    ui_sidebar_default: ['admin.appearance.sidebar', 'navigation.expand', 'navigation.collapse'],
    ui_brand_icon: ['admin.appearance.icon', 'navigation.public.jobs', 'navigation.public.companies'],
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
const errors = ref({});
const busy = ref(false);

async function load() {
    loading.value = true;
    error.value = '';
    try {
        Object.assign(values, (await loadPlatformSettings()).data);
        loaded.value = true;
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        loading.value = false;
    }
}

async function save() {
    busy.value = true;
    saved.value = false;
    error.value = '';
    errors.value = {};
    try {
        Object.assign(values, (await savePlatformSettings(values)).data);
        platform.apply(values);
        saved.value = true;
    } catch (failure) {
        errors.value = validationErrors(failure);
        error.value = errorMessage(failure);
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
    <form v-else class="space-y-5" @submit.prevent="save">
      <FormErrorSummary :errors="errors" focus-on-error />
      <SettingsSection :title="uiText('admin.ui.platform-settings')">
        <div class="grid gap-4 md:grid-cols-2">
          <FormField name="registration_enabled" :error="errors.registration_enabled">
            <FormCheckbox v-model="values.registration_enabled" :label="uiText('admin.ui.allow-new-registrations')" />
          </FormField>
          <FormField :label="uiText('admin.settings.vacancyLimit')" name="max_active_jobs_per_employer"
            :description="uiText('admin.settings.unlimitedLimit')" :error="errors.max_active_jobs_per_employer" required>
            <FormInput v-model.number="values.max_active_jobs_per_employer" type="number" min="0" max="10000" :clearable="false" />
          </FormField>
          <FormField class="md:col-span-2" :label="uiText('admin.ui.maintenance-banner')" name="maintenance_banner" :error="errors.maintenance_banner">
            <FormTextarea v-model="values.maintenance_banner" maxlength="500" rows="3" />
          </FormField>
        </div>
      </SettingsSection>
      <SettingsSection :title="uiText('admin.appearance.title')">
        <div class="grid gap-4 md:grid-cols-2">
          <FormField v-for="(options, key) in platformUiChoices" :key="key" :label="uiText(choiceLabels[key][0])" :name="key" :error="errors[key]" required>
            <FormSelect v-model="values[key]" :options="options.map((value, index) => ({ value, label: uiText(choiceLabels[key][index + 1]) }))" />
          </FormField>
        </div>
        <div class="grid gap-x-4 border-t border-subtle pt-2 md:grid-cols-2">
          <FormField v-for="key in platformUiSwitches" :key="key" :name="key" :error="errors[key]">
            <FormCheckbox v-model="values[key]" :label="uiText(switchLabels[key])" />
          </FormField>
        </div>
      </SettingsSection>
      <div class="form-save-bar flex flex-wrap items-center justify-between gap-2">
        <div>
          <p v-if="error" role="alert" class="text-sm text-danger">{{ error }}</p>
          <p v-if="saved" role="status" class="text-sm text-success">{{ uiText('admin.ui.settings-saved') }}</p>
        </div>
        <UiButton :loading="busy" type="submit">{{ uiText('common.ui.save-settings') }}</UiButton>
      </div>
    </form>
  </section>
</template>
