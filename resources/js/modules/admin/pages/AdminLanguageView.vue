<script setup>
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import TranslatorAccessForm from '../components/TranslatorAccessForm.vue';
import LanguageImportForm from '../components/LanguageImportForm.vue';
import LocalizedLanguageNames from '../components/LocalizedLanguageNames.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { FormErrorSummary } from '@/components/forms';
import UiButton from '@/components/ui/UiButton.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { LocaleDirection, TranslationPermission } from '@/generated/enums';
import { listManagedLanguages, loadTranslation, publishTranslation, saveManagedLanguage, saveTranslatorGrant } from '@/modules/admin/api';
import { computed, onMounted, reactive, ref } from 'vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { validationErrors } from '@/components/forms/validationErrors';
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
const newLanguage = ref(false);
const model = reactive({});
const busy = ref(false);
const error = ref('');
const languageErrors = ref({});
const importErrors = ref({});
const grant = reactive({ userId: null, locales: [], domains: [] });
const grantError = ref('');
const grantErrors = ref({});
const grantSaved = ref(false);
const grantBusy = ref(false);
const directionOptions = computed(() => Object.values(LocaleDirection).map((value) => ({ value, label: uiText(`enums.locale_direction.${value}.label`) })));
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
    languageErrors.value = {};
    importErrors.value = {};
    translation.value = null;
    importText.value = '';
    Object.assign(model, {
        code: row.code ?? '', name: row.name ?? '', native_name: row.native_name ?? '', active: row.active ?? Boolean(row.code),
        is_default: row.is_default ?? false, direction: row.direction ?? null, fallback_locale: row.fallback_locale ?? null,
        sort_order: row.sort_order ?? 0, is_required: row.is_required ?? !row.code, labels: { ...row.labels },
    });

    if (row.code && canImportLegacy.value) readVersion();
}

async function run(action, errors) {
    busy.value = true;
    error.value = '';
    if (errors) errors.value = {};
    try {
        await action();
    } catch (failure) {
        if (errors) errors.value = validationErrors(failure);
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
    }, languageErrors);
}

async function saveAccess() {
    grantSaved.value = false;
    grantError.value = '';
    grantErrors.value = {};
    grantBusy.value = true;
    try {
        await saveTranslatorGrant(grant.userId, { locales: grant.locales, domains: grant.domains });
        grantSaved.value = true;
    } catch (failure) {
        grantErrors.value = validationErrors(failure);
        grantError.value = errorMessage(failure);
    } finally {
        grantBusy.value = false;
    }
}

async function readFile(file) {
    if (!file) return;
    if (file.size > 2_000_000) {
        error.value = interfaceLanguage.text('admin.languages.fileTooLarge');
        return;
    }

    try {
        importText.value = await file.text();
    } catch {
        error.value = interfaceLanguage.text('admin.languages.readFailed');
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
    }, importErrors);
}

function exportTranslations() {
    const blob = new Blob([JSON.stringify(translation.value.entries, null, 2)], { type: 'application/json' });
    download(blob, `${model.code}-v${translation.value.version}.json`);
}

onMounted(languages.load);

</script>

