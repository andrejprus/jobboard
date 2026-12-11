<script setup lang="ts">
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import UiBadge from '@/components/data-display/UiBadge.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { TranslationPermission } from '@/generated/enums';
import { errorMessage } from '@/localization/apiErrors';
import { formatDate, formatNumber } from '@/localization/format';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { AccountResponse } from '@/types/openapi.generated';
import { loadPlatformQuality } from '../quality/api';

const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;

const { data, error, isPending, isFetching, refetch } = useQuery({
    queryKey: computed(() => ['admin', (auth.user as AccountResponse['data'] | null)?.id, language.current, 'platform-quality'] as const),
    queryFn: ({ signal }) => loadPlatformQuality({ signal }),
    select: (result) => result.data,
    gcTime: 0,
    retry: false,
});

const datasets = new Map([
    ['settings', { label: 'admin.ui.platform-settings', route: 'admin.settings', ability: 'admin.settings' }],
    ['languages', { label: 'navigation.admin.languages', route: 'admin.languages', ability: TranslationPermission.ManageLanguages }],
    ['references', { label: 'navigation.admin.references', route: 'admin.references', ability: 'admin.references' }],
    ['countries', { label: 'admin.seedData.countries', route: 'admin.geography', ability: 'admin.references' }],
    ['icons', { label: 'platform_quality.icons' }],
    ['themes', { label: 'navigation.admin.themes', route: 'admin.themes', ability: 'admin.settings' }],
    ['job-detail-sections', { label: 'navigation.admin.pageSections', route: 'admin.page-sections', ability: 'admin.settings' }],
]);

const statuses = new Map([
    ['passed', { key: 'platform_quality.gates.passed', tone: 'success' }],
    ['failed', { key: 'platform_quality.gates.failed', tone: 'danger' }],
    ['blocked', { key: 'platform_quality.gates.blocked', tone: 'warning' }],
    ['skipped', { key: 'platform_quality.gates.skipped', tone: 'neutral' }],
    ['not_applicable', { key: 'platform_quality.gates.not_applicable', tone: 'neutral' }],
]);

const environments = new Map([
    ['local', 'platform_quality.environments.local'],
    ['ci', 'platform_quality.environments.ci'],
]);

const observations = computed(() => data.value?.datasets.map((dataset) => {
    const meta = datasets.get(dataset.code);
    return {
        ...dataset,
        label: t(meta?.label ?? '', dataset.code),
        route: meta?.route && meta.ability && auth.can(meta.ability) ? { name: meta.route } : undefined,
    };
}));

const report = computed(() => data.value?.latest_report);

function number(value: number) {
    return formatNumber(value, undefined, language.current);
}

function date(value: string) {
    return formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current);
}
</script>

<template>
  <section class="space-y-5">
    <PageHeader :title="t('platform_quality.title')" :description="t('platform_quality.description')" />
    <StateBlock v-if="isPending" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="errorMessage(error)" :action-label="t('common.retry')" @action="refetch()" />
    <template v-else-if="data">
      <SettingsSection :title="t('platform_quality.datasets')" :description="t('platform_quality.dataset_scope')">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <p class="text-sm text-secondary">
            {{ t('platform_quality.observed_at') }} <time :datetime="data.observed_at">{{ date(data.observed_at) }}</time>
          </p>
          <UiButton icon="refresh" variant="secondary" :loading="isFetching" @click="refetch()">{{ t('platform_quality.refresh') }}</UiButton>
        </div>
        <ul class="divide-y divide-subtle" role="list">
          <li v-for="dataset in observations" :key="dataset.code" class="space-y-2 py-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div class="ui-section-flow min-w-0 flex-1">
                <UiHeading as="h3" class="font-semibold text-strong">{{ dataset.label }}</UiHeading>
                <p class="text-sm text-secondary">
                  {{ t('platform_quality.dataset_count', undefined, { present: number(dataset.present), expected: number(dataset.expected) }) }}
                </p>
              </div>
              <UiButton v-if="dataset.route" :to="dataset.route" icon="database" variant="secondary" size="sm">
                {{ t('platform_quality.open_dataset', undefined, { dataset: dataset.label }) }}
              </UiButton>
            </div>
            <p v-if="dataset.version" class="break-all text-sm text-secondary">
              {{ t('platform_quality.version') }} <bdi>{{ dataset.version }}</bdi>
            </p>
            <details v-if="dataset.missing_count" class="rounded-md border border-subtle bg-canvas">
              <summary class="cursor-pointer rounded-md px-3 py-2 text-sm font-medium">
                {{ t('platform_quality.missing', undefined, { count: number(dataset.missing_count) }) }}
              </summary>
              <div class="space-y-2 px-3 pb-3">
                <p v-if="dataset.missing_count > dataset.missing_keys.length" class="text-sm text-secondary">
                  {{ t('platform_quality.limited', undefined, { count: number(dataset.missing_keys.length) }) }}
                </p>
                <ul role="list" class="flex flex-wrap gap-2 text-sm">
                  <li v-for="key in dataset.missing_keys" :key="key" class="min-w-0">
                    <code class="break-all"><bdi>{{ key }}</bdi></code>
                  </li>
                </ul>
              </div>
            </details>
          </li>
        </ul>
      </SettingsSection>
      <SettingsSection :title="t('platform_quality.report')" :description="t('platform_quality.report_scope')">
        <p v-if="!report" class="text-sm text-secondary">{{ t('platform_quality.no_report') }}</p>
        <template v-else>
          <dl class="grid gap-3 sm:grid-cols-3">
            <UiDescriptionItem icon="settings" :label="t('platform_quality.checked_at')" term-class="text-sm text-secondary">
                <time :datetime="report.checked_at">{{ date(report.checked_at) }}</time>
            </UiDescriptionItem>
            <div>
              <dt class="text-sm text-secondary"><UiIcon name="settings" class="me-1" decorative /> {{ t('platform_quality.revision') }}</dt>
              <dd class="break-all"><bdi>{{ report.revision }}</bdi></dd>
              <dd v-if="report.worktree_dirty" class="text-sm text-secondary">{{ t('platform_quality.worktree_dirty') }}</dd>
            </div>
            <UiDescriptionItem icon="settings" :label="t('platform_quality.environment')" term-class="text-sm text-secondary">
                {{ t(environments.get(report.environment) ?? '', report.environment) }}
            </UiDescriptionItem>
          </dl>
          <ul class="divide-y divide-subtle" role="list">
            <li v-for="gate in report.gates" :key="gate.code" class="flex flex-wrap items-center justify-between gap-2 py-2">
              <code><bdi>{{ gate.code }}</bdi></code>
              <UiBadge :variant="statuses.get(gate.status)?.tone">{{ t(statuses.get(gate.status)?.key ?? '', gate.status) }}</UiBadge>
            </li>
          </ul>
        </template>
      </SettingsSection>
    </template>
  </section>
</template>
