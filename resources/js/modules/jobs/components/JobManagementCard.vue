<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import type { RouteLocationRaw } from 'vue-router';
import type { EmployerJobManagementRow } from '@/types/openapi.generated';
import { formatDate, humanize } from '@/composables/employerWorkspace';
import JobManagementTitle from './JobManagementTitle.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import { useLanguageStore } from '@/stores/language';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import JobManagementMetrics from './JobManagementMetrics.vue';

defineProps<{
    row: EmployerJobManagementRow;
    to: RouteLocationRaw;
    selectable: boolean;
    checked: boolean;
    selectionDisabled: boolean;
    disabled: boolean;
    selectionLabel: string;
}>();
defineEmits<{ toggle: [checked: boolean]; actions: [] }>();

const { text: t } = useLanguageStore();
</script>

<template>
  <UiCard as="article" data-test="job-management-card" class="employer-job-card">
    <div class="space-y-4">
      <JobManagementTitle :row="row" :to="to" card />
      <dl class="grid grid-cols-2 gap-3 text-sm">
        <UiDescriptionItem icon="calendar" :label="t('common.ui.published')" term-class="text-secondary">
            {{ formatDate(row.published_at) }}
        </UiDescriptionItem>
        <UiDescriptionItem icon="calendar" :label="t('jobForm.fields.expiresOn')" term-class="text-secondary">
            {{ formatDate(row.expires_at) }}
        </UiDescriptionItem>
        <UiDescriptionItem icon="candidates" :label="t('common.ui.responsible-recruiter')" term-class="text-secondary" value-class="wrap-anywhere">
            {{ row.recruiter?.name ?? t('employer.ui.unassigned') }}
        </UiDescriptionItem>
        <UiDescriptionItem icon="list-tree" :label="t('jobForm.ui.department')" term-class="text-secondary" value-class="wrap-anywhere">
            {{ row.department?.name ?? '—' }}
        </UiDescriptionItem>
        <UiDescriptionItem icon="statistics" :label="t('common.ui.priority')" term-class="text-secondary">
            {{ humanize(row.priority) }}
        </UiDescriptionItem>
      </dl>
      <JobManagementMetrics :job="row" class="rounded-lg bg-surface-muted p-3" />
    </div>
    <template #footer>
      <UiRegion layout="toolbar">
        <FormCheckbox icon="confirm" v-if="selectable" :model-value="checked" :disabled="selectionDisabled"
          :aria-label="selectionLabel" @update:model-value="$emit('toggle', $event)" />
        <UiButton icon="more" variant="secondary" :disabled="disabled" :aria-label="t('employer.jobs.actionsFor', undefined, { title: row.title })" @click="$emit('actions')">
          {{ t('common.ui.actions') }}
        </UiButton>
      </UiRegion>
    </template>
  </UiCard>
</template>
