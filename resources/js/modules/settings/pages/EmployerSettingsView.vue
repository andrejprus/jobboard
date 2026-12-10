<script setup>
import { DigestFrequency, JobStatus } from '@/generated/enums';
import FormError from '@/components/forms/FormError.vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { saveEmployerSettings } from '@/modules/settings/api';
import { useLanguageStore } from '@/stores/language';
import { reactive, watch } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import { field, panel, primaryButton, useWorkspaceData, useOperation } from '../../../composables/employerWorkspace';

const { data, error, loading, load } = useWorkspaceData('/settings');
const { saving, notice, problem, errors, submit } = useOperation();
const validation = useFieldValidation(errors);
const form = reactive({});
watch(data, (values) => { if (values) Object.assign(form, values); });

function save() {
    submit(() => saveEmployerSettings(form), uiText('employer.ui.employer-settings-saved'));
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <PageHeader :title="uiText('employer.ui.employer-settings')" :description="uiText('employer.settings.intro')" />
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <form v-if="data" :class="panel" class="max-w-2xl space-y-5" @submit.prevent="save">
      <label class="flex items-center gap-3 text-sm"><input v-model="form.notify_new_applications" v-bind="validation.attrs('notify_new_applications')" type="checkbox"> {{ uiText('employer.settings.applicationEmails') }}</label>
      <FormError :id="validation.id('notify_new_applications')" :messages="validation.messages('notify_new_applications')" />
      <label class="flex items-center gap-3 text-sm"><input v-model="form.notify_messages" v-bind="validation.attrs('notify_messages')" type="checkbox"> {{ uiText('employer.ui.notify-me-about-messages') }}</label>
      <FormError :id="validation.id('notify_messages')" :messages="validation.messages('notify_messages')" />
      <label class="block space-y-1 text-sm font-medium">
        <span>{{ uiText('employer.ui.digest-frequency') }}</span>
        <select v-model="form.digest" v-bind="validation.attrs('digest')" :class="field">
          <option :value="DigestFrequency.Off">{{ uiText('employer.ui.off') }}</option><option :value="DigestFrequency.Daily">{{ uiText('employer.ui.daily') }}</option><option :value="DigestFrequency.Weekly">{{ uiText('employer.ui.weekly') }}</option>
        </select>
      </label>
      <FormError :id="validation.id('digest')" :messages="validation.messages('digest')" />
      <label class="block space-y-1 text-sm font-medium">
        <span>{{ uiText('employer.ui.default-vacancy-visibility') }}</span>
        <select v-model="form.default_job_visibility" v-bind="validation.attrs('default_job_visibility')" :class="field">
          <option :value="JobStatus.Active">{{ uiText('common.ui.active') }}</option><option :value="JobStatus.Closed">{{ uiText('common.ui.closed') }}</option>
        </select>
      </label>
      <FormError :id="validation.id('default_job_visibility')" :messages="validation.messages('default_job_visibility')" />
      <OperationNotice :notice="notice" :problem="problem" />
      <button type="submit" :class="primaryButton" :disabled="saving">{{ uiText('common.ui.save-settings') }}</button>
    </form>
  </WorkspaceStatus>
</template>
