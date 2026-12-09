<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import DataTable from '@/components/tables/DataTable.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useGeographyLabels } from '@/modules/geography/labels';
import PageHeader from '@/components/ui/PageHeader.vue';
import { errorMessage } from '@/services/api';
import { adminApi } from '../api';
import { copy } from '../copy';
import { useAdminQuery } from '../useAdminQuery';
import { readableValue } from '../workbench';

const { text } = useGeographyLabels();
const geographicKinds = ['countries', 'regions', 'cities'];
const kind = ref('categories');
const page = ref(1);
const record = ref(null);
const form = reactive({});
const error = ref('');
const busy = ref(false);
const filters = useAdminQuery((signal) => adminApi.get('/references', { signal }));
const entries = useAdminQuery((signal) => adminApi.get(`/references/${kind.value}`, { params: { page: page.value }, signal }));
const columns = [
    { key: 'id', label: 'ID' }, { key: 'code', label: 'Stable code' }, { key: 'name', label: 'Name' },
    { key: 'sort_order', label: 'Order' }, { key: 'active', label: 'Active' }, { key: 'registry_id', label: 'Registry ID' },
    { key: 'edit', label: 'Edit' },
];
const editing = computed(() => record.value !== null);

function changeKind() {
    page.value = 1;
    record.value = null;
    entries.load();
}

function showPage(next) {
    page.value = next;
    entries.load();
}

function edit(entry = {}) {
    record.value = entry;
    error.value = '';

    Object.assign(form, {
        name: entry.name ?? '', code: entry.code ?? '', description: entry.description ?? '',
        sort_order: entry.sort_order ?? 0, parent_id: entry.parent_id ?? '',
        labels: JSON.stringify(entry.labels ?? {}, null, 2), active: entry.active ?? true,
    });
}

async function save() {
    error.value = '';
    let labels;
    try {
        labels = JSON.parse(form.labels);
        if (!labels || Array.isArray(labels) || typeof labels !== 'object') throw new Error();
    } catch {
        error.value = 'Use a JSON object of language codes and translated names.';
        return;
    }

    busy.value = true;
    try {
        const { code, ...fields } = form;
        const payload = { ...fields, labels, parent_id: fields.parent_id === '' ? null : Number(fields.parent_id) };
        if (record.value.id) {
            await adminApi.patch(`/references/${kind.value}/${record.value.id}`, payload);
        } else {
            await adminApi.post(`/references/${kind.value}`, { ...payload, ...(code ? { code } : {}) });
        }
        record.value = null;
        await entries.load();
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

onMounted(() => { filters.load(); entries.load(); });
</script>

<template>
  <section class="mx-auto max-w-screen-2xl space-y-4">
    <PageHeader :title="copy.pages.references.title" :description="copy.pages.references.description">
      <template #actions><UiButton to="/admin/geography" variant="secondary">{{ text('title') }}</UiButton><button type="button" class="rounded-md bg-primary px-4 py-2 text-sm font-semibold text-on-primary" @click="edit()">Add entry</button></template>
    </PageHeader>
    <label class="inline-flex items-center gap-3 text-sm font-medium">Reference list
      <select v-model="kind" class="rounded-md border-control text-sm" @change="changeKind">
        <option v-for="item in (filters.data.value ?? ['categories']).filter((item) => !geographicKinds.includes(item))" :key="item" :value="item">{{ readableValue('status', item) }}</option>
      </select>
    </label>
    <DataTable :columns="columns" :rows="entries.data.value ?? []" caption="Reference entries"
      :error="entries.error.value" :loading="entries.loading.value" :page="entries.meta.value?.current_page ?? 1"
      :last-page="entries.meta.value?.last_page ?? 1" :total="entries.meta.value?.total ?? null"
      @retry="entries.load" @update:page="showPage">
      <template #cell-active="{ value }">{{ readableValue('active', value) }}</template>
      <template #cell-edit="{ row }"><button type="button" class="rounded-md border border-control px-2.5 py-1 text-xs font-semibold" @click="edit(row)">Edit</button></template>
    </DataTable>

    <form v-if="editing" class="grid gap-4 rounded-xl border border-subtle bg-surface p-5 text-sm sm:grid-cols-2" @submit.prevent="save">
      <h2 class="text-lg font-semibold sm:col-span-2">{{ record.id ? 'Edit reference entry' : 'New reference entry' }}</h2>
      <label class="font-medium">Name<input v-model.trim="form.name" required maxlength="150" class="mt-1 block w-full rounded-md border-control text-sm" /></label>
      <label class="font-medium">Stable code<input v-model.trim="form.code" :disabled="!!record.id" maxlength="80" pattern="[a-z0-9][a-z0-9_\-]*" placeholder="Generated from the name" class="mt-1 block w-full rounded-md border-control text-sm" /></label>
      <label class="font-medium">Sort order<input v-model.number="form.sort_order" type="number" min="0" max="100000" required class="mt-1 block w-full rounded-md border-control text-sm" /></label>
      <label class="font-medium">Parent registry ID<input v-model="form.parent_id" type="number" min="1" class="mt-1 block w-full rounded-md border-control text-sm" /></label>
      <label class="font-medium">Description<textarea v-model.trim="form.description" maxlength="2000" rows="4" class="mt-1 block w-full rounded-md border-control text-sm" /></label>
      <label class="font-medium">Localized names (JSON)<textarea v-model="form.labels" rows="4" required class="mt-1 block w-full rounded-md border-control font-mono text-sm" /></label>
      <label class="flex items-center gap-2 font-medium"><input v-model="form.active" type="checkbox" class="rounded" />Active</label>
      <div class="flex justify-end gap-2">
        <button type="button" class="rounded-md border border-control px-3 py-2" @click="record = null">Cancel</button>
        <button :disabled="busy" type="submit" class="rounded-md bg-primary px-4 py-2 font-semibold text-on-primary disabled:opacity-50">Save entry</button>
      </div>
      <p v-if="error" role="alert" class="text-danger sm:col-span-2">{{ error }}</p>
    </form>
  </section>
</template>
