<script setup>
import * as apiRoutes from '@/generated/apiRoutes';

import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { FormErrorSummary, FormField, FormSelect } from '@/components/forms';
import { JobStatus } from '@/generated/enums';
import NotificationSettings from '@/components/notifications/NotificationSettings.vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { saveEmployerSettings } from '@/modules/settings/api';
import { useLanguageStore } from '@/stores/language';
import { reactive, watch } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import { panel, primaryButton, useWorkspaceData, useOperation } from '../../../composables/employerWorkspace';

const { data, error, errorState, loading, load } = useWorkspaceData(apiRoutes.audienceEmployerSettingsShow());
const { saving, notice, problem, errors, submit } = useOperation();
const validation = useFieldValidation(errors);
const form = reactive({});
watch(data, (values) => { if (values) Object.assign(form, values); });

function save() {
    submit(() => saveEmployerSettings({ default_job_visibility: form.default_job_visibility }), uiText('employer.ui.employer-settings-saved'));
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <PageHeader :title="uiText('employer.ui.employer-settings')" :description="uiText('employer.settings.intro')" />
  <NotificationSettings audience="employer" />
  <WorkspaceStatus layout="form" :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <UiForm validation-route="audience.employer.settings.update" v-if="data" :class="panel" class="min-w-0 space-y-5" @submit="save">
      <FormErrorSummary :errors="errors" focus-on-error />
      <FormField :label="uiText('employer.ui.default-vacancy-visibility')" name="default_job_visibility" :loading="saving"
        :error="validation.messages('default_job_visibility')" class="sm:max-w-sm">
        <FormSelect v-model="form.default_job_visibility">
          <template #options>
            <option :value="JobStatus.Active">{{ uiText('common.ui.active') }}</option>
            <option :value="JobStatus.Closed">{{ uiText('common.ui.closed') }}</option>
          </template>
        </FormSelect>
      </FormField>
      <OperationNotice :notice="notice" :problem="problem" />
      <UiButton type="submit" :class="primaryButton" :disabled="saving"><UiIcon name="save" size="inline" /> {{ uiText('common.ui.save-settings') }}</UiButton>
    </UiForm>
  </WorkspaceStatus>
</template>
