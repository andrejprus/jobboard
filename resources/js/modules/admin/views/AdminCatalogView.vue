<script setup>
import { computed, reactive, ref, watch } from 'vue';
import DataTable from '@/components/tables/DataTable.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import AdminRecordDetail from '../components/AdminRecordDetail.vue';
import { useAuthStore } from '@/stores/auth';
import { copy } from '../copy';
import { adminApi } from '../api';
import { catalogs, readableValue } from '../workbench';
import { useAdminQuery } from '../useAdminQuery';
import { download } from '../download';

const props = defineProps({ page: { type: String, required: true } });
const auth = useAuthStore();
const definition = computed(() => props.page === 'verification' ? { ...catalogs.companies, ...catalogs.verification } : catalogs[props.page]);
const fields = reactive({ search: '', status: '', moderation_status: '', role: '' });
const pagination = reactive({ page: 1, sort: undefined, direction: 'desc' });
const sort = computed(() => ({ key: pagination.sort, dir: pagination.direction }));
const selected = ref(null);
const exportVisible = ref(false);
const justification = ref('');
const exporting = ref(false);
const exportError = ref('');
const columns = computed(() => definition.value.detail
    ? [...definition.value.columns, { key: 'detail', label: 'Details' }]
    : definition.value.columns);

const { data, meta, loading, error, load } = useAdminQuery((signal) => adminApi.get(definition.value.detail || `/${props.page}`, {
    params: Object.fromEntries(Object.entries({ ...fields, ...pagination }).filter(([, value]) => value !== '')),
    signal,
}));

function applyFilters() {
    pagination.page = 1;
    selected.value = null;
    load();
}

function applySort({ key, dir }) {
    pagination.sort = key;
    pagination.direction = dir;
    applyFilters();
}

function showPage(page) {
    pagination.page = page;
    selected.value = null;
    load();
}

async function exportUsers() {
    exporting.value = true;
    exportError.value = '';
    try {
        download(await adminApi.post('/users/export', { justification: justification.value }, { responseType: 'blob' }), 'jobboard-users.csv');
        exportVisible.value = false;
        justification.value = '';
    } catch (failure) {
        exportError.value = await mediaError(failure);
    } finally {
        exporting.value = false;
    }
}

async function mediaError(failure) {
    try {
        return JSON.parse(await failure.response?.data?.text()).message;
    } catch {
        return 'Could not export the catalog.';
    }
}

watch(() => props.page, () => {
    fields.search = '';
    fields.status = definition.value.preset ?? '';
    fields.moderation_status = '';
    fields.role = '';
    pagination.sort = undefined;
    pagination.direction = 'desc';
    exportVisible.value = false;
    applyFilters();
}, { immediate: true });
</script>

<template>
  <section class="mx-auto max-w-screen-2xl space-y-4">
    <PageHeader :title="copy.pages[page].title" :description="copy.pages[page].description">
      <template v-if="page === 'users' && auth.can('admin.users.export')" #actions>
        <button type="button" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium hover:bg-slate-50" @click="exportVisible = !exportVisible">Export CSV</button>
      </template>
    </PageHeader>

    <form v-if="exportVisible" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4" @submit.prevent="exportUsers">
      <label class="min-w-52 flex-1 text-sm font-medium">Export justification
        <input v-model.trim="justification" required minlength="10" maxlength="500" class="mt-1 block w-full rounded-md border-slate-300 text-sm" />
      </label>
      <button type="submit" class="rounded-md bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white" :disabled="exporting">Download catalog</button>
      <p v-if="exportError" role="alert" class="w-full text-sm text-red-700">{{ exportError }}</p>
    </form>

    <form v-if="definition.search || definition.statuses" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4" aria-label="Catalog filters" @submit.prevent="applyFilters">
      <label v-if="definition.search" class="min-w-48 flex-1 text-sm font-medium text-slate-700">Search
        <input v-model.trim="fields.search" type="search" maxlength="255" class="mt-1 block w-full rounded-md border-slate-300 text-sm" />
      </label>
      <label v-if="definition.statuses" class="text-sm font-medium text-slate-700">Status
        <select v-model="fields.status" class="mt-1 block rounded-md border-slate-300 text-sm">
          <option value="">All statuses</option>
          <option v-for="status in definition.statuses" :key="status" :value="status">{{ readableValue('status', status) }}</option>
        </select>
      </label>
      <label v-if="definition.roles" class="text-sm font-medium text-slate-700">Role
        <select v-model="fields.role" class="mt-1 block rounded-md border-slate-300 text-sm">
          <option value="">All roles</option>
          <option v-for="role in definition.roles" :key="role" :value="role">{{ readableValue('role', role) }}</option>
        </select>
      </label>
      <label v-if="page === 'jobs'" class="text-sm font-medium text-slate-700">Moderation
        <select v-model="fields.moderation_status" class="mt-1 block rounded-md border-slate-300 text-sm">
          <option value="">All decisions</option>
          <option v-for="status in ['approved', 'hidden', 'rejected', 'corrections_requested']" :key="status" :value="status">{{ readableValue('moderation_status', status) }}</option>
        </select>
      </label>
      <button type="submit" class="rounded-md bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-700">Apply filters</button>
    </form>

    <DataTable :columns="columns" :rows="data ?? []" :caption="copy.pages[page].title" :loading="loading" :error="error"
      :page="meta?.current_page ?? 1" :last-page="meta?.last_page ?? 1" :total="meta?.total ?? null" :sort="sort"
      @retry="load" @sort="applySort" @update:page="showPage">
      <template v-for="column in definition.columns" :key="column.key" #[`cell-${column.key}`]="{ value }">{{ readableValue(column.key, value) }}</template>
      <template #cell-detail="{ row }">
        <button type="button" class="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-semibold hover:bg-slate-50" :aria-expanded="selected?.id === row.id" @click="selected = selected?.id === row.id ? null : row">Open</button>
      </template>
    </DataTable>

    <AdminRecordDetail v-if="selected" :key="`${page}-${selected.id}`" :path="definition.detail" :row="selected" @close="selected = null" @updated="load" />
  </section>
</template>
