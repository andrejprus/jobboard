<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiSpinner from '@/components/feedback/UiSpinner.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { AccountResponse } from '@/types/openapi.generated';
import { loadSystemDatasetStatus } from '../api';
import { useSettingsDatasetSync } from '../datasets/useSettingsDatasetSync';

const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const requested = ref(false);
const labels = new Map([
    ['settings', 'admin.ui.platform-settings'],
    ['languages', 'navigation.admin.languages'],
    ['references', 'navigation.admin.references'],
    ['countries', 'admin.seedData.countries'],
    ['icons', 'icons.picker.results'],
    ['themes', 'navigation.admin.themes'],
    ['job-detail-sections', 'navigation.admin.pageSections'],
]);

const queryKey = computed(() => ['admin', (auth.user as AccountResponse['data'] | null)?.id, language.current, 'system-data'] as const);
const { data, error, isFetching, refetch } = useQuery({
    queryKey,
    queryFn: ({ signal }) => loadSystemDatasetStatus({ signal }),
    enabled: requested,
    gcTime: 0,
    retry: false,
});
const { plan, notice, confirmationError, isPreviewing, isApplying, openPreview, closePreview, apply } = useSettingsDatasetSync(queryKey);

function check() {
    if (requested.value) return refetch();
    requested.value = true;
}

function count(present: number, expected: number) {
    return t('admin.seedData.count', undefined, {
        present: formatNumber(present, undefined, language.current),
        expected: formatNumber(expected, undefined, language.current),
    });
}
</script>

<template>
  <SettingsSection :title="t('admin.seedData.title')">
    <UiButton icon="confirm" variant="secondary" :loading="isFetching" @click="check">{{ t('admin.seedData.check') }}</UiButton>
    <StateBlock v-if="error" state="error" :message="errorMessage(error)" />
    <div v-else-if="data" :aria-busy="isFetching || undefined">
      <UiAlert :variant="data.data.complete ? 'success' : 'warning'" announce
        :message="data.data.complete ? t('admin.seedData.complete') : t('admin.seedData.incomplete')" />
      <dl class="divide-y divide-subtle">
        <div v-for="dataset in data.data.datasets" :key="dataset.code" class="space-y-1 py-3">
          <dt class="font-medium text-strong"><UiIcon name="settings" class="me-1" decorative /> {{ t(labels.get(dataset.code) ?? '', dataset.code) }}</dt>
          <dd class="text-sm text-secondary">
            {{ count(dataset.present, dataset.expected) }}
            <span v-if="dataset.version" class="ms-2 text-muted">{{ dataset.version }}</span>
          </dd>
          <dd v-if="dataset.missing.length" class="text-sm text-secondary">
            {{ t('admin.seedData.missing') }}
            <span v-if="dataset.missing.length < dataset.expected - dataset.present">
              {{ count(dataset.missing.length, dataset.expected - dataset.present) }}
            </span>
            <ul class="mt-1 flex flex-wrap gap-2" role="list">
              <li v-for="key in dataset.missing" :key="key"><code>{{ key }}</code></li>
            </ul>
          </dd>
          <dd v-if="dataset.code === 'settings'" class="space-y-2">
            <UiButton icon="view" variant="secondary" :aria-disabled="isPreviewing || undefined" @click="openPreview">
              <template v-if="isPreviewing" #leading><UiSpinner size="sm" /></template>
              {{ t('platform_datasets.preview') }}
            </UiButton>
            <UiAlert v-if="notice" :variant="notice.variant" :message="notice.message" announce />
          </dd>
        </div>
      </dl>
    </div>
    <UiConfirmDialog :open="plan !== null" :loading="isApplying" :close-on-confirm="false" variant="primary"
      :title="t('platform_datasets.confirm_title')" :description="t('platform_datasets.confirm_description')"
      :confirm-label="t('platform_datasets.confirm')" @cancel="closePreview" @confirm="apply">
      <ul v-if="plan" class="space-y-1" role="list">
        <li v-for="key in plan.missing" :key="key" class="break-all"><code>{{ key }}</code></li>
      </ul>
      <UiAlert v-if="confirmationError" variant="danger" :message="confirmationError" announce />
    </UiConfirmDialog>
  </SettingsSection>
</template>
