<script setup>
import { inject } from 'vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useLanguageStore } from '@/stores/language';
import { JobCommand } from '@/generated/enums';
import { jobActionLabels } from '../utils/management';

defineProps({ action: { type: String, required: true }, job: Object, count: Number, error: String, saving: Boolean });
defineEmits(['confirm', 'cancel']);
const company = inject('selectedEmployerCompany', null);
const { text: t } = useLanguageStore();
</script>

<template>
  <UiConfirmDialog open :title="t(jobActionLabels[action])" :confirm-label="t(jobActionLabels[action])"
    :description="[job?.company?.name ?? company?.name, count ? t('employer.jobs.selectionCount', undefined, { count }) : job?.title,
        t('confirmation.hiring.closeJob')].filter(Boolean).join(' · ')"
    :confirm-icon="action === JobCommand.Archive ? 'archive' : 'inactive'" :error="error" :loading="saving" :close-on-confirm="false"
    @cancel="$emit('cancel')" @confirm="$emit('confirm')" />
</template>
