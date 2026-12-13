<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import { computed } from 'vue';
import { JobManagementSort, SortDirection } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';

const props = defineProps<{
    sort: JobManagementSort;
    direction: SortDirection;
    canSeeApplications: boolean;
    refreshing: boolean;
    loading: boolean;
}>();
const layout = defineModel<'table' | 'cards'>('layout', { required: true });
defineEmits<{ refresh: []; sort: [key: JobManagementSort, direction?: SortDirection] }>();

const { text: t } = useLanguageStore();
const orderLabel = computed(() => t(props.direction === SortDirection.Asc ? 'employer.jobs.ascending' : 'employer.jobs.descending'));
const sortChoices = computed(() => [
    { value: JobManagementSort.PublishedAt, label: t('common.ui.published') },
    { value: JobManagementSort.ExpiresAt, label: t('jobForm.fields.expiresOn') },
    { value: JobManagementSort.Title, label: t('common.ui.vacancy') },
    { value: JobManagementSort.Priority, label: t('common.ui.priority') },
    { value: JobManagementSort.ViewsCount, label: t('employer.ui.views') },
    ...(props.canSeeApplications ? [{ value: JobManagementSort.ApplicationsCount, label: t('navigation.admin.applications') }] : []),
]);
</script>

<template>
  <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <UiRegion layout="actions">
      <UiButton icon="layout" variant="secondary" :aria-pressed="layout === 'table'" @click="layout = 'table'">{{ t('employer.jobs.table') }}</UiButton>
      <UiButton icon="layout" variant="secondary" :aria-pressed="layout === 'cards'" @click="layout = 'cards'">{{ t('employer.jobs.cards') }}</UiButton>
      <UiButton variant="secondary" :loading="refreshing" :disabled="loading && !refreshing" @click="$emit('refresh')">
        <UiIcon name="refresh" size="button" />{{ t('components.states.refresh') }}
      </UiButton>
    </UiRegion>
    <div class="flex flex-wrap items-end gap-3">
      <FormField icon="sort" id="job-management-sort" :label="t('employer.jobs.sort')">
        <FormSelect :model-value="sort" :options="sortChoices" @update:model-value="$emit('sort', $event)" />
      </FormField>
      <UiButton variant="secondary" :aria-label="orderLabel + '. ' + t('employer.jobs.reverseOrder')" @click="$emit('sort', sort, direction === SortDirection.Asc ? SortDirection.Desc : SortDirection.Asc)">
        <template #leading><UiIcon name="sort" size="button" /></template>{{ orderLabel }}
      </UiButton>
    </div>
  </div>
</template>
