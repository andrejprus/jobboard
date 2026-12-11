<script setup lang="ts">
import { computed } from 'vue';
import { jobLifecyclePresentation } from '@/components/data-display/enumStatus';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiPopover from '@/components/overlays/UiPopover.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiText from '@/components/ui/UiText.vue';
import { JobLifecycle } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{
    size: 'desktop' | 'tablet' | 'phone';
    state: 'ready' | 'loading' | 'empty' | 'error' | 'disabled' | 'selected';
}>();
const emit = defineEmits<{ retry: [] }>();
const keyword = defineModel<string>('keyword', { required: true });
const status = defineModel<string>('status', { required: true });
const selection = defineModel<number[] | null>('selection', { required: true });
const language = useLanguageStore();
const { text: t } = language;
const records = [
    { id: 1, titleKey: 'platform_theme.playground.sample_engineer', status: JobLifecycle.Active },
    { id: 2, titleKey: 'platform_theme.playground.sample_designer', status: JobLifecycle.Paused },
] as const;
const statusLabel = (value: JobLifecycle) => t(jobLifecyclePresentation[value].label);
const statusOptions = computed(() => records.map(({ status }) => ({ value: status, label: statusLabel(status) })));
const columns = [
    { key: 'title', labelKey: 'platform_theme.playground.vacancy' },
    { key: 'status', labelKey: 'common.ui.status' },
];
const rows = computed(() => {
    if (props.state === 'empty') return [];
    const query = keyword.value.trim().toLocaleLowerCase(language.current);
    return records.map((record) => ({ ...record, title: t(record.titleKey) })).filter(({ title, status: value }) =>
        (!status.value || value === status.value) && title.toLocaleLowerCase(language.current).includes(query));
});
const selectedIds = computed({
    get: () => props.state === 'selected' ? (selection.value ?? rows.value.slice(0, 1).map(({ id }) => id)) : [],
    set: (value: number[]) => { selection.value = value; },
});
</script>

<template>
  <div class="grid min-w-0 gap-4" data-test="theme-playground">
    <UiCard as="div" class="min-w-0">
      <div class="grid gap-3">
        <div class="space-y-1">
          <UiHeading as="p" size="sm" data-test="theme-playground-card-heading">{{ t('platform_theme.playground.vacancies') }}</UiHeading>
          <UiText tone="secondary" data-test="theme-playground-body-text">{{ t('platform_theme.playground.help') }}</UiText>
        </div>
        <div class="flex flex-wrap gap-3">
          <FormField icon="search" class="min-w-0 grow" :label="t('common.fields.search')" :disabled="props.state === 'disabled'"
            :error="props.state === 'error' ? t('platform_theme.playground.search_error') : undefined">
            <FormSearchInput v-model="keyword" maxlength="120" />
          </FormField>
          <FormField icon="verification" class="min-w-0 grow" :label="t('common.ui.status')" :disabled="props.state === 'disabled'">
            <FormSelect v-model="status" :options="statusOptions" :placeholder="t('platform_theme.playground.all_statuses')" />
          </FormField>
        </div>
        <UiPopover placement="bottom-start" :disabled="props.state === 'disabled' || props.state === 'loading'">
          <template #trigger="{ attrs }">
            <UiButton v-bind="attrs" type="button" icon="info" :disabled="props.state === 'disabled'"
              :loading="props.state === 'loading'" data-test="playground-details">
              {{ t('common.ui.details') }}
            </UiButton>
          </template>
          <template #default="{ close }">
            <div class="grid justify-items-start gap-2 p-3">
              <UiText size="sm">{{ t('platform_theme.playground.results', undefined, { count: rows.length }) }}</UiText>
              <UiButton icon="close" type="button" variant="secondary" size="sm" @click="close">{{ t('common.ui.close') }}</UiButton>
            </div>
          </template>
        </UiPopover>
      </div>
    </UiCard>
    <UiDataTable v-model:selected-ids="selectedIds" :columns="columns" :rows="rows" :caption="t('platform_theme.playground.vacancies')"
      :layout="props.size === 'phone' ? 'cards' : 'auto'" :loading="props.state === 'loading'" :disabled="props.state === 'disabled'"
      :selectable="props.state === 'selected'" :manage-columns="false" :retry-label="t('common.retry')"
      :empty-message="t('platform_theme.playground.empty_help')"
      :error="props.state === 'error' ? t('platform_theme.playground.table_error') : undefined" @retry="emit('retry')">
      <template #cell-status="{ value }">
        <UiStatusBadge :status="value as JobLifecycle" :label="statusLabel(value as JobLifecycle)" />
      </template>
    </UiDataTable>
  </div>
</template>
