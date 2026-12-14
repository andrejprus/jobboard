<script setup>
import { computed, onMounted, onScopeDispose, ref, useId } from 'vue';
import { useDraftGuard } from '@/composables/useDraftGuard';
import { useConfirmation } from '@/composables/useConfirmation';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { removedCompanyRows } from '@/components/companies/removedCompanyRows';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import { catalogIcons, catalogs } from '../workbench';
import { useAdminQuery } from '../composables/useAdminQuery';
import { loadAdminRecord } from '../api';
import { fetchJobTypes, saveCatalogRecord } from '../api/catalogEditor';
import { initialValues as companyValues, companyPayload } from './Companies/fields';
import { initialValues as jobValues, jobPayload } from './Jobs/fields';
import { accountValues, accountPayload, reportValues } from '../catalogFields';
import AdminCatalogFields from './AdminCatalogFields.vue';

const props = defineProps({ kind: { type: String, required: true }, record: Object });
const emit = defineEmits(['close', 'saved']);
const language = useLanguageStore();
const { text: t } = language;
const dialog = useConfirmation();
const { confirmation, runConfirmed, dismiss } = dialog;
const saving = ref(false);
const errors = ref({});
const failure = ref('');
const fields = ref({});
const formId = useId();
let initialPayload;
const creating = !props.record;
const account = ['users', 'candidates'].includes(props.kind);
const routeName = ['audience.admin', account ? 'users' : props.kind, creating ? 'store' : 'replace'].join('.');
const title = computed(() => [t(creating ? 'admin.ui.add-entry' : 'common.ui.edit'),
    props.record?.name ?? props.record?.title ?? t('navigation.admin.' + props.kind)].join(' · '));
const controller = new AbortController();
let attempt;
const original = ref(null);
const { data, error, errorState, load } = useAdminQuery(async (signal) => {
    const source = !creating && props.kind === 'candidates'
        ? (await loadAdminRecord(catalogs.users.show(props.record.id), { signal, cache: false })).data
        : props.record;
    original.value = source;
    const types = props.kind === 'jobs' || (account && (!source || source.role === 'candidate')) ? await fetchJobTypes({ signal, params: { lang: language.current } }) : [];
    if (!signal.aborted) {
        fields.value = initialValues(source);
        initialPayload = JSON.stringify(payloadForSave());
    }
    return { data: { types } };
});

function initialValues(record) {
    if (account) return accountValues(record);
    if (props.kind === 'companies') return companyValues(record);
    if (props.kind === 'moderation') return reportValues(record);
    return jobValues(record);
}

function payloadForSave() {
    if (account) return accountPayload(fields.value, original.value);
    if (props.kind === 'companies') return companyPayload(fields.value, original.value);
    if (props.kind === 'jobs') return jobPayload(fields.value, original.value);
    return { ...fields.value };
}

const dirty = computed(() => Boolean(data.value && initialPayload !== JSON.stringify(payloadForSave())));
const { canLeave } = useDraftGuard(() => dirty.value, () => saving.value, dialog, () => ({
    title: t('admin.translations.discard'), description: [title.value, t('admin.catalog.discardHint')].join(' · '),
    confirmLabel: t('admin.translations.discard'), confirmIcon: 'delete',
}));
async function closeEditor() {
    if (await canLeave()) emit('close');
}

const normalize = email => email?.trim().toLowerCase();
const risk = computed(() => {
    if (!original.value) return null;
    if (account && fields.value.email && normalize(fields.value.email) !== normalize(original.value.email)) {
        return {
            title: t('common.ui.email'), confirmIcon: 'email',
            description: [original.value.name, fields.value.email, t('confirmation.admin.email')].join(' · '),
        };
    }
    if (props.kind === 'companies') {
        const removed = removedCompanyRows(original.value.editor ?? {}, fields.value.management);
        if (removed.length) return {
            title: t('common.ui.confirm-removal'), confirmIcon: 'delete',
            description: [original.value.name, t('confirmation.hiring.removeRows'), removed.join(', ')].join(' · '),
        };
    }
    if (props.kind === 'moderation' && original.value.status !== fields.value.status && ['resolved', 'dismissed'].includes(fields.value.status)) {
        return {
            title: t(fields.value.status === 'resolved' ? 'admin.record.actions.resolveComplaint' : 'admin.record.actions.dismissComplaint'),
            description: [t('admin.record.identifier', undefined, { id: original.value.id }), fields.value.resolution_note].filter(Boolean).join(' · '),
        };
    }
    return null;
});

function save() {
    if (saving.value || !data.value || fields.value.optionsReady === false) return;
    const payload = payloadForSave();
    if (!risk.value) return persist(payload);
    const change = JSON.stringify(payload);
    void runConfirmed(() => ({ ...risk.value, confirmLabel: t('admin.ui.save-entry') }),
        () => change === JSON.stringify(payloadForSave()) && persist(payload));
}

async function persist(payload) {
    saving.value = true;
    errors.value = {};
    failure.value = '';
    try {
        const body = JSON.stringify(payload);
        if (attempt?.body !== body) attempt = { body, key: crypto.randomUUID() };
        const response = await saveCatalogRecord(props.kind, props.record?.id ?? null, payload, attempt.key, controller.signal);
        if (!controller.signal.aborted) emit('saved', response.data);
    } catch (reason) {
        if (controller.signal.aborted) return;
        errors.value = validationErrors(reason);
        if (Object.keys(errors.value).length) dismiss();
        else failure.value = errorMessage(reason);
        return errorMessage(reason);
    } finally {
        saving.value = false;
    }
}

onMounted(load);
onScopeDispose(() => controller.abort());
</script>

<template>
  <UiModal open scrollable :editor-icon="catalogIcons[kind]" :size="kind === 'moderation' ? 'lg' : 'xl'" :title="title" :busy="saving" :close-on-backdrop="false"
    :close-label="t('common.ui.close')" @close="closeEditor">
    <StateBlock v-if="error" :state="errorState" :message="error" :action-label="t('common.retry')" @action="load" />
    <StateBlock v-else-if="!data" state="loading" />
    <UiForm v-else :id="formId" :validation-route="routeName" :validation-values="fields" class="ui-editor-form" @submit="save">
      <FormErrorSummary v-if="!confirmation.open" :errors="errors" focus-on-error />
      <UiAlert v-if="failure" variant="danger" :message="failure" announce />
      <UiAlert v-if="creating && account" :message="t('admin.catalog.activation')" />
      <UiAlert v-if="creating && !account && kind !== 'moderation'" :message="t('admin.catalog.draft')" />
      <fieldset :disabled="saving" class="ui-editor-form">
        <AdminCatalogFields v-model="fields" :types="data.types" :record="original" :kind="kind" :creating="creating" :errors="errors" />
      </fieldset>
    </UiForm>
    <template v-if="data && !error" #footer>
      <UiButton icon="close" variant="secondary" :disabled="saving" @click="closeEditor">{{ t('editor.cancel') }}</UiButton>
      <UiButton icon="save" type="submit" :aria-haspopup="risk ? 'dialog' : undefined" :form="formId" :disabled="fields.optionsReady === false" :loading="saving">{{ t('admin.ui.save-entry') }}</UiButton>
    </template>
  </UiModal>
  <UiConfirmDialog v-bind="confirmation" />
</template>
