<script setup>
import UiDescriptionList from '@/components/data-display/UiDescriptionList.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { FormField, FormSelect } from '@/components/forms';
import UiButton from '@/components/ui/UiButton.vue';
import { listSecurityEvents, loadMonitoring } from '@/modules/admin/api';
import { computed, onMounted, ref } from 'vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import UiStatCard from '@/components/charts/UiStatCard.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import { useCopy } from '../../../localization/cabinets/admin';
import { useAdminQuery } from '../composables/useAdminQuery';
import { readableValue } from '../workbench';

const copy = useCopy();
const auth = useAuthStore();
const language = useLanguageStore();
const period = ref('today');
const tab = ref('system');
const page = ref(1);
const { data, loading, error, load } = useAdminQuery((signal) => loadMonitoring({ params: { period: period.value }, signal }));
const security = useAdminQuery((signal) => listSecurityEvents({ params: { page: page.value }, signal }));
const eventColumns = [
    { key: 'id', labelKey: 'admin.ui.id' }, { key: 'type', labelKey: 'admin.ui.event' }, { key: 'user_id', labelKey: 'admin.ui.user-id' },
    { key: 'ip', labelKey: 'admin.ui.source-address' }, { key: 'created_at', labelKey: 'admin.ui.time' },
];
const routeColumns = [{ key: 'route', labelKey: 'admin.ui.endpoint' }, { key: 'requests', labelKey: 'admin.ui.requests' }];
const errorColumns = [...routeColumns, { key: 'status', labelKey: 'admin.ui.http-status' }, { key: 'hour', labelKey: 'admin.ui.hour' }];
const queueColumns = [{ key: 'id', labelKey: 'admin.ui.id' }, { key: 'queue', labelKey: 'admin.ui.queue' }, { key: 'failed_at', labelKey: 'admin.ui.failed' }];

function showSecurity(next = 1) {
    tab.value = 'security';
    page.value = next;
    security.load();
}

function formatSize(bytes) {
    return bytes == null ? '—' : formatNumber(bytes / 1_000_000, { style: 'unit', unit: 'megabyte', maximumFractionDigits: 2 }, language.current);
}

const statusLabels = {
    ok: 'admin.health.ok',
    error: 'admin.health.error',
    unavailable: 'admin.health.unavailable',
    read_only: 'admin.health.readOnly',
};

const { text: uiText } = language;
const periodOptions = computed(() => [
    { value: 'today', label: uiText('admin.ui.today') },
    { value: 'week', label: uiText('admin.ui.this-week') },
    { value: 'month', label: uiText('admin.ui.this-month') },
    { value: 'year', label: uiText('admin.ui.this-year') },
    { value: 'all', label: uiText('admin.ui.all-time') },
]);
const healthLabel = (status) => uiText(statusLabels[status] ?? statusLabels.unavailable);
onMounted(load);
</script>

