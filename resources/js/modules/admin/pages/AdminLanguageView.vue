<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import { listManagedLanguages, loadTranslation, publishTranslation, saveManagedLanguage } from '@/modules/admin/api';
import { onMounted, reactive, ref } from 'vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import { useCopy } from '../../../localization/cabinets/admin';
import { useAdminQuery } from '../composables/useAdminQuery';
import { download } from '../download';

const copy = useCopy();
const languages = useAdminQuery((signal) => listManagedLanguages({ signal }));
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
    { key: 'code', labelKey: 'admin.ui.locale' }, { key: 'name', labelKey: 'candidate.settings.language' }, { key: 'active', labelKey: 'common.ui.status' },
    { key: 'translation_percent', labelKey: 'admin.ui.coverage' }, { key: 'edit', labelKey: 'admin.ui.manage' },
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
        const response = await loadTranslation(encodeURIComponent(locale), { params: { version: version || undefined } });
        if (model.code !== locale) return;
        translation.value = response.data;
        importText.value = JSON.stringify(response.data.entries, null, 2);
    });
}

function saveLanguage() {
    return run(async () => {
        const { code, ...settings } = model;
        const response = await saveManagedLanguage(encodeURIComponent(code), settings);
        selected.value = response.data;
        newLanguage.value = false;
        await Promise.all([languages.load(), interfaceLanguage.refresh()]);
        const translations = await loadTranslation(encodeURIComponent(code));
        translation.value = translations.data;
        importText.value = JSON.stringify(translations.data.entries, null, 2);
    });
}

async function readFile(event) {
    const file = event.target.files?.[0];
    if (!file) return;
    if (file.size > 2_000_000) {
        error.value = interfaceLanguage.text('admin.languages.fileTooLarge');
        return;
    }

    try {
        importText.value = await file.text();
    } catch {
        error.value = interfaceLanguage.text('admin.languages.readFailed');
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
            throw new Error(interfaceLanguage.text('admin.languages.invalidJson'));
        }
        translation.value = (await publishTranslation(encodeURIComponent(model.code), { entries: map })).data;
        await Promise.all([languages.load(), interfaceLanguage.refresh()]);
        selected.value = languages.data.value?.find((language) => language.code === model.code) ?? selected.value;
    });
}

function exportTranslations() {
    const blob = new Blob([JSON.stringify(translation.value.entries, null, 2)], { type: 'application/json' });
    download(blob, `${model.code}-v${translation.value.version}.json`);
}

onMounted(languages.load);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <section class="mx-auto max-w-screen-2xl space-y-4">
    <PageHeader :title="copy.pages.translations.title" :description="copy.pages.translations.description">
      <template #actions><UiButton :disabled="busy" type="button" @click="edit({})">{{ uiText('common.ui.add-language') }}</UiButton></template>
    </PageHeader>
    <UiDataTable :columns="columns" :rows="languages.data.value ?? []" :loading="languages.loading.value" :error="languages.error.value" :caption="uiText('admin.ui.managed-languages')" row-key="code" @retry="languages.load">
      <template #cell-active="{ row }">{{ row.is_default ? uiText('admin.ui.default') : row.active ? uiText('common.ui.active') : uiText('admin.ui.inactive') }}</template>
      <template #cell-translation_percent="{ value }">{{ value }}%</template>
      <template #cell-edit="{ row }"><UiButton :disabled="busy" type="button" variant="secondary" size="sm" @click="edit(row)">{{ uiText('admin.ui.manage') }}</UiButton></template>
    </UiDataTable>
    <div v-if="selected" class="ui-surface space-y-5 p-5">
      <form class="flex flex-wrap items-end gap-4 text-sm" @submit.prevent="saveLanguage">
        <label class="font-medium">{{ uiText('admin.ui.locale') }}<input v-model.trim="model.code" required :disabled="!newLanguage" maxlength="42" dir="ltr" spellcheck="false" class="form-control mt-1 w-28" /></label>
        <label class="font-medium">{{ uiText('admin.ui.language-name') }}<input v-model.trim="model.name" required maxlength="80" class="form-control mt-1" /></label>
        <label class="mb-2 flex items-center gap-2"><input v-model="model.active" type="checkbox" class="rounded" />{{ uiText('common.ui.active') }}</label>
        <label class="mb-2 flex items-center gap-2"><input v-model="model.is_default" type="checkbox" class="rounded" />{{ uiText('admin.ui.default-language') }}</label>
        <UiButton :disabled="busy" type="submit" variant="secondary">{{ uiText('candidate.settings.saveLanguage') }}</UiButton>
      </form>
      <StateBlock v-if="busy && !translation && !newLanguage" state="loading" />
      <form v-if="translation" class="space-y-3 border-t border-subtle pt-4 text-sm" @submit.prevent="importTranslations">
        <div class="flex flex-wrap items-end gap-3">
          <label class="font-medium">{{ uiText('offers.version') }}
            <select :value="translation.version" :disabled="busy" class="form-control mt-1" @change="readVersion(Number($event.target.value))">
              <option v-if="!translation.versions.length" :value="0">{{ uiText('admin.ui.no-versions') }}</option>
              <option v-for="version in translation.versions" :key="version.version" :value="version.version">{{ uiText('common.ui.version-value1', undefined, { value1: (version.version) }) }}</option>
            </select>
          </label>
          <UiButton type="button" variant="secondary" @click="exportTranslations">{{ uiText('admin.ui.export-json') }}</UiButton>
          <label class="max-w-72 font-medium">{{ uiText('admin.ui.load-translation-file') }}
            <input ref="importFile" type="file" accept=".json,application/json" class="mt-1 block w-full text-sm file:mr-2 file:rounded-md file:border file:border-control file:bg-canvas file:px-2 file:py-1" @change="readFile" />
          </label>
        </div>
        <label class="block font-medium">{{ uiText('admin.ui.translations-json') }}
          <textarea v-model="importText" spellcheck="false" rows="9" required class="form-control mt-1 font-mono" />
        </label>
        <details v-if="selected.missing?.length" class="rounded-md bg-canvas p-3">
          <summary class="cursor-pointer font-medium">{{ uiText('admin.ui.value1-missing-keys', undefined, { value1: (selected.missing.length) }) }}</summary>
          <ul class="mt-2 max-h-56 overflow-y-auto font-mono text-xs"><li v-for="key in selected.missing" :key="key">{{ key }}</li></ul>
        </details>
        <UiButton :disabled="busy" type="submit">{{ uiText('admin.ui.import-as-new-version') }}</UiButton>
      </form>
      <p v-if="error" role="alert" class="text-sm text-danger">{{ error }}</p>
    </div>
  </section>
</template>
