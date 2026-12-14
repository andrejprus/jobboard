<script setup>
import { useConfirmation } from '@/composables/useConfirmation';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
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
import UiEditorFields from '@/components/editors/UiEditorFields.vue';
import { languageFields, languageFlags } from '../languageFields';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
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

const { confirmation, runConfirmed, dismiss } = useConfirmation();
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
const editorFields = computed(() => languageFields(uiText, directionOptions.value, fallbackOptions.value));
const editorFlags = computed(() => languageFlags(uiText));
function changeField(key, value) {
    model[key] = value;
}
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

async function run(action, errors, afterSave) {
    busy.value = true;
    error.value = '';
    if (errors) errors.value = {};
    try {
        await action();
        // A failed refresh must not offer to repeat an already committed import.
        if (afterSave) {
            try { await afterSave(); }
            catch (failure) { error.value = errorMessage(failure); }
        }
    } catch (failure) {
        if (errors) errors.value = validationErrors(failure);
        if (errors && Object.keys(errors.value).length) dismiss();
        error.value = errorMessage(failure);
        return error.value;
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

const changingDefault = computed(() => model.is_default && !selected.value?.is_default);
const disabling = computed(() => selected.value?.active && !model.active);
const languageName = row => row?.native_name || row?.name || row?.code;

function saveLanguage() {
    if (busy.value) return;
    if (!changingDefault.value && !disabling.value) return persistLanguage();
    void runConfirmed(() => ({
        title: uiText(disabling.value ? 'admin.ui.inactive' : 'admin.ui.default-language'),
        description: disabling.value ? [languageName(model), uiText('confirmation.admin.disableLanguage')].join(' · ')
            : [languageName(languages.data.value?.find(row => row.is_default)), languageName(model)].filter(Boolean).join(' → '),
        confirmLabel: uiText('candidate.settings.saveLanguage'), confirmIcon: 'languages',
        variant: disabling.value ? 'danger' : 'primary',
    }), persistLanguage);
}

function persistLanguage() {
    return run(async () => {
        const { code, ...settings } = model;
        const labels = Object.fromEntries(Object.entries(settings.labels).filter(([, label]) => label.trim()));
        const response = await saveManagedLanguage(encodeURIComponent(code), { ...settings, labels });
        selected.value = response.data;
        newLanguage.value = false;
    }, languageErrors, async () => {
        await Promise.all([languages.load(), interfaceLanguage.refresh()]);
        if (canImportLegacy.value) {
            const translations = await loadTranslation(encodeURIComponent(model.code));
            translation.value = translations.data;
            importText.value = JSON.stringify(translations.data.entries, null, 2);
        }
    });
}

function saveAccess() {
    if (grantBusy.value || !canManageAccess.value) return;
    const { userId, locales, domains } = grant;
    const scope = { locales: [...locales], domains: [...domains] };
    const name = code => languageName(languages.data.value?.find(row => row.code === code)) ?? code;
    grantSaved.value = false;
    void runConfirmed(() => ({
        title: uiText('translations.settings.translator_access'),
        description: [
            uiText('translations.settings.account_id') + ' ' + userId,
            scope.locales.map(name).join(', ') || uiText('admin.dashboard.allLanguages'),
            scope.domains.map(value => uiText('enums.translation_domain.' + value + '.label')).join(', ') || uiText('admin.translations.allDomains'),
            uiText('confirmation.admin.grant'),
        ].join(' · '),
        confirmLabel: uiText('translations.settings.save_access'), confirmIcon: 'security', variant: 'primary',
    }), () => canManageAccess.value && persistAccess(userId, scope));
}

async function persistAccess(userId, scope) {
    grantError.value = '';
    grantErrors.value = {};
    grantBusy.value = true;
    try {
        await saveTranslatorGrant(userId, scope);
        grantSaved.value = true;
    } catch (failure) {
        grantErrors.value = validationErrors(failure);
        if (Object.keys(grantErrors.value).length) dismiss();
        grantError.value = errorMessage(failure);
        return grantError.value;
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
    if (busy.value || !canImportLegacy.value) return;
    let entries;
    try {
        entries = JSON.parse(importText.value);
        if (!entries || Array.isArray(entries) || typeof entries !== 'object') throw new Error();
    } catch {
        error.value = uiText('admin.languages.invalidJson');
        return;
    }
    const code = model.code;
    void runConfirmed(() => ({
        title: uiText('admin.ui.import-as-new-version'),
        description: [languageName(selected.value), uiText('confirmation.admin.import', undefined, { count: Object.keys(entries).length })].join(' · '),
        confirmLabel: uiText('admin.ui.import-as-new-version'), confirmIcon: 'import', variant: 'primary',
    }), () => canImportLegacy.value && run(async () => {
        translation.value = (await publishTranslation(encodeURIComponent(code), { entries })).data;
    }, importErrors, async () => {
        await Promise.all([languages.load(), interfaceLanguage.refresh()]);
        selected.value = languages.data.value?.find((language) => language.code === code) ?? selected.value;
    }));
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
        <FormErrorSummary v-if="!confirmation.open" :errors="languageErrors" focus-on-error />
        <UiRegion class="ui-editor-grid">
          <FormField icon="languages" name="code" :label="uiText('admin.ui.locale')" :error="languageErrors.code" :loading="busy" required><FormInput v-model.trim="model.code" :disabled="!newLanguage" maxlength="42" dir="ltr" spellcheck="false"><template #prefix><UiCountryFlag :locale="model.code" /></template></FormInput></FormField>
          <UiEditorFields :fields="editorFields" :values="model" :errors="languageErrors" :busy="busy" @change="changeField" />
        </UiRegion>
        <UiRegion class="ui-wrap gap-4">
          <UiEditorFields :fields="editorFlags" :values="model" :errors="languageErrors" :busy="busy" @change="changeField" />
        </UiRegion>
        <LocalizedLanguageNames v-model="model.labels" :languages="languages.data.value ?? []" :busy="busy" :errors="languageErrors" />
        <UiRegion class="ui-editor-actions">
          <UiButton icon="save" :loading="busy" type="submit" :aria-haspopup="changingDefault || disabling ? 'dialog' : undefined">{{ uiText('candidate.settings.saveLanguage') }}</UiButton>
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
    <UiConfirmDialog v-bind="confirmation" />
  </UiRegion>
</template>
