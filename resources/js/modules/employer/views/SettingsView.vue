<script setup>
import { reactive, watch } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import WorkspaceStatus from '../components/WorkspaceStatus.vue';
import OperationNotice from '../components/OperationNotice.vue';
import { employerApi } from '../api';
import { field, panel, primaryButton, useWorkspaceData, useOperation } from '../workspace';

const { data, error, loading, load } = useWorkspaceData('/settings');
const { saving, notice, problem, submit } = useOperation();
const form = reactive({});
watch(data, (values) => { if (values) Object.assign(form, values); });

function save() {
    submit(() => employerApi.patch('/settings', form), 'Employer settings saved.');
}
</script>

<template>
  <PageHeader title="Employer settings" description="Manage your personal hiring notifications and vacancy defaults." />
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <form v-if="data" :class="panel" class="max-w-2xl space-y-5" @submit.prevent="save">
      <label class="flex items-center gap-3 text-sm"><input v-model="form.notify_new_applications" type="checkbox"> Email me about new applications</label>
      <label class="flex items-center gap-3 text-sm"><input v-model="form.notify_messages" type="checkbox"> Notify me about messages</label>
      <label class="block space-y-1 text-sm font-medium">
        <span>Digest frequency</span>
        <select v-model="form.digest" :class="field">
          <option value="off">Off</option><option value="daily">Daily</option><option value="weekly">Weekly</option>
        </select>
      </label>
      <label class="block space-y-1 text-sm font-medium">
        <span>Default vacancy visibility</span>
        <select v-model="form.default_job_visibility" :class="field">
          <option value="active">Active</option><option value="closed">Closed</option>
        </select>
      </label>
      <OperationNotice :notice="notice" :problem="problem" />
      <button type="submit" :class="primaryButton" :disabled="saving">Save settings</button>
    </form>
  </WorkspaceStatus>
</template>