<template>
  <UiRegion as="section" class="space-y-4">
    <AdminPageHeader :title="uiText('translations.settings.title')" :description="uiText('translations.settings.description')">
      <template #actions><UiButton icon="add" :disabled="busy" type="button" @click="edit({})">{{ uiText('common.ui.add-language') }}</UiButton></template>
    </AdminPageHeader>
    <UiDataTable table-key="admin.languages" :columns="columns" :rows="languages.data.value ?? []" :loading="languages.loading.value" :error="languages.error.value" :error-state="languages.errorState.value" :caption="uiText('admin.ui.managed-languages')" row-key="code" @retry="languages.load">
      <template #cell-name="{ row, value }"><UiFlagLabel :locale="row.code" :label="value" /></template>
      <template #cell-active="{ row }">{{ row.is_default ? uiText('admin.ui.default') : row.active ? uiText('common.ui.active') : uiText('admin.ui.inactive') }}</template>
      <template #cell-translation_percent="{ value }">{{ value }}%</template>
      <template #cell-edit="{ row }"><UiButton icon="settings" :disabled="busy" type="button" variant="secondary" size="sm" @click="edit(row)">{{ uiText('admin.ui.manage') }}</UiButton></template>
    </UiDataTable>
    <UiCard variant="surface" as="div" v-if="selected" class="ui-editor-inline space-y-5">
      <UiForm validation-route="audience.admin.languages.update" class="ui-editor-form" @submit="saveLanguage">
        <FormErrorSummary :errors="languageErrors" focus-on-error />
        <UiRegion class="ui-editor-grid">
          <FormField icon="languages" name="code" :label="uiText('admin.ui.locale')" :error="languageErrors.code" :loading="busy" required><FormInput v-model.trim="model.code" :disabled="!newLanguage" maxlength="42" dir="ltr" spellcheck="false"><template #prefix><UiCountryFlag :locale="model.code" /></template></FormInput></FormField>
          <FormField icon="languages" name="name" :label="uiText('admin.ui.language-name')" :error="languageErrors.name" :loading="busy" required><FormInput v-model.trim="model.name" maxlength="80" /></FormField>
          <FormField name="native_name" :label="uiText('translations.settings.native_name')" :error="languageErrors.native_name" :loading="busy"><FormInput v-model.trim="model.native_name" maxlength="80" /></FormField>
          <FormField name="direction" :label="uiText('translations.settings.direction')" :error="languageErrors.direction" :loading="busy"><FormSelect v-model="model.direction" :options="directionOptions" :placeholder="uiText('translations.settings.automatic')" :empty-value="null" /></FormField>
          <FormField name="fallback_locale" :label="uiText('translations.fields.fallback')" :error="languageErrors.fallback_locale" :loading="busy"><FormSelect v-model="model.fallback_locale" flag-kind="language" :options="fallbackOptions" :placeholder="uiText('translations.settings.automatic')" :empty-value="null" /></FormField>
          <FormField name="sort_order" :label="uiText('translations.settings.sort_order')" :error="languageErrors.sort_order" :loading="busy" required><FormInput v-model="model.sort_order" type="number" min="0" max="10000" /></FormField>
        </UiRegion>
        <UiRegion class="flex flex-wrap gap-4">
          <FormField name="active" :error="languageErrors.active" :loading="busy">
            <FormCheckbox icon="verification" v-model="model.active" :label="uiText('common.ui.active')" />
          </FormField>
          <FormField name="is_default" :error="languageErrors.is_default" :loading="busy">
            <FormCheckbox icon="languages" v-model="model.is_default" :label="uiText('admin.ui.default-language')" />
          </FormField>
          <FormField name="is_required" :error="languageErrors.is_required" :loading="busy">
            <FormCheckbox icon="confirm" v-model="model.is_required" :label="uiText('translations.settings.required')" />
          </FormField>
        </UiRegion>
        <LocalizedLanguageNames v-model="model.labels" :languages="languages.data.value ?? []" :busy="busy" :errors="languageErrors" />
        <UiRegion class="ui-editor-actions">
          <UiButton icon="save" :loading="busy" type="submit">{{ uiText('candidate.settings.saveLanguage') }}</UiButton>
        </UiRegion>
      </UiForm>
      <StateBlock v-if="canImportLegacy && busy && !translation && !newLanguage" state="loading" />
      <LanguageImportForm v-if="translation" v-model="importText" :translation="translation" :missing="selected.missing"
        :busy="busy" :errors="importErrors" :submit="importTranslations" :read-version="readVersion"
        @export="exportTranslations" @pick="readFile" />
      <UiText inherit v-if="error" role="alert" class="text-sm text-danger">{{ error }}</UiText>
    </UiCard>
    <TranslatorAccessForm v-if="canManageAccess" v-model:user-id="grant.userId" v-model:locales="grant.locales"
      v-model:domains="grant.domains" :languages="languages.data.value ?? []" :busy="grantBusy"
      :error="grantError" :errors="grantErrors" :saved="grantSaved" :submit="saveAccess" />
  </UiRegion>
</template>
