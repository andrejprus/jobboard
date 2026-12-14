<script setup>
import { useConfirmation } from '@/composables/useConfirmation';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import FieldActionSettings from '@/modules/settings/components/FieldActionSettings.vue';
import UiForm from '@/components/forms/UiForm.vue';
import FormGroup from '@/components/forms/FormGroup.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import UiButton from '@/components/ui/UiButton.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { platformUiChoices, platformUiDefaults, platformUiSwitches } from '@/composables/usePlatformUi';
import { useLanguageStore } from '@/stores/language';
import { computed, defineAsyncComponent, useTemplateRef } from 'vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import SystemDatasetStatusPanel from '@/modules/settings/components/SystemDatasetStatusPanel.vue';
import PublicHeaderOrderEditor from '@/modules/settings/components/PublicHeaderOrderEditor.vue';
import SettingsNavigator from '../settings/SettingsNavigator.vue';
import SettingsActions from '../settings/SettingsActions.vue';
import SettingsGuard from '../settings/SettingsGuard.vue';
import { usePlatformEditor } from '../settings/usePlatformEditor';
import { useCopy } from '../../../localization/cabinets/admin';
import professionalProfileForm from '../../../../../database/data/forms/candidate-professional.json';
import { DATE_FORMAT_OPTIONS, DATE_FORMAT_PREVIEW } from '@/localization/format';

const copy = useCopy();
const IconPicker = defineAsyncComponent(() => import('@/components/icon-picker/IconPicker.vue'));
const { values, groups, changed, registrationChanged, headlineBounds, loaded, loading, busy, conflict, saved, errors, error, save, undo, load } = usePlatformEditor();
const language = useLanguageStore();
const { text: uiText } = language;
const languages = computed(() => new Intl.DisplayNames([language.current], { type: 'language' }));
const dateChoices = computed(() => DATE_FORMAT_OPTIONS.map(value => ({
    value, label: [uiText('admin.settings.dateFormat.' + value), DATE_FORMAT_PREVIEW[value]].join(' · '),
})));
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
const guard = useTemplateRef('guard');
const { confirmation, runConfirmed, dismiss } = useConfirmation();

function saveSettings() {
    if (!registrationChanged.value) return save();
    void runConfirmed(() => ({
        title: uiText('admin.ui.allow-new-registrations'),
        description: uiText(values.registration_enabled ? 'confirmation.admin.registrationOpen' : 'confirmation.admin.registrationClosed'),
        confirmLabel: uiText('common.ui.save-settings'), confirmIcon: 'save',
        variant: values.registration_enabled ? 'primary' : 'danger', disabled: conflict.value,
    }), async () => {
        await save();
        if (conflict.value || Object.keys(errors.value).length) dismiss();
        return saved.value || error.value || false;
    });
}
</script>

