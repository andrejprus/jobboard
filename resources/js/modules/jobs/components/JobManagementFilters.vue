<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { useLanguageStore } from '@/stores/language';
import { jobLifecyclePresentation } from '@/components/data-display/enumStatus';
import UiButton from '@/components/ui/UiButton.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { humanize } from '@/composables/employerWorkspace';
import { jobLifecycleStates, jobPriorities } from '../utils/management';

const search = defineModel<string>('search', { required: true });
const lifecycle = defineModel<string>('lifecycle', { required: true });
const priority = defineModel<string>('priority', { required: true });
defineEmits<{ apply: []; clear: [] }>();

const { text: t } = useLanguageStore();
</script>

<template>
  <UiForm validation-route="audience.employer.jobs.index" class="workspace-panel mb-4 grid gap-3 items-start sm:grid-cols-2 xl:grid-cols-4" @submit="$emit('apply')">
    <FormField name="search" icon="search" id="job-management-search" :label="t('common.fields.search')" class="xl:col-span-2">
      <FormSearchActions>
        <FormSearchInput v-model="search" :maxlength="150" />
        <template #actions>
          <UiButton icon="filters" type="submit">{{ t('common.ui.apply-filters') }}</UiButton>
          <UiButton icon="restore" variant="secondary" @click="$emit('clear')"><span class="sr-only sm:not-sr-only">{{ t('employer.jobs.reset') }}</span></UiButton>
        </template>
      </FormSearchActions>
    </FormField>
    <FormField name="lifecycle" icon="verification" id="job-management-status" :label="t('common.ui.status')">
      <FormSelect v-model="lifecycle" :options="[{ value: '', label: t('common.ui.all-statuses') }, ...jobLifecycleStates.map((value) => ({ value, label: t(jobLifecyclePresentation[value].label, humanize(value)) }))]" />
    </FormField>
    <FormField name="priority" icon="statistics" id="job-management-priority" :label="t('common.ui.priority')">
      <FormSelect v-model="priority" :options="[{ value: '', label: t('jobs.ui.any') }, ...jobPriorities.map((value) => ({ value, label: humanize(value) }))]" />
    </FormField>
  </UiForm>
</template>
