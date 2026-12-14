<script setup lang="ts">
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import { computed } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { TranslationPermission } from '@/generated/enums';
import { formatDate, formatNumber } from '@/localization/format';
import type { PlatformQualityDataset } from '@/types/openapi.generated';

const props = defineProps<{ datasets: PlatformQualityDataset[]; observedAt: string; fetching: boolean }>();
defineEmits<{ refresh: [] }>();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;

const datasetLinks = new Map([
    ['settings', { label: 'admin.ui.platform-settings', route: 'admin.settings', ability: 'admin.settings' }],
    ['languages', { label: 'navigation.admin.languages', route: 'admin.languages', ability: TranslationPermission.ManageLanguages }],
    ['references', { label: 'navigation.admin.references', route: 'admin.references', ability: 'admin.references' }],
    ['countries', { label: 'admin.seedData.countries', route: 'admin.geography', ability: 'admin.references' }],
    ['icons', { label: 'platform_quality.icons' }],
    ['themes', { label: 'navigation.admin.themes', route: 'admin.themes', ability: 'admin.settings' }],
    ['job-detail-sections', { label: 'navigation.admin.pageSections', route: 'admin.page-sections', ability: 'admin.settings' }],
]);

const observations = computed(() => props.datasets.map((dataset) => {
    const meta = datasetLinks.get(dataset.code);
    return {
        ...dataset,
        label: t(meta?.label ?? '', dataset.code),
        route: meta?.route && meta.ability && auth.can(meta.ability) ? { name: meta.route } : undefined,
    };
}));

function number(value: number) {
    return formatNumber(value, undefined, language.current);
}

function date(value: string) {
    return formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current);
}
</script>

<template>
  <SettingsSection :title="t('platform_quality.datasets')" :description="t('platform_quality.dataset_scope')">
    <UiRegion layout="toolbar">
      <p class="text-sm text-secondary">
        {{ t('platform_quality.observed_at') }} <time :datetime="observedAt">{{ date(observedAt) }}</time>
      </p>
      <UiButton icon="refresh" variant="secondary" :loading="fetching" @click="$emit('refresh')">{{ t('platform_quality.refresh') }}</UiButton>
    </UiRegion>
    <ul class="divide-y divide-subtle" role="list">
      <li v-for="dataset in observations" :key="dataset.code" class="space-y-2 py-4">
        <UiRegion layout="toolbar">
          <div class="ui-section-flow min-w-0 flex-1">
            <UiHeading as="h3" class="font-semibold text-strong">{{ dataset.label }}</UiHeading>
            <p class="text-sm text-secondary">
              {{ t('platform_quality.dataset_count', undefined, { present: number(dataset.present), expected: number(dataset.expected) }) }}
            </p>
          </div>
          <UiButton v-if="dataset.route" :to="dataset.route" icon="database" variant="secondary" size="sm">
            {{ t('platform_quality.open_dataset', undefined, { dataset: dataset.label }) }}
          </UiButton>
        </UiRegion>
        <p v-if="dataset.version" class="break-all text-sm text-secondary">
          {{ t('platform_quality.version') }} <bdi>{{ dataset.version }}</bdi>
        </p>
        <UiDisclosure v-if="dataset.missing_count" class="rounded-md border border-subtle bg-canvas" summary-class="cursor-pointer rounded-md px-3 py-2 text-sm font-medium" :summary="t('platform_quality.missing', undefined, { count: number(dataset.missing_count) })">
          <div class="space-y-2 px-3 pb-3">
            <p v-if="dataset.missing_count > dataset.missing_keys.length" class="text-sm text-secondary">
              {{ t('platform_quality.limited', undefined, { count: number(dataset.missing_keys.length) }) }}
            </p>
            <ul role="list" class="ui-wrap text-sm">
              <li v-for="key in dataset.missing_keys" :key="key" class="min-w-0">
                <code class="break-all"><bdi>{{ key }}</bdi></code>
              </li>
            </ul>
          </div>
        </UiDisclosure>
      </li>
    </ul>
  </SettingsSection>
</template>
