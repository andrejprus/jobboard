<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import * as apiRoutes from '@/generated/apiRoutes';

import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { FormErrorSummary, FormField, FormSelect } from '@/components/forms';
import { JobStatus } from '@/generated/enums';
import NotificationSettings from '@/components/notifications/NotificationSettings.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useDraftGuard } from '@/composables/useDraftGuard';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { saveEmployerSettings } from '@/modules/settings/api';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { computed, ref, useTemplateRef, watch } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import { panel, primaryButton, useWorkspaceData, useOperation } from '../../../composables/employerWorkspace';

const { data, error, errorState, loading, load } = useWorkspaceData(apiRoutes.audienceEmployerSettingsShow());
const { saving, notice, problem, errors, submit } = useOperation();
const validation = useFieldValidation(errors);
const auth = useAuthStore();
const notifications = useTemplateRef('notifications');
const visibility = ref();
const savedVisibility = ref();
const changed = computed(() => visibility.value !== savedVisibility.value);
watch([data, () => auth.user?.id], ([values, account], [, previousAccount]) => {
    if (!values && account === previousAccount) return;
    if (!changed.value || account !== previousAccount) visibility.value = values?.default_job_visibility;
    savedVisibility.value = values?.default_job_visibility;
});
const { confirmation } = useDraftGuard(
    () => changed.value || Boolean(notifications.value?.dirty),
    () => saving.value || Boolean(notifications.value?.saving),
);

function save() {
    const account = auth.user?.id;
    const selected = visibility.value;
    return submit(async () => {
        const response = await saveEmployerSettings({ default_job_visibility: selected });
        if (account !== auth.user?.id) return;
        savedVisibility.value = response.data.default_job_visibility;
        if (visibility.value === selected) visibility.value = savedVisibility.value;
    }, uiText('employer.ui.employer-settings-saved'));
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <PageHeader :title="uiText('employer.ui.employer-settings')" :description="uiText('employer.settings.intro')" />
  <NotificationSettings ref="notifications" audience="employer" />
  <WorkspaceStatus layout="form" :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <UiForm validation-route="audience.employer.settings.update" v-if="data" :class="panel" class="ui-editor-form" @submit="save">
      <FormErrorSummary :errors="errors" focus-on-error />
      <FormField :label="uiText('employer.ui.default-vacancy-visibility')" name="default_job_visibility" :loading="saving"
        :error="validation.messages('default_job_visibility')" class="sm:max-w-sm">
        <FormSelect v-model="visibility" :options="[
          { value: JobStatus.Active, label: uiText('common.ui.active') },
          { value: JobStatus.Closed, label: uiText('common.ui.closed') },
        ]" />
      </FormField>
      <OperationNotice :notice="notice" :problem="problem" />
      <UiRegion class="ui-editor-actions">
          <UiButton type="submit" :class="primaryButton" :loading="saving"><UiIcon name="save" size="inline" /> {{ uiText('common.ui.save-settings') }}</UiButton>
      </UiRegion>
    </UiForm>
  </WorkspaceStatus>
  <UiConfirmDialog v-bind="confirmation" />
</template>