<template>
  <UiRegion as="section" class="admin-settings space-y-5">
    <SettingsGuard ref="guard" :changed="changed" :busy="busy" />
    <AdminPageHeader :title="copy.pages.settings.title" :description="copy.pages.settings.description" />
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="error && !loaded" state="error" :message="error" :action-label="uiText('admin.ui.reload-settings')" @action="load" />
    <UiRegion v-else-if="loaded" class="settings-workspace">
      <SettingsNavigator :items="groups" rail />
      <UiRegion class="min-w-0 space-y-5">
        <UiForm validation-route="audience.admin.settings.update" :validation-values="values" class="ui-editor-form" @submit="saveSettings">
          <FormErrorSummary v-if="!confirmation.open" :errors="errors" focus-on-error />
          <FormGroup class="min-w-0 space-y-5" :disabled="busy">
            <SettingsSection id="general" tabindex="-1" :title="uiText('admin.ui.platform-settings')">
              <UiRegion class="ui-editor-grid">
                <FormField name="registration_enabled" :error="errors.registration_enabled">
                  <FormCheckbox icon="register" v-model="values.registration_enabled" :label="uiText('admin.ui.allow-new-registrations')" />
                </FormField>
                <FormField name="candidate_headline_clearable" :error="errors.candidate_headline_clearable">
                  <FormCheckbox icon="close" v-model="values.candidate_headline_clearable" :label="uiText('admin.settings.headlineClearable')" />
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
                <FormField icon="document" class="ui-editor-wide" :label="uiText('admin.ui.maintenance-banner')" name="maintenance_banner" :error="errors.maintenance_banner">
                  <FormTextarea v-model="values.maintenance_banner" maxlength="500" rows="3" />
                </FormField>
              </UiRegion>
            </SettingsSection>
            <SettingsSection id="appearance" tabindex="-1" :title="uiText('admin.appearance.title')">
              <UiRegion class="ui-editor-grid">
                <FormField v-for="(options, key) in platformUiChoices" :icon="fieldIcon(key)" :key="key" :label="uiText(choiceLabels[key][0])" :name="key" :error="errors[key]" required>
                  <FormSelect v-model="values[key]" :options="options.map((value, index) => ({ value, label: uiText(choiceLabels[key][index + 1]) }))" />
                </FormField>
                <FormField icon="palette" :label="uiText('admin.appearance.icon')" name="ui_brand_icon" :error="errors.ui_brand_icon" :loading="busy" required>
                  <IconPicker v-model="values.ui_brand_icon" :default-code="platformUiDefaults.ui_brand_icon" />
                </FormField>
              </UiRegion>
              <UiRegion class="ui-editor-grid border-t border-subtle pt-2">
                <FormField v-for="key in platformUiSwitches" :key="key" :name="key" :error="errors[key]">
                  <FormCheckbox :icon="fieldIcon(key)" v-model="values[key]" :label="uiText(switchLabels[key])" />
                </FormField>
              </UiRegion>
            </SettingsSection>
            <SettingsSection id="navigation" tabindex="-1" :title="uiText('navigation.order.title')">
              <PublicHeaderOrderEditor v-model="values.public_header_order" v-model:icons="values.public_header_icons"
                v-model:hidden="values.public_header_hidden" :disabled="busy" />
            </SettingsSection>
            <SettingsSection id="dates" tabindex="-1" :title="uiText('admin.settings.dateFormats')"
              :description="uiText('admin.settings.dateFormatsDescription')">
              <UiRegion class="ui-editor-grid">
                <FormField v-for="locale in Object.keys(values.date_formats)" :key="locale" icon="calendar"
                  :label="languages.of(locale) ?? locale" :name="'date_formats.' + locale"
                  :error="errors['date_formats.' + locale] ?? errors.date_formats" required>
                  <FormSelect v-model="values.date_formats[locale]" :options="dateChoices" :clearable="false" />
                </FormField>
              </UiRegion>
            </SettingsSection>
            <UiRegion id="field-actions" tabindex="-1" class="space-y-4">
              <FieldActionSettings v-model:candidate="values.candidate_field_actions" v-model:job="values.job_field_actions"
                :headline-clearable="values.candidate_headline_clearable" :headline-label="values.candidate_headline_label"
                :busy="busy" :candidate-error="errors.candidate_field_actions" :job-error="errors.job_field_actions" />
            </UiRegion>
          </FormGroup>
          <UiAlert v-if="error && !Object.keys(errors).length" variant="danger" :message="error" announce>
            <template v-if="conflict" #actions>
              <UiButton icon="refresh" variant="secondary" :aria-haspopup="changed ? 'dialog' : undefined" @click="guard?.reload(load)">{{ uiText('admin.ui.reload-settings') }}</UiButton>
            </template>
          </UiAlert>
          <SettingsActions :confirm="registrationChanged" :changed="changed" :busy="busy" :saving="busy" :blocked="conflict"
            :notice="saved ? uiText('admin.ui.settings-saved') : ''" @undo="undo" />
        </UiForm>
        <SystemDatasetStatusPanel id="datasets" tabindex="-1" />
      </UiRegion>
    </UiRegion>
    <UiConfirmDialog v-bind="confirmation" />
  </UiRegion>
</template>
