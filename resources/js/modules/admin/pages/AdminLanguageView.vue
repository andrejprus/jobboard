<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { LocaleDirection, TranslationDomain, TranslationPermission } from '@/generated/enums';
import { listManagedLanguages, loadTranslation, publishTranslation, saveManagedLanguage, saveTranslatorGrant } from '@/modules/admin/api';
import { computed, onMounted, reactive, ref } from 'vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { useAdminQuery } from '../composables/useAdminQuery';
import { download } from '../download';

const auth = useAuthStore();
const languages = useAdminQuery((signal) => listManagedLanguages({ signal }));
const interfaceLanguage = useLanguageStore();
const { text: uiText } = interfaceLanguage;
const canImportLegacy = computed(() => auth.can('admin.languages'));
const canManageAccess = computed(() => auth.can(TranslationPermission.ManageSettings));
const selected = ref(null);
const translation = ref(null);
const importText = ref('');
const importFile = ref(null);
const newLanguage = ref(false);
const model = reactive({});
const busy = ref(false);
const error = ref('');
const grant = reactive({ userId: null, locales: [], domains: [] });
const grantError = ref('');
const grantSaved = ref(false);
const grantBusy = ref(false);
const directionOptions = computed(() => Object.values(LocaleDirection).map((value) => ({ value, label: uiText(`enums.locale_direction.${value}.label`) })));
const domainOptions = computed(() => Object.values(TranslationDomain).map((value) => ({ value, label: uiText(`enums.translation_domain.${value}.label`) })));
const fallbackOptions = computed(() => (languages.data.value ?? []).filter((row) => row.active && row.code !== model.code)
    .map((row) => ({ value: row.code, label: row.native_name ?? row.name })));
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
    Object.assign(model, {
        code: row.code ?? '', name: row.name ?? '', native_name: row.native_name ?? '', active: row.active ?? Boolean(row.code),
        is_default: row.is_default ?? false, direction: row.direction ?? null, fallback_locale: row.fallback_locale ?? null,
        sort_order: row.sort_order ?? 0, is_required: row.is_required ?? !row.code, labels: { ...row.labels },
    });

    if (row.code && canImportLegacy.value) readVersion();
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
        const labels = Object.fromEntries(Object.entries(settings.labels).filter(([, label]) => label.trim()));
        const response = await saveManagedLanguage(encodeURIComponent(code), { ...settings, labels });
        selected.value = response.data;
        newLanguage.value = false;
        await Promise.all([languages.load(), interfaceLanguage.refresh()]);
        if (canImportLegacy.value) {
            const translations = await loadTranslation(encodeURIComponent(code));
            translation.value = translations.data;
            importText.value = JSON.stringify(translations.data.entries, null, 2);
        }
    });
}

