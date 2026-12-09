<script setup>
import { onMounted, reactive, ref } from 'vue';
import DataTable from '@/components/tables/DataTable.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { errorMessage } from '@/services/api';
import { useLanguageStore } from '@/stores/language';
import { adminApi } from '../api';
import { copy } from '../copy';
import { useAdminQuery } from '../useAdminQuery';
import { download } from '../download';

const languages = useAdminQuery((signal) => adminApi.get('/languages', { signal }));
const interfaceLanguage = useLanguageStore();
const selected = ref(null);
const translation = ref(null);
const importText = ref('');
const importFile = ref(null);
const newLanguage = ref(false);
const model = reactive({ code: '', name: '', active: true, is_default: false });
const busy = ref(false);
const error = ref('');
const columns = [
    { key: 'code', label: 'Locale' }, { key: 'name', label: 'Language' }, { key: 'active', label: 'Status' },
    { key: 'translation_percent', label: 'Coverage' }, { key: 'edit', label: 'Manage' },
];

function edit(row) {
    selected.value = row;
    newLanguage.value = !row.code;
    error.value = '';
    translation.value = null;
    importText.value = '';
    Object.assign(model, { code: row.code ?? '', name: row.name ?? '', active: row.active ?? true, is_default: row.is_default ?? false });

    if (row.code) readVersion();
}

async function run(action) {
    busy.value = true;
    error.value = '';
    try {
        await action();
    } catch (failure) {
        error.value = failure?.response ? errorMessage(failure) : failure.message || errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

function readVersion(version) {
    return run(async () => {
        const locale = model.code;
        const response = await adminApi.get(`/translations/${encodeURIComponent(locale)}`, { params: { version: version || undefined } });
        if (model.code !== locale) return;
        translation.value = response.data;
        importText.value = JSON.stringify(response.data.entries, null, 2);
    });
}

function saveLanguage() {
    return run(async () => {
        const { code, ...settings } = model;
        const response = await adminApi.put(`/languages/${encodeURIComponent(code)}`, settings);
        selected.value = response.data;
        newLanguage.value = false;
        await Promise.all([languages.load(), interfaceLanguage.refresh()]);
        const translations = await adminApi.get(`/translations/${encodeURIComponent(code)}`);
        translation.value = translations.data;
        importText.value = JSON.stringify(translations.data.entries, null, 2);
    });
}

async function readFile(event) {
    const file = event.target.files?.[0];
    if (!file) return;
    if (file.size > 2_000_000) {
        error.value = 'Select a JSON file smaller than 2 MB.';
        return;
    }

    try {
        importText.value = await file.text();
    } catch {
        error.value = 'The selected file could not be read.';
    } finally {
        if (importFile.value) importFile.value.value = '';
    }
}

function importTranslations() {
    return run(async () => {
        let map;
        try {
            map = JSON.parse(importText.value);
            if (!map || Array.isArray(map) || typeof map !== 'object') throw new Error();
        } catch {
            throw new Error('Provide a JSON object of translation keys and text.');
        }
        translation.value = (await adminApi.put(`/translations/${encodeURIComponent(model.code)}`, { entries: map })).data;
        await Promise.all([languages.load(), interfaceLanguage.refresh()]);
        selected.value = languages.data.value?.find((language) => language.code === model.code) ?? selected.value;
    });
}

function exportTranslations() {
    const blob = new Blob([JSON.stringify(translation.value.entries, null, 2)], { type: 'application/json' });
    download(blob, `${model.code}-v${translation.value.version}.json`);
}

onMounted(languages.load);
</script>

<template>
  <section class="mx-auto max-w-screen-2xl space-y-4">
    <PageHeader :title="copy.pages.translations.title" :description="copy.pages.translations.description">
      <template #actions><button :disabled="busy" type="button" class="rounded-md bg-primary px-4 py-2 text-sm font-semibold text-on-primary" @click="edit({})">Add language</button></template>
    </PageHeader>
    <DataTable :columns="columns" :rows="languages.data.value ?? []" :loading="languages.loading.value" :error="languages.error.value" caption="Managed languages" row-key="code" @retry="languages.load">
      <template #cell-active="{ row }">{{ row.is_default ? 'Default' : row.active ? 'Active' : 'Inactive' }}</template>
      <template #cell-translation_percent="{ value }">{{ value }}%</template>
      <template #cell-edit="{ row }"><button :disabled="busy" type="button" class="rounded-md border border-control px-2.5 py-1 text-xs font-semibold" @click="edit(row)">Manage</button></template>
    </DataTable>
    <div v-if="selected" class="space-y-5 rounded-xl border border-subtle bg-surface p-5">
      <form class="flex flex-wrap items-end gap-4 text-sm" @submit.prevent="saveLanguage">
        <label class="font-medium">Locale<input v-model.trim="model.code" required :disabled="!newLanguage" pattern="[a-z]{2,3}(-[a-zA-Z]{2,4})?" class="mt-1 block w-28 rounded-md border-control text-sm" /></label>
        <label class="font-medium">Language name<input v-model.trim="model.name" required maxlength="80" class="mt-1 block rounded-md border-control text-sm" /></label>
        <label class="mb-2 flex items-center gap-2"><input v-model="model.active" type="checkbox" class="rounded" />Active</label>
        <label class="mb-2 flex items-center gap-2"><input v-model="model.is_default" type="checkbox" class="rounded" />Default language</label>
        <button :disabled="busy" type="submit" class="rounded-md border border-control px-3 py-2.5 font-semibold">Save language</button>
      </form>
      <StateBlock v-if="busy && !translation && !newLanguage" state="loading" />
      <form v-if="translation" class="space-y-3 border-t border-subtle pt-4 text-sm" @submit.prevent="importTranslations">
        <div class="flex flex-wrap items-end gap-3">
          <label class="font-medium">Version
            <select :value="translation.version" :disabled="busy" class="mt-1 block rounded-md border-control text-sm" @change="readVersion(Number($event.target.value))">
              <option v-if="!translation.versions.length" :value="0">No versions</option>
              <option v-for="version in translation.versions" :key="version.version" :value="version.version">Version {{ version.version }}</option>
            </select>
          </label>
          <button type="button" class="rounded-md border border-control px-3 py-2.5 font-semibold" @click="exportTranslations">Export JSON</button>
          <label class="max-w-72 font-medium">Load translation file
            <input ref="importFile" type="file" accept=".json,application/json" class="mt-1 block w-full text-sm file:mr-2 file:rounded-md file:border file:border-control file:bg-canvas file:px-2 file:py-1" @change="readFile" />
          </label>
        </div>
        <label class="block font-medium">Translations (JSON)
          <textarea v-model="importText" spellcheck="false" rows="9" required class="mt-1 block w-full rounded-md border-control font-mono text-sm" />
        </label>
        <details v-if="selected.missing?.length" class="rounded-md bg-canvas p-3">
          <summary class="cursor-pointer font-medium">{{ selected.missing.length }} missing keys</summary>
          <ul class="mt-2 max-h-56 overflow-y-auto font-mono text-xs"><li v-for="key in selected.missing" :key="key">{{ key }}</li></ul>
        </details>
        <button :disabled="busy" type="submit" class="rounded-md bg-primary px-4 py-2 font-semibold text-on-primary disabled:opacity-50">Import as new version</button>
      </form>
      <p v-if="error" role="alert" class="text-sm text-danger">{{ error }}</p>
    </div>
  </section>
</template>
