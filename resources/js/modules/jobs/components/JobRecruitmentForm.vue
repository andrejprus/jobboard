<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { FormErrorSummary, FormField, FormInput } from '@/components/forms';
import FormSelect from '@/components/forms/FormSelect.vue';
import { jobPriorities } from '../utils/management';
import { useLanguageStore } from '@/stores/language';
import { panel, secondaryButton } from '@/composables/employerWorkspace';
import type { JobRecruitmentResponse } from '@/types/openapi.generated';

defineProps<{
    remaining: number | null;
    saving: boolean;
    canAssign: boolean;
    errors: Record<string, string[]>;
    recruiters: { id: number; name: string }[] | null;
    moreRecruiters: boolean;
    recruitersBusy: boolean;
    recruiterError?: string;
}>();
defineEmits<{ submit: []; more: [] }>();
const form = defineModel<Pick<JobRecruitmentResponse['data'], 'priority' | 'openings' | 'assigned_to'>>({ required: true });

const { text: t } = useLanguageStore();
</script>

<template>
  <UiForm validation-route="audience.employer.jobs.recruitment.update" :class="panel" class="space-y-3" @submit="$emit('submit')">
    <UiHeading as="h2" class="font-semibold">{{ t('employer.ui.recruitment-targets') }}</UiHeading>
    <p v-if="remaining !== null" class="text-sm text-secondary">{{ t('employer.ui.value1-open-positions', undefined, { value1: (remaining) }) }}</p>
    <FormErrorSummary :errors="errors" focus-on-error />
    <fieldset :disabled="!canAssign || saving" class="grid gap-3 sm:grid-cols-2">
      <FormField name="priority" :label="t('common.ui.priority')" :error="errors.priority" :loading="saving">
        <FormSelect v-model="form.priority" :options="jobPriorities.map((value) => ({ value, label: t('common.priority.' + value) }))" />
      </FormField>
      <FormField icon="statistics" :label="t('employer.ui.number-of-openings')" required name="openings" :error="errors.openings" :loading="saving">
        <FormInput v-model.number="form.openings" type="number" min="1" max="10000" />
      </FormField>
      <FormField icon="candidates" :label="t('common.ui.responsible-recruiter')" name="assigned_to" :error="errors.assigned_to" :loading="saving" class="sm:col-span-2">
        <FormSelect v-model="form.assigned_to">
          <template #options>
            <option :value="null">{{ t('employer.ui.unassigned') }}</option>
            <option v-for="recruiter in recruiters ?? []" :key="recruiter.id" :value="recruiter.id">{{ recruiter.name }}</option>
          </template>
        </FormSelect>
      </FormField>
      <UiButton variant="secondary" v-if="moreRecruiters" type="button" :class="secondaryButton" :disabled="recruitersBusy" @click="$emit('more')">
        <UiIcon name="forward" size="inline" /> {{ t('jobs.search.next') }}
      </UiButton>
      <p v-if="recruiterError && recruiters?.length" class="text-sm text-danger" role="alert">{{ recruiterError }}</p>
    </fieldset>
    <UiButton variant="secondary" v-if="canAssign" type="submit" :class="secondaryButton" :disabled="saving"><UiIcon name="save" size="inline" /> {{ t('employer.ui.save-recruitment-targets') }}</UiButton>
  </UiForm>
</template>
