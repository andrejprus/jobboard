<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import { computed, inject, onScopeDispose, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { readFailure } from '@/api/errors';
import { nextPageParameters } from '@/api/pagination';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { FormErrorSummary, FormField, FormInput } from '@/components/forms';
import UiForm from '@/components/forms/UiForm.vue';
import FormReferenceLookup from '@/components/forms/FormReferenceLookup.vue';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import { occupationFields, useOccupationSelection } from '@/components/forms/useOccupationSelection';
import { validationErrors } from '@/components/forms/validationErrors';
import PageHeader from '@/components/layouts/PageHeader.vue';
import CursorControls from '@/components/navigation/CursorControls.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useCompanyContext } from '@/composables/employerWorkspace';
import { errorMessage } from '@/localization/apiErrors';
import { createResumeAlert, deleteResumeAlert, listResumeAlerts, linkResumeAlert } from '@/modules/resumes/api';
import { useLanguageStore } from '@/stores/language';

const language = useLanguageStore();
const { text: t } = language;
const router = useRouter();
const { params } = useCompanyContext();
const company = inject('selectedEmployerCompany', ref(null));
const canTransfer = computed(() => company.value?.abilities?.includes('candidates.search'));
const alerts = ref([]);
const cursors = ref([null]);
const page = ref(0);
const next = ref(null);
const loading = ref(true);
const loadError = ref('');
const loadErrorState = ref('error');
const operation = ref(null);
const saving = ref(false);
const actionError = ref('');
const formError = ref('');
const formErrors = ref({});
const creating = ref(false);
const newAlert = ref({ name: '', keywords: '' });
const criteria = ref({});
const occupation = useOccupationSelection(criteria);
const fields = {
    ...occupationFields,
    certification_id: { label: 'candidate.profile.catalogCertification', lookup: 'certifications' },
};
const values = computed(() => {
    const selected = Object.entries(criteria.value).filter(([, value]) =>
        Array.isArray(value) ? value.length : value != null && value !== '');
    return selected.length ? { ...newAlert.value, search_criteria: Object.fromEntries(selected) } : newAlert.value;
});

let fetchController;
async function fetchAlerts() {
    fetchController?.abort();
    const controller = new AbortController();
    fetchController = controller;
    loading.value = true;
    loadError.value = '';
    try {
        const cursor = cursors.value[page.value];
        const response = await listResumeAlerts({ ...(cursor ? { params: { cursor } } : {}), signal: controller.signal, cache: false });
        if (controller.signal.aborted) return;
        alerts.value = response.data;
        next.value = nextPageParameters(response)?.cursor ?? null;
    } catch (reason) {
        if (controller.signal.aborted) return;
        loadError.value = errorMessage(reason, t('employer.ui.failed-to-load-alerts'));
        loadErrorState.value = readFailure(reason).state;
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}

function paginate(step) {
    if (loading.value || (step < 0 && !page.value) || (step > 0 && !next.value)) return;
    if (step > 0) cursors.value = [...cursors.value.slice(0, page.value + 1), next.value];
    page.value += step;
    fetchAlerts();
}

async function createAlert() {
    if (creating.value) return;
    formError.value = '';
    formErrors.value = {};
    creating.value = true;
    try {
        await createResumeAlert(values.value);
        newAlert.value = { name: '', keywords: '' };
        criteria.value = {};
        cursors.value = [null];
        page.value = 0;
        await fetchAlerts();
    } catch (reason) {
        formErrors.value = validationErrors(reason);
        formError.value = errorMessage(reason, t('employer.ui.failed-to-create-alert'));
    } finally {
        creating.value = false;
    }
}

function confirm(item, transfer = false) {
    actionError.value = '';
    operation.value = { item, transfer, companyId: company.value?.id };
}

async function apply() {
    if (!operation.value || saving.value) return;
    const { item, transfer, companyId } = operation.value;
    if (transfer && (!companyId || company.value?.id !== companyId || !canTransfer.value)) return;
    saving.value = true;
    actionError.value = '';
    try {
        if (transfer) await linkResumeAlert(item.id, { company_id: companyId });
        else await deleteResumeAlert(item.id);
        operation.value = null;
        if (transfer && company.value?.id === companyId) {
            await router.push({ name: 'employer.saved-searches', query: { company_id: companyId } });
        } else {
            if (page.value && alerts.value.length === 1) page.value--;
            await fetchAlerts();
        }
    } catch (reason) {
        actionError.value = errorMessage(reason, transfer ? t('errors.saveFailed') : t('employer.ui.failed-to-delete-alert'));
    } finally {
        saving.value = false;
    }
}

watch(() => language.current, fetchAlerts, { immediate: true });
watch(() => company.value?.id, () => { operation.value = null; });
onScopeDispose(() => fetchController?.abort());
</script>

<template>
    <UiRegion class="min-w-0 space-y-4">
        <PageHeader :title="t('common.ui.resume-alerts')">
            <template #actions>
                <UiButton v-if="canTransfer" icon="search" variant="secondary"
                    :to="{ name: 'employer.saved-searches', query: params }">{{ t('navigation.employer.alerts') }}</UiButton>
            </template>
        </PageHeader>
        <UiCard padding="md" class="min-w-0">
            <UiHeading as="h2" size="md" class="ui-editor-heading mb-4">
                <UiIcon name="notifications" decorative />
                {{ t('employer.ui.create-new-alert') }}
            </UiHeading>
            <UiText inherit v-if="formError && !Object.keys(formErrors).length" class="mb-4 text-sm text-danger" role="alert" data-test="form-error">{{ formError }}</UiText>
            <UiForm validation-route="legacy.alerts.store" :validation-values="values" @submit="createAlert" class="ui-editor-grid">
                <FormErrorSummary class="ui-editor-wide" :errors="formErrors" focus-on-error data-test="form-error" />
                <FormField icon="notifications" id="alert-name" name="name" :label="t('employer.ui.alert-name')" :error="formErrors.name" :loading="creating" required>
                    <FormInput v-model="newAlert.name" :placeholder="t('employer.alerts.nameExample')" />
                </FormField>
                <FormField icon="search" id="alert-keywords" name="keywords" :label="t('employer.ui.keywords')" :error="formErrors.keywords" :loading="creating">
                    <FormInput v-model="newAlert.keywords" :placeholder="t('employer.alerts.keywordsExample')" />
                </FormField>
                <template v-for="(field, name) in fields" :key="name">
                    <FormField v-if="name !== 'specialization_id' || (criteria.profession_code && occupation.parent(name))"
                        :id="'alert-' + name" :name="'search_criteria.' + name" :label="t(field.label)"
                        :icon="name === 'specialization_id' ? 'jobs' : undefined"
                        :error="formErrors['search_criteria.' + name]" :loading="creating">
                        <OccupationPicker v-if="name === 'category_key' || name === 'subcategory_code'" v-bind="occupation.picker(name)" />
                        <FormReferenceLookup v-else :model-value="criteria[name]" :kind="field.lookup" :value-key="name.endsWith('_id') ? 'id' : 'code'"
                            :parent-id="occupation.parent(name)" @resolved="occupation.resolved(name, $event)" @selection="occupation.select(name, $event)" />
                    </FormField>
                </template>
                <FormField icon="skills" id="alert-skills" name="search_criteria.skills" :label="t('candidate.ui.skills-smart-search')"
                    :loading="creating" :error="formErrors['search_criteria.skills']">
                    <FormReferenceLookup v-model="criteria.skills" kind="skills" multiple />
                </FormField>
                <UiRegion class="ui-editor-actions ui-editor-wide">
                    <UiButton icon="add" type="submit" :loading="creating">
                        {{ t(creating ? 'common.saving' : 'employer.ui.create-alert') }}
                    </UiButton>
                </UiRegion>
            </UiForm>
        </UiCard>
        <StateBlock v-if="loading" state="loading" layout="list" />
        <StateBlock v-else-if="loadError" :state="loadErrorState" :message="loadError" :action-label="t('common.retry')" data-test="list-error" @action="fetchAlerts" />
        <StateBlock v-else-if="alerts.length === 0" state="empty" :title="t('employer.ui.no-alerts-configured')" />
        <UiCard v-else padding="md">
            <UiRecordList class="divide-y divide-subtle" :items="alerts"
                item-class="grid min-w-0 items-center gap-3 py-3 lg:layout-content-action" item-test="alert" v-slot="{ item }">
                <UiRegion class="min-w-0 space-y-1 wrap-anywhere">
                    <UiHeading as="h3" size="md">{{ item.name }}</UiHeading>
                    <UiText inherit v-if="item.filter_labels?.length" class="text-sm text-secondary">{{ item.filter_labels.map(({ label }) => label).join(' · ') }}</UiText>
                    <UiText inherit v-if="item.keywords" class="text-sm text-secondary">{{ t('employer.ui.keywords-value1', undefined, { value1: item.keywords }) }}</UiText>
                </UiRegion>
                <UiRegion layout="actions">
                    <UiButton v-if="canTransfer && (item.keywords || item.filter_labels?.length)"
                        icon="link" variant="secondary" aria-haspopup="dialog"
                        @click="confirm(item, true)">{{ t('resumes.alerts.move') }} <UiText as="span" inherit class="sr-only">{{ item.name }}</UiText></UiButton>
                    <UiButton variant="ghost" icon="delete" aria-haspopup="dialog"
                        @click="confirm(item)">{{ t('employer.ui.delete') }} <UiText as="span" inherit class="sr-only">{{ item.name }}</UiText></UiButton>
                </UiRegion>
            </UiRecordList>
        </UiCard>
        <CursorControls :previous="page > 0" :next="Boolean(next)" :busy="loading || Boolean(loadError)" @previous="paginate(-1)" @next="paginate(1)" />
        <UiConfirmDialog :open="operation !== null" :variant="operation?.transfer ? 'primary' : 'danger'"
            :title="operation?.transfer ? t('resumes.alerts.move') : t('resumes.alerts.confirmDelete')"
            :description="operation?.transfer ? t('resumes.alerts.moveHint', undefined, { name: operation.item.name, company: company?.name }) : operation?.item.name"
            :confirm-label="operation?.transfer ? t('resumes.alerts.move') : t('employer.ui.delete')" :loading="saving" :close-on-confirm="false"
            @update:open="!$event && (operation = null)" @confirm="apply">
            <UiText inherit v-if="actionError" role="alert" class="text-danger">{{ actionError }}</UiText>
        </UiConfirmDialog>
    </UiRegion>
</template>
