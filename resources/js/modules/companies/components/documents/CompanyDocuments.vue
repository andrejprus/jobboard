<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { computed, nextTick, onScopeDispose, ref, useId, watch } from 'vue';
import { createCompanyDocument, listCompanyDocuments, removeCompanyDocument, updateCompanyDocument } from '../../api';
import { FormField, FormFileUpload, FormInput, FormSelect } from '@/components/forms';
import FormEditable from '@/components/forms/FormEditable.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import { CompanyDocumentType, CompanyDocumentVisibility } from '@/generated/enums';

const props = defineProps({ companyId: { type: [Number, String], required: true }, readOnly: Boolean });
const language = useLanguageStore();
const { text: t } = language;
const types = Object.values(CompanyDocumentType);
const publicTypes = new Set([CompanyDocumentType.Presentation, CompanyDocumentType.Brochure, CompanyDocumentType.Certificate,
    CompanyDocumentType.Policy, CompanyDocumentType.Recruitment]);
const legalTypes = new Set([CompanyDocumentType.Registration, CompanyDocumentType.BusinessLicense,
    CompanyDocumentType.TaxRegistration, CompanyDocumentType.Verification]);
const visibility = Object.values(CompanyDocumentVisibility);
const options = (values, group) => values.map((value) => ({ value, label: t(`enums.${group}.${value}.label`) }));
const titleId = useId();
const rows = ref([]);
const metadata = ref(null);
const renaming = ref(null);
const translationLocale = ref('');
const selected = ref(null);
const busy = ref(false);
const loading = ref(false);
const actionsDisabled = computed(() => busy.value || loading.value || renaming.value !== null);
const failure = ref('');
const errors = ref({});
const confirmation = ref(null);
const page = ref(1);
const lastPage = ref(1);
let loadController;

const allowedVisibility = computed(() => options(visibility.filter((value) => {
    if (legalTypes.has(metadata.value?.type)) return ['private', 'authorized_administrators'].includes(value);
    return value !== 'public' || publicTypes.has(metadata.value?.type);
}), 'company_document_visibility'));
const localeOptions = computed(() => language.languages.map((record) => ({
    value: record.code,
    label: record.native_name || record.name || record.code,
})));
const requestOptions = () => ({ params: { company_id: props.companyId } });
const renameDisabled = id => Boolean(metadata.value || confirmation.value || (actionsDisabled.value && renaming.value !== id));

function open(record = null) {
    confirmation.value = null;
    metadata.value = record
        ? { id: record.id, title: record.title, type: record.type, visibility: record.visibility, translations: { ...record.translations } }
        : { title: '', type: 'presentation', visibility: 'private', translations: {} };
    translationLocale.value = '';
    selected.value = null;
    errors.value = {};
    failure.value = '';
    nextTick(() => document.getElementById(titleId)?.focus());
}

function resetUnavailableVisibility() {
    if (!allowedVisibility.value.some(({ value }) => metadata.value.visibility === value)) metadata.value.visibility = 'private';
}

function confirmRemoval(record) {
    failure.value = '';
    confirmation.value = record;
    metadata.value = null;
}

async function load() {
    loadController?.abort();
    const controller = new AbortController();
    loadController = controller;
    loading.value = true;
    failure.value = '';
    try {
        const response = await listCompanyDocuments({ params: { company_id: props.companyId, page: page.value }, signal: controller.signal });
        if (controller.signal.aborted) return;
        rows.value = response.data;
        lastPage.value = response.meta?.last_page ?? 1;
    } catch (issue) {
        if (!controller.signal.aborted) failure.value = errorMessage(issue);
    } finally {
        if (loadController === controller) loading.value = false;
    }
}

async function rename(record, title) {
    const company = props.companyId;
    const { data } = await updateCompanyDocument(record.id, { title }, requestOptions());
    if (data?.id !== record.id || !data.title?.trim()) throw new Error(t('errors.saveFailed'));
    if (company === props.companyId) Object.assign(record, data);
    return data.title;
}

async function save() {
    busy.value = true;
    errors.value = {};
    failure.value = '';
    const company = props.companyId;
    const { id, translations, ...fields } = metadata.value;
    const activeTranslations = Object.fromEntries(localeOptions.value
        .filter(({ value }) => Object.hasOwn(translations, value))
        .map(({ value }) => [value, translations[value] || null]));
    try {
        if (id) {
            await updateCompanyDocument(id, { ...fields, translations: activeTranslations }, requestOptions());
        } else {
            const payload = new FormData();
            for (const [key, value] of Object.entries(fields)) payload.set(key, value);
            for (const [code, title] of Object.entries(activeTranslations)) payload.set(`translations[${code}]`, title ?? '');
            if (selected.value) payload.set('file', selected.value);
            await createCompanyDocument(payload, requestOptions());
        }
        if (company === props.companyId) {
            metadata.value = null;
            await load();
        }
    } catch (issue) {
        if (company === props.companyId) {
            errors.value = issue?.errors ?? issue?.response?.data?.errors ?? {};
            failure.value = errorMessage(issue);
        }
    } finally {
        busy.value = false;
    }
}

async function remove() {
    if (!confirmation.value || busy.value) return;
    busy.value = true;
    failure.value = '';
    const company = props.companyId;
    try {
        await removeCompanyDocument(confirmation.value.id, requestOptions());
        if (company === props.companyId) {
            confirmation.value = null;
            if (rows.value.length === 1 && page.value > 1) page.value--;
            await load();
        }
    } catch (issue) {
        if (company === props.companyId) failure.value = errorMessage(issue);
    } finally {
        busy.value = false;
    }
}