async function saveAccess() {
    grantSaved.value = false;
    grantError.value = '';
    grantBusy.value = true;
    try {
        await saveTranslatorGrant(grant.userId, { locales: grant.locales, domains: grant.domains });
        grantSaved.value = true;
    } catch (failure) {
        grantError.value = errorMessage(failure);
    } finally {
        grantBusy.value = false;
    }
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

</script>

<template>
  <section class="mx-auto max-w-screen-2xl space-y-4">
    <PageHeader :title="uiText('translations.settings.title')" :description="uiText('translations.settings.description')">
      <template #actions><UiButton :disabled="busy" type="button" @click="edit({})">{{ uiText('common.ui.add-language') }}</UiButton></template>
    </PageHeader>
    <UiDataTable :columns="columns" :rows="languages.data.value ?? []" :loading="languages.loading.value" :error="languages.error.value" :caption="uiText('admin.ui.managed-languages')" row-key="code" @retry="languages.load">
      <template #cell-active="{ row }">{{ row.is_default ? uiText('admin.ui.default') : row.active ? uiText('common.ui.active') : uiText('admin.ui.inactive') }}</template>
      <template #cell-translation_percent="{ value }">{{ value }}%</template>
      <template #cell-edit="{ row }"><UiButton :disabled="busy" type="button" variant="secondary" size="sm" @click="edit(row)">{{ uiText('admin.ui.manage') }}</UiButton></template>
    </UiDataTable>
    <div v-if="selected" class="ui-surface space-y-5 p-5">
      <form class="space-y-4" @submit.prevent="saveLanguage">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <FormField :label="uiText('admin.ui.locale')"><FormInput v-model.trim="model.code" required :disabled="!newLanguage" maxlength="42" dir="ltr" spellcheck="false" /></FormField>
          <FormField :label="uiText('admin.ui.language-name')"><FormInput v-model.trim="model.name" required maxlength="80" /></FormField>
          <FormField :label="uiText('translations.settings.native_name')"><FormInput v-model.trim="model.native_name" maxlength="80" /></FormField>
          <FormField :label="uiText('translations.settings.direction')"><FormSelect v-model="model.direction" :options="directionOptions" :placeholder="uiText('translations.settings.automatic')" :empty-value="null" /></FormField>
          <FormField :label="uiText('translations.fields.fallback')"><FormSelect v-model="model.fallback_locale" :options="fallbackOptions" :placeholder="uiText('translations.settings.automatic')" :empty-value="null" /></FormField>
          <FormField :label="uiText('translations.settings.sort_order')"><FormInput v-model="model.sort_order" required type="number" min="0" max="10000" /></FormField>
        </div>
        <div class="flex flex-wrap gap-4">
          <FormCheckbox v-model="model.active" :label="uiText('common.ui.active')" />
          <FormCheckbox v-model="model.is_default" :label="uiText('admin.ui.default-language')" />
          <FormCheckbox v-model="model.is_required" :label="uiText('translations.settings.required')" />
        </div>
        <details>
          <summary class="cursor-pointer font-medium">{{ uiText('translations.fields.localized_names') }}</summary>
          <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <FormField v-for="row in languages.data.value ?? []" :key="row.code" :label="row.native_name ?? row.name">
              <FormInput v-model.trim="model.labels[row.code]" maxlength="80" />
            </FormField>
          </div>
        </details>
        <UiButton :disabled="busy" type="submit" variant="secondary">{{ uiText('candidate.settings.saveLanguage') }}</UiButton>
      </form>
      <StateBlock v-if="canImportLegacy && busy && !translation && !newLanguage" state="loading" />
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
    <details v-if="canManageAccess" class="ui-surface space-y-4 p-5">
      <summary class="cursor-pointer font-semibold">{{ uiText('translations.settings.translator_access') }}</summary>
      <form class="space-y-4" @submit.prevent="saveAccess">
        <FormField :label="uiText('translations.settings.account_id')"><FormInput v-model="grant.userId" type="number" min="1" required /></FormField>
        <p>{{ uiText('translations.settings.any_scope') }}</p>
        <fieldset class="flex flex-wrap gap-3"><legend>{{ uiText('translations.settings.locales') }}</legend>
          <FormCheckbox v-for="row in languages.data.value ?? []" :key="row.code" v-model="grant.locales" :value="row.code" :label="row.native_name ?? row.name" />
        </fieldset>
        <fieldset class="flex flex-wrap gap-3"><legend>{{ uiText('translations.settings.domains') }}</legend>
          <FormCheckbox v-for="option in domainOptions" :key="option.value" v-model="grant.domains" :value="option.value" :label="option.label" />
        </fieldset>
        <UiButton type="submit" :disabled="grantBusy">{{ uiText('translations.settings.save_access') }}</UiButton>
        <p v-if="grantError" role="alert" class="text-sm text-danger">{{ grantError }}</p>
        <p v-if="grantSaved" role="status">{{ uiText('translations.settings.access_saved') }}</p>
      </form>
    </details>
  </section>
</template>
