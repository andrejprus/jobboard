<script setup lang="ts">
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import { useLanguageStore } from '@/stores/language';
import { formatDate } from '@/localization/format';
import type { PlatformQualityReport } from '@/types/openapi.generated';

defineProps<{ report: PlatformQualityReport | null }>();
const language = useLanguageStore();
const { text: t } = language;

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

function date(value: string) {
    return formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current);
}
</script>

<template>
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