watch(() => props.companyId, () => {
    renaming.value = null;
    metadata.value = null;
    confirmation.value = null;
    rows.value = [];
    if (page.value !== 1) page.value = 1;
    else void load();
}, { immediate: true });
watch(page, load);
onScopeDispose(() => loadController?.abort());
</script>

<template>
    <UiCard variant="surface" class="space-y-4 p-4 sm:p-6" :aria-label="t('company.management.documents')">
        <UiRegion layout="toolbar">
            <UiHeading as="h2">{{ t('company.management.documents') }}</UiHeading>
            <UiButton v-if="!readOnly" icon="add" :disabled="actionsDisabled" @click="open()">{{ t('company.management.addDocument') }}</UiButton>
        </UiRegion>
        <StateBlock v-if="loading && !rows.length" state="loading" />
        <p v-else-if="!rows.length && !failure" class="text-secondary">{{ t('company.management.noDocuments') }}</p>
        <ul v-else class="divide-y divide-subtle">
            <li v-for="document in rows" :key="`${companyId}:${document.id}`" class="grid min-w-0 gap-2 py-3 sm:flex sm:items-center sm:justify-between">
                <div class="min-w-0 flex-1">
                    <FormEditable name="title" icon="document" :label="t('common.recordName')" :edit-label="t('media.documents.rename')"
                        :model-value="document.title" required :maxlength="200" :readonly="readOnly"
                        :disabled="renameDisabled(document.id)"
                        validation-route="audience.employer.company.documents.update" :validation-route-params="{ document: document.id }"
                        :save="title => rename(document, title)" @editing="renaming = $event ? document.id : null">
                        <template #preview="{ value }">
                            <UiLink purpose="record" :href="document.download_url" class="wrap-anywhere font-semibold text-info underline">{{ value }}</UiLink>
                        </template>
                    </FormEditable>
                    <p class="text-sm text-secondary">{{ t(`enums.company_document_type.${document.type}.label`) }} ·
                        {{ t(`enums.company_document_visibility.${document.visibility}.label`) }}</p>
                </div>
                <UiRegion v-if="!readOnly" layout="actions">
                    <UiButton variant="secondary" icon="edit" :disabled="actionsDisabled" @click="open(document)">{{ t('common.ui.edit') }}</UiButton>
                    <UiButton variant="secondary" icon="delete" aria-haspopup="dialog" :disabled="actionsDisabled" @click="confirmRemoval(document)">{{ t('common.ui.remove') }}</UiButton>
                </UiRegion>
            </li>
        </ul>
        <UiPagination v-model:page="page" :last-page="lastPage" :loading="loading" :disabled="actionsDisabled" size="md" compact
            :previous-label="t('jobs.search.previous')" :next-label="t('jobs.search.next')" />
        <UiForm v-if="metadata" :validation-route="metadata.id ? 'audience.employer.company.documents.update' : 'audience.employer.company.documents.store'" :validation-values="metadata" class="ui-editor-grid border-t border-subtle pt-4" @submit.stop="save">
            <FormErrorSummary :errors="errors" class="ui-editor-wide" />
            <FormField :id="titleId" name="title" :label="t('common.recordName')" required :error="errors.title"><FormInput v-model="metadata.title" maxlength="200" /></FormField>
            <FormField icon="file" name="type" :label="t('company.management.documentType')" required :error="errors.type">
                <FormSelect v-model="metadata.type" :options="options(types, 'company_document_type')" :clearable="false"
                    @change="resetUnavailableVisibility" />
            </FormField>
            <FormField name="visibility" :label="t('company.management.documentVisibility')" required :error="errors.visibility">
                <FormSelect v-model="metadata.visibility" :options="allowedVisibility" :clearable="false" />
            </FormField>
            <FormField v-if="!metadata.id" name="file" :label="t('common.ui.upload-a-file')" required :error="errors.file">
                <FormFileUpload v-model="selected" accept=".pdf,.docx" :max-size="15360 * 1024" />
            </FormField>
            <FormField v-if="localeOptions.length" name="translation_locale" :label="t('company.manager.language')">
                <FormSelect searchable v-model="translationLocale" :options="localeOptions" :placeholder="t('company.manager.select')" />
            </FormField>
            <FormField v-if="translationLocale" :name="`translations.${translationLocale}`" :label="t('common.recordName')"
                :error="errors[`translations.${translationLocale}`]">
                <FormInput v-model="metadata.translations[translationLocale]" maxlength="200" />
            </FormField>
            <UiRegion class="ui-editor-actions ui-editor-wide">
                <UiButton icon="close" variant="secondary" :disabled="busy" @click="metadata = null">{{ t('editor.cancel') }}</UiButton>
                <UiButton type="submit" icon="save" :loading="busy" :disabled="!metadata.id && !selected">{{ t('employer.ui.save-company-profile') }}</UiButton>
            </UiRegion>
        </UiForm>
        <UiConfirmDialog :open="Boolean(confirmation)" :title="t('company.management.removeDocument')" :description="confirmation?.title || confirmation?.file_name" confirm-icon="delete"
            :confirm-label="t('common.ui.remove')" :loading="busy" :close-on-confirm="false" @confirm="remove" @cancel="confirmation = null" :error="failure" />
        <p v-if="failure && !confirmation" role="alert" class="text-danger">{{ failure }}</p>
    </UiCard>
</template>
