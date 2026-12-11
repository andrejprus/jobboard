<script setup>
import UiCard from '@/components/ui/UiCard.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { computed, onScopeDispose, ref, watch } from 'vue';
import { createCompanyDocument, listCompanyDocuments, removeCompanyDocument, updateCompanyDocument } from '../../api';
import { FormField, FormFileUpload, FormInput, FormSelect } from '@/components/forms';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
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
const rows = ref([]);
const metadata = ref(null);
const translationLocale = ref('');
const selected = ref(null);
const busy = ref(false);
const loading = ref(false);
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
function open(document = null) {
    confirmation.value = null;
    metadata.value = document
        ? { id: document.id, title: document.title, type: document.type, visibility: document.visibility, translations: { ...document.translations } }
        : { title: '', type: 'presentation', visibility: 'private', translations: {} };
    translationLocale.value = '';
    selected.value = null;
    errors.value = {};
    failure.value = '';
}

function resetUnavailableVisibility() {
    if (!allowedVisibility.value.some(({ value }) => metadata.value.visibility === value)) metadata.value.visibility = 'private';
}

function confirmRemoval(id) {
    confirmation.value = id;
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
    busy.value = true;
    const company = props.companyId;
    try {
        await removeCompanyDocument(confirmation.value, requestOptions());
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
        <div class="flex flex-wrap items-center justify-between gap-3">
            <UiHeading as="h2">{{ t('company.management.documents') }}</UiHeading>
            <UiButton v-if="!readOnly" icon="add" :disabled="busy" @click="open()">{{ t('company.management.addDocument') }}</UiButton>
        </div>
        <StateBlock v-if="loading && !rows.length" state="loading" />
        <p v-else-if="!rows.length && !failure" class="text-secondary">{{ t('company.management.noDocuments') }}</p>
        <ul v-else class="divide-y divide-subtle">
            <li v-for="document in rows" :key="document.id" class="grid min-w-0 gap-2 py-3 sm:flex sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <UiLink purpose="record" :href="document.download_url" class="wrap-anywhere font-semibold text-info underline">{{ document.title }}</UiLink>
                    <p class="text-sm text-secondary">{{ t(`enums.company_document_type.${document.type}.label`) }} ·
                        {{ t(`enums.company_document_visibility.${document.visibility}.label`) }}</p>
                </div>
                <div v-if="!readOnly" class="flex flex-wrap gap-2">
                    <UiButton variant="secondary" icon="edit" :disabled="busy" @click="open(document)">{{ t('common.ui.edit') }}</UiButton>
                    <UiButton variant="secondary" icon="delete" :disabled="busy" @click="confirmRemoval(document.id)">{{ t('common.ui.remove') }}</UiButton>
                </div>
            </li>
        </ul>
        <div v-if="lastPage > 1" class="flex flex-wrap items-center gap-2">
            <UiButton variant="secondary" icon="back" :disabled="page === 1 || loading" @click="page--">{{ t('jobs.search.previous') }}</UiButton>
            <span>{{ page }} / {{ lastPage }}</span>
            <UiButton variant="secondary" icon="forward" :disabled="page >= lastPage || loading" @click="page++">{{ t('jobs.search.next') }}</UiButton>
        </div>
        <UiForm v-if="metadata" class="grid items-start gap-4 border-t border-subtle pt-4 sm:grid-cols-2" @submit.stop="save">
            <FormErrorSummary :errors="errors" class="sm:col-span-2" />
            <FormField name="title" :label="t('common.recordName')" required :error="errors.title"><FormInput v-model="metadata.title" maxlength="200" /></FormField>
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
                <FormSelect v-model="translationLocale" :options="localeOptions" :placeholder="t('company.manager.select')" />
            </FormField>
            <FormField v-if="translationLocale" :name="`translations.${translationLocale}`" :label="t('common.recordName')"
                :error="errors[`translations.${translationLocale}`]">
                <FormInput v-model="metadata.translations[translationLocale]" maxlength="200" />
            </FormField>
            <div class="flex flex-wrap gap-2 sm:col-span-2">
                <UiButton type="submit" icon="save" :loading="busy" :disabled="!metadata.id && !selected">{{ t('employer.ui.save-company-profile') }}</UiButton>
                <UiButton icon="close" variant="secondary" :disabled="busy" @click="metadata = null">{{ t('editor.cancel') }}</UiButton>
            </div>
        </UiForm>
        <div v-if="confirmation" class="space-y-2 border-t border-subtle pt-4">
            <p>{{ t('company.management.removeDocument') }}</p>
            <div class="flex flex-wrap gap-2">
                <UiButton icon="delete" :loading="busy" @click="remove">{{ t('common.ui.remove') }}</UiButton>
                <UiButton icon="close" variant="secondary" :disabled="busy" @click="confirmation = null">{{ t('editor.cancel') }}</UiButton>
            </div>
        </div>
        <p v-if="failure" role="alert" class="text-danger">{{ failure }}</p>
    </UiCard>
</template>
