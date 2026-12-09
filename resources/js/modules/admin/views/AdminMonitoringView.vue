<script setup>
import { onMounted, ref } from 'vue';
import DataTable from '@/components/tables/DataTable.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StatCard from '@/components/ui/StatCard.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useAuthStore } from '@/stores/auth';
import { adminApi } from '../api';
import { copy } from '../copy';
import { useAdminQuery } from '../useAdminQuery';
import { readableValue } from '../workbench';

const auth = useAuthStore();
const period = ref('today');
const tab = ref('system');
const page = ref(1);
const { data, loading, error, load } = useAdminQuery((signal) => adminApi.get('/monitoring', { params: { period: period.value }, signal }));
const security = useAdminQuery((signal) => adminApi.get('/security', { params: { page: page.value }, signal }));
const eventColumns = [
    { key: 'id', label: 'ID' }, { key: 'type', label: 'Event' }, { key: 'user_id', label: 'User ID' },
    { key: 'ip', label: 'Source address' }, { key: 'created_at', label: 'Time' },
];
const routeColumns = [{ key: 'route', label: 'Endpoint' }, { key: 'requests', label: 'Requests' }];
const errorColumns = [...routeColumns, { key: 'status', label: 'HTTP status' }, { key: 'hour', label: 'Hour' }];
const queueColumns = [{ key: 'id', label: 'ID' }, { key: 'queue', label: 'Queue' }, { key: 'failed_at', label: 'Failed' }];

function showSecurity(next = 1) {
    tab.value = 'security';
    page.value = next;
    security.load();
}

function formatSize(bytes) {
    return bytes == null ? '—' : `${(bytes / 1_048_576).toLocaleString(undefined, { maximumFractionDigits: 2 })} MB`;
}

onMounted(load);
</script>

<template>
  <section class="mx-auto max-w-screen-2xl space-y-4">
    <PageHeader :title="copy.pages.monitoring.title" :description="copy.pages.monitoring.description" />
    <div v-if="auth.can('admin.security')" class="flex flex-wrap gap-2" aria-label="Monitoring views">
      <button type="button" class="rounded-md border border-slate-300 px-3 py-2 text-sm font-medium" :class="{ 'bg-slate-900 text-white': tab === 'system' }" :aria-pressed="tab === 'system'" @click="tab = 'system'">System health</button>
      <button type="button" class="rounded-md border border-slate-300 px-3 py-2 text-sm font-medium" :class="{ 'bg-slate-900 text-white': tab === 'security' }" :aria-pressed="tab === 'security'" @click="showSecurity()">Security center</button>
    </div>

    <template v-if="tab === 'system'">
      <label class="inline-flex items-center gap-2 text-sm font-medium">Period
        <select v-model="period" class="rounded-md border-slate-300 text-sm" @change="load">
          <option value="today">Today</option><option value="week">This week</option><option value="month">This month</option>
          <option value="year">This year</option><option value="all">All time</option>
        </select>
      </label>
      <StateBlock v-if="error" state="error" :message="error" action-label="Retry" @action="load" />
      <StateBlock v-else-if="loading && !data" state="loading" />
      <template v-else-if="data">
        <dl class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm sm:grid-cols-3">
          <div><dt class="text-slate-600">SQLite</dt><dd class="font-semibold capitalize">{{ data.database.status }} · {{ formatSize(data.database.size_bytes) }}</dd></div>
          <div><dt class="text-slate-600">Document storage</dt><dd class="font-semibold capitalize">{{ data.storage.status }} · {{ formatSize(data.storage.size_bytes) }}</dd></div>
          <div><dt class="text-slate-600">Runtime</dt><dd class="font-semibold">PHP {{ data.versions.php }} · Laravel {{ data.versions.laravel }}</dd></div>
        </dl>

        <div class="grid gap-3 sm:grid-cols-2 2xl:grid-cols-5" :aria-busy="loading">
          <StatCard label="API requests" :value="data.api.requests" />
          <StatCard label="Mean response (ms)" :value="data.api.average_response_ms ?? '—'" />
          <StatCard label="Slow SQL queries (100 ms+)" :value="data.api.slow_queries" />
          <StatCard label="API errors" :value="data.api.error_requests" />
          <StatCard label="Failed queue jobs" :value="data.failed_queue_jobs" />
        </div>

        <section class="space-y-2"><h2 class="text-sm font-semibold">API monitoring</h2><DataTable :columns="routeColumns" :rows="data.api.routes" caption="Request volume by endpoint" row-key="route" /></section>
        <section class="space-y-2"><h2 class="text-sm font-semibold">API error log</h2><DataTable :columns="errorColumns" :rows="data.api.errors" caption="API errors by endpoint and hour" /></section>
        <section class="space-y-2">
          <h2 class="text-sm font-semibold">Failed queue jobs</h2>
          <DataTable :columns="queueColumns" :rows="data.queue_failures" caption="Failed queue jobs">
            <template #cell-failed_at="{ value }">{{ readableValue('failed_at', value) }}</template>
          </DataTable>
        </section>
      </template>
    </template>
    <template v-else>
      <h2 class="text-sm font-semibold">Account activity</h2>
      <DataTable :columns="eventColumns" :rows="security.data.value ?? []" caption="Security events" :error="security.error.value"
        :loading="security.loading.value" :page="security.meta.value?.current_page ?? 1" :last-page="security.meta.value?.last_page ?? 1"
        :total="security.meta.value?.total ?? null" @retry="security.load" @update:page="showSecurity">
        <template #cell-type="{ value }">{{ readableValue('status', value) }}</template>
        <template #cell-created_at="{ value }">{{ readableValue('created_at', value) }}</template>
      </DataTable>
    </template>
  </section>
</template>