<template>
  <UiRegion as="section" class="space-y-4">
    <AdminPageHeader :title="copy.pages.monitoring.title" :description="copy.pages.monitoring.description" />
    <UiRegion v-if="auth.can('admin.security')" layout="actions" :aria-label="uiText('admin.ui.monitoring-views')">
      <UiButton icon="monitoring" :variant="tab === 'system' ? 'primary' : 'secondary'" :aria-pressed="tab === 'system'" @click="tab = 'system'">{{ uiText('admin.ui.system-health') }}</UiButton>
      <UiButton icon="security" :variant="tab === 'security' ? 'primary' : 'secondary'" :aria-pressed="tab === 'security'" @click="showSecurity()">{{ uiText('admin.ui.security-center') }}</UiButton>
    </UiRegion>

    <template v-if="tab === 'system'">
      <FormField icon="calendar" :label="uiText('admin.ui.period')">
        <FormSelect v-model="period" :options="periodOptions" @change="load" />
      </FormField>
      <StateBlock v-if="error" state="error" :message="error" :action-label="uiText('common.retry')" @action="load" />
      <StateBlock v-else-if="loading && !data" state="loading" />
      <template v-else-if="data">
        <UiDescriptionList class="ui-surface grid gap-3 p-4 text-sm sm:grid-cols-3">
          <UiDescriptionItem icon="settings" :label="uiText('admin.ui.sqlite')" term-class="text-secondary" value-class="font-semibold">
              {{ healthLabel(data.database.status) }} · {{ formatSize(data.database.size_bytes) }}
          </UiDescriptionItem>
          <UiDescriptionItem icon="settings" :label="uiText('admin.ui.document-storage')" term-class="text-secondary" value-class="font-semibold">
              {{ healthLabel(data.storage.status) }} · {{ formatSize(data.storage.size_bytes) }}
          </UiDescriptionItem>
          <UiDescriptionItem icon="time" :label="uiText('admin.ui.runtime')" term-class="text-secondary" value-class="font-semibold">
              {{ uiText('admin.ui.php-value1-laravel-value2', undefined, { value1: (data.versions.php), value2: (data.versions.laravel) }) }}
          </UiDescriptionItem>
        </UiDescriptionList>

        <UiRegion class="grid gap-3 sm:grid-cols-2 2xl:grid-cols-5" :aria-busy="loading">
          <UiStatCard :label="uiText('admin.ui.api-requests')" :value="data.api.requests" />
          <UiStatCard :label="uiText('admin.ui.mean-response-ms')" :value="data.api.average_response_ms ?? '—'" />
          <UiStatCard :label="uiText('admin.monitoring.slowQueries')" :value="data.api.slow_queries" />
          <UiStatCard :label="uiText('admin.ui.api-errors')" :value="data.api.error_requests" />
          <UiStatCard :label="uiText('admin.ui.failed-queue-jobs')" :value="data.failed_queue_jobs" />
        </UiRegion>

        <UiRegion as="section" class="space-y-2"><UiHeading as="h2" class="text-section-heading">{{ uiText('admin.ui.api-monitoring') }}</UiHeading><UiDataTable table-key="admin.monitoring-routes" :columns="routeColumns" :rows="data.api.routes" :caption="uiText('admin.ui.request-volume-by-endpoint')" row-key="route" /></UiRegion>
        <UiRegion as="section" class="space-y-2">
          <UiHeading as="h2" class="text-section-heading">{{ uiText('admin.ui.api-error-log') }}</UiHeading>
          <UiDataTable table-key="admin.monitoring-errors" :columns="errorColumns" :rows="data.api.errors" :caption="uiText('admin.monitoring.errorsByEndpoint')">
            <template #cell-hour="{ value }">{{ readableValue('hour', value, language) }}</template>
          </UiDataTable>
        </UiRegion>
        <UiRegion as="section" class="space-y-2">
          <UiHeading as="h2" class="text-section-heading">{{ uiText('admin.ui.failed-queue-jobs') }}</UiHeading>
          <UiDataTable table-key="admin.monitoring-queues" :columns="queueColumns" :rows="data.queue_failures" :caption="uiText('admin.ui.failed-queue-jobs')">
            <template #cell-failed_at="{ value }">{{ readableValue('failed_at', value, language) }}</template>
          </UiDataTable>
        </UiRegion>
      </template>
    </template>
    <template v-else>
      <UiHeading as="h2" class="text-section-heading">{{ uiText('admin.ui.account-activity') }}</UiHeading>
      <UiDataTable table-key="admin.monitoring-events" :columns="eventColumns" :rows="security.data.value ?? []" :caption="uiText('admin.ui.security-events')" :error="security.error.value" :error-state="security.errorState.value"
        :loading="security.loading.value" :page="security.meta.value?.current_page ?? 1" :last-page="security.meta.value?.last_page ?? 1"
        :total="security.meta.value?.total ?? null" @retry="security.load" @update:page="showSecurity">
        <template #cell-type="{ value }">{{ readableValue('status', value, language) }}</template>
        <template #cell-created_at="{ value }">{{ readableValue('created_at', value, language) }}</template>
      </UiDataTable>
    </template>
  </UiRegion>
</template>
