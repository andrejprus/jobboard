<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { FormErrorSummary, FormField, FormInput } from '@/components/forms';
import FormSelect from '@/components/forms/FormSelect.vue';
import { JobCommand } from '@/generated/enums';
import { jobActionLabels } from '../utils/management';
import { useLanguageStore } from '@/stores/language';
import { panel, primaryButton } from '@/composables/employerWorkspace';

defineProps<{ actions: JobCommand[]; saving: boolean; canRunAction: boolean; errors: Record<string, string[]> }>();
defineEmits<{ submit: [] }>();
const selectedAction = defineModel<string>('action', { required: true });
const expiresAt = defineModel<string>('expiresAt', { required: true });

const { text: t } = useLanguageStore();
</script>

<template>
  <UiForm validation-route="audience.employer.jobs.action" :class="panel" class="space-y-3" @submit="$emit('submit')">
    <UiHeading as="h2" class="font-semibold">{{ t('jobs.lifecycle.title') }}</UiHeading>
    <FormErrorSummary :errors="errors" focus-on-error />
    <FormField name="action" :label="t('common.ui.action')" :loading="saving" :error="errors.action" required>
      <FormSelect v-model="selectedAction" :placeholder="t('employer.ui.choose-an-action')"
        :options="actions.map((value) => ({ value, label: t(jobActionLabels[value]) }))" />
    </FormField>
    <FormField name="expires_at" :error="errors.expires_at" :loading="saving" :label="t('employer.ui.new-expiration')" v-if="selectedAction === JobCommand.Extend" required>
      <FormInput v-model="expiresAt" type="datetime-local" />
    </FormField>
    <UiButton type="submit" :aria-haspopup="selectedAction === JobCommand.Close || selectedAction === JobCommand.Archive ? 'dialog' : undefined" :class="primaryButton" :disabled="saving || !canRunAction"><UiIcon name="confirm" size="inline" /> {{ t('common.ui.apply-action') }}</UiButton>
  </UiForm>
</template>
