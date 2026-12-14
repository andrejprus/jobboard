<script setup>
import CatalogValue from './CatalogValue.vue';
import AdminCompanyReview from './AdminCompanyReview.vue';
import AdminCatalogLookup from './AdminCatalogLookup.vue';
import AdminCatalogEditor from './AdminCatalogEditor.vue';
import { deleteApprovedAccount, removeCatalogRecord } from '../api/catalogEditor';
import * as apiRoutes from '@/generated/apiRoutes';

import UiRegion from '@/components/layouts/UiRegion.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiDescriptionList from '@/components/data-display/UiDescriptionList.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { FormInput } from '@/components/forms';
import { validationErrors } from '@/components/forms/validationErrors';
import { AdminLevel, CompanyStatus, ReportPriority } from '@/generated/enums';
import { accessPrivateRecordResource, downloadCompanyDocument, downloadVerificationFile, loadAdminApplication, loadAdminRecord, updateAdminRecord, updatePrivacyRequest } from '@/modules/admin/api';
import { computed, defineAsyncComponent, onMounted, onScopeDispose, reactive, ref, useId } from 'vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { categories, notificationCategories } from '@/modules/notifications/types';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormField from '@/components/forms/FormField.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import { useConfirmation } from '@/composables/useConfirmation';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import { catalogIcons, catalogs, recordFields, readableValue, statusGroups } from '../workbench';
import { useAdminQuery } from '../composables/useAdminQuery';
import { download } from '../download';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const props = defineProps({
    path: { type: String, required: true },
    row: { type: Object, required: true },
});
const emit = defineEmits(['close', 'updated', 'removed']);
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const { confirmation, runConfirmed, dismiss } = useConfirmation();
const catalog = catalogs[props.path.slice(1)];
const isApplication = props.path === '/applications';
const { data, loading, error: detailError, errorState: detailErrorState, load } = useAdminQuery((signal) => isApplication
    ? loadAdminApplication(props.row.id, { signal })
    : loadAdminRecord(catalog.show(props.row.id), { signal, cache: false }));
const record = computed(() => data.value ?? props.row);
const title = computed(() => record.value.name ?? record.value.title ?? (isApplication ? record.value.job : null)
    ?? t('admin.record.identifier', undefined, { id: props.row.id }));
const form = reactive({ action: '', note: '', role: 'candidate', admin_level: AdminLevel.Moderator, title: '', message: '', category: 'system', priority: 'normal', assignee_id: '' });
const justification = ref('');
const result = ref('');
const failure = ref('');
const actionErrors = ref({});
const sensitive = ref(null);
const busy = ref(false);
const editing = ref(false);
const removing = ref(false);
const removalError = ref('');
const kind = props.path.slice(1);
const canEdit = computed(() => {
    if (!data.value || detailError.value) return false;
    if (kind === 'moderation') return auth.can('admin.moderation');
    if (!auth.can('admin.users.roles')) return false;
    if (kind === 'users' || kind === 'candidates') {
        return record.value.id !== auth.user?.id && (record.value.role !== 'admin' || auth.can('admin.pii')) && !record.value.account_deleted_at;
    }
    return (kind === 'companies' && record.value.company_status !== 'archived') || (kind === 'jobs' && record.value.status !== 'archived');
});
const canRemove = computed(() => canEdit.value && (kind === 'moderation' || kind === 'companies' || (kind === 'jobs' && record.value.status === 'draft')));
const pending = new AbortController();
onScopeDispose(() => pending.abort());

async function saved() {
    editing.value = false;
    result.value = t('admin.record.feedback.saved');
    await load();
    emit('updated');
}

async function remove() {
    if (!canRemove.value || busy.value || loading.value) return;
    busy.value = true;
    removalError.value = '';
    try {
        await removeCatalogRecord(kind, props.row.id, pending.signal);
        if (!pending.signal.aborted) emit('removed');
    } catch (reason) {
        if (!pending.signal.aborted) removalError.value = errorMessage(reason);
    } finally {
        busy.value = false;
    }
}
const deletionId = ref(null);
const deletionReason = ref('');
let notificationAttempt;

const actions = computed(() => {
    switch (props.path) {
    case '/users':
        if (record.value.account_deleted_at) return {};
        if (auth.user?.id === props.row.id) return { notify: 'admin.record.actions.sendNotification' };
        if (record.value.role === 'admin' && !auth.can('admin.users.roles')) return {};
        return {
            ...(record.value.status === 'blocked' ? { unblock: 'admin.record.actions.unblockAccount' } : { block: 'admin.record.actions.blockAccount' }),
            revoke_sessions: 'admin.record.actions.endSessionsAndRevokeAccessCredentials', notify: 'admin.record.actions.sendNotification',
            ...(auth.can('admin.users.roles') ? { role: 'admin.record.actions.changeRole' } : {}),
        };
    case '/candidates':
        return record.value.status === 'hidden' ? { restore_profile: 'admin.record.actions.restoreProfile' } : { hide_profile: 'admin.record.actions.hideProfile' };
    case '/companies':
        return {
            verify: 'admin.record.actions.verifyCompany', reject: 'admin.record.actions.rejectVerification', request_documents: 'admin.record.actions.requestDocuments',
            ...(record.value.publishing_restricted ? { restore: 'admin.record.actions.restorePublicationAccess' } : { restrict: 'admin.record.actions.restrictPublishing' }),
        };
    case '/jobs':
        return { approve: 'admin.record.actions.approvePublication', reject: 'admin.record.actions.rejectPublication', request_corrections: 'admin.record.actions.requestCorrections', hide: 'admin.record.actions.hideVacancy', archive: 'admin.record.actions.archiveVacancy' };
    case '/moderation':
        return { assign: 'admin.record.actions.assignAndPrioritize', open: 'admin.record.actions.reopenComplaint', resolved: 'admin.record.actions.resolveComplaint', dismissed: 'admin.record.actions.dismissComplaint' };
    default:
        return {};
    }
});

const roleUnchanged = computed(() => form.action === 'role' && form.role === record.value.role
    && (form.role !== 'admin' || form.admin_level === record.value.admin_level));

const needsNote = computed(() => ['block', 'reject', 'request_documents', 'restrict', 'request_corrections', 'hide', 'archive', 'restore_profile', 'hide_profile', 'resolved', 'dismissed'].includes(form.action));

const canReadSensitive = computed(() => {
    if (props.path === '/moderation') return props.row.target_type === 'message' && auth.can('admin.messages.review');
    if (isApplication) return !detailError.value && data.value?.has_resume && auth.can('admin.pii');
    return props.path === '/candidates' && auth.can('admin.pii');
});

const sensitiveActionKey = computed(() => ({
    '/moderation': 'admin.record.actions.reviewReportedMessage',
    '/applications': 'admin.record.actions.downloadSubmittedResume',
    '/candidates': 'admin.record.actions.reviewPrivateContacts',
}[props.path]));

const detailFields = computed(() => props.path === '/companies'
    ? { ...recordFields, name: 'auth.companyName' }
    : recordFields);
const visibleFields = computed(() => Object.entries(detailFields.value)
    .filter(([field]) => record.value[field] !== undefined)
    .map(([field, label]) => ({ field, label })));

function displayValue(field, value, group = field === 'status' ? statusGroups[kind] : undefined) {
    return readableValue(field, value, language, group);
}

const noteField = computed(() => props.path === '/users' ? 'reason' : props.path === '/moderation' ? 'resolution_note' : 'note');
const notificationMessageId = useId();

function payload() {
    if (props.path === '/candidates') return { hidden: form.action === 'hide_profile', note: form.note };
    if (props.path === '/moderation') {
        return form.action === 'assign'
            ? { assignee_id: form.assignee_id ? Number(form.assignee_id) : null, priority: form.priority }
            : { status: form.action, resolution_note: form.note || null };
    }
    if (props.path !== '/users') return { action: form.action, note: form.note || null };

    switch (form.action) {
    case 'block': return { action: form.action, reason: form.note };
    case 'notify': return {
        action: form.action, title: form.title, category: form.category,
        ...(typeof form.message === 'string' ? { message: form.message } : { message_document: form.message }),
    };
    case 'role': return { action: form.action, role: form.role, ...(form.role === 'admin' ? { admin_level: form.admin_level } : {}) };
    default: return { action: form.action };
    }
}

async function act(write, success) {
    if (busy.value || loading.value || detailError.value || !data.value) return false;
    busy.value = true;
    failure.value = '';
    result.value = '';
    actionErrors.value = {};

    try {
        await write();
        result.value = success;
    } catch (requestError) {
        actionErrors.value = validationErrors(requestError);
        if (Object.keys(actionErrors.value).length) dismiss();
        try {
            failure.value = requestError.response?.data instanceof Blob
                ? JSON.parse(await requestError.response.data.text()).message
                : errorMessage(requestError);
        } catch {
            failure.value = t('errors.actionFailed');
        }
    } finally {
        busy.value = false;
    }
    return failure.value || true;
}

const newCompanyStatus = ref('');
const companyStatusReason = ref('');
const companyStatusChoices = computed(() => Object.values(CompanyStatus)
    .filter((status) => status !== record.value.company_status)
    .map((value) => ({ value, label: t(`enums.company_status.${value}.label`) })));

function changeCompanyStatus() {
    if (!newCompanyStatus.value || !companyStatusReason.value || busy.value) return;
    const change = { company_status: newCompanyStatus.value, note: companyStatusReason.value };
    void runConfirmed(() => ({
        title: t('company.management.companyStatus'), confirmLabel: t('admin.ui.save-entry'), confirmIcon: 'save',
        description: [title.value, displayValue('company_status', record.value.company_status) + ' → ' + displayValue('company_status', change.company_status), change.note].join(' · '),
    }), () => auth.can('admin.companies') && act(async () => {
        await updateAdminRecord(catalog.update(props.row.id), change);
        newCompanyStatus.value = '';
        companyStatusReason.value = '';
        await load();
        emit('updated');
    }, t('admin.record.feedback.saved')));
}

function roleLabel({ role, admin_level }) {
    return [displayValue('role', role), role === 'admin' && admin_level && displayValue('admin_level', admin_level)].filter(Boolean).join(' / ');
}

function describeAction(action, data) {
    const context = [title.value, record.value.company];
    if (action === 'role') context.push(roleLabel(record.value) + ' → ' + roleLabel(data));
    if (action === 'notify') context.push(data.title);
    if (['role', 'block', 'revoke_sessions'].includes(action)) context.push(t('confirmation.admin.sessions'));
    if (action === 'archive') context.push(t('confirmation.admin.archive'));
    if (needsNote.value) context.push(form.note);
    return context.filter(Boolean).join(' · ');
}

function update() {
    const action = form.action;
    const label = actions.value[action];
    if (!label || busy.value || loading.value || !data.value || detailError.value) return;
    const change = payload();
    if (['assign', 'open'].includes(action)) return sendUpdate(change);
    if (roleUnchanged.value) return;
    void runConfirmed(() => ({
        title: t(label), confirmLabel: t(label), description: describeAction(action, change),
        confirmIcon: action === 'notify' ? 'send' : action === 'archive' ? 'archive' : catalogIcons[kind],
        variant: ['notify', 'unblock', 'verify', 'restore', 'restore_profile', 'approve'].includes(action) ? 'primary' : 'danger',
    }), () => auth.can('admin.' + kind) && actions.value[action] === label && sendUpdate(change));
}

function sendUpdate(data) {
    if (data.action === 'notify') {
        const content = JSON.stringify([data.title, data.message_document ?? data.message, data.category]);
        if (notificationAttempt?.content !== content) {
            notificationAttempt = { content, key: crypto.randomUUID() };
        }
    }

    return act(async () => {
        const config = data.action === 'notify' ? { headers: { 'Idempotency-Key': notificationAttempt.key } } : undefined;
        await updateAdminRecord(catalog.update(props.row.id), data, config);
        notificationAttempt = undefined;
        form.action = '';
        form.note = '';
        form.message = '';
        form.category = 'system';
        await load();
        emit('updated');
    }, t('admin.record.feedback.saved'));
}

function beginDeletion(id) {
    deletionId.value = id;
    deletionReason.value = '';
    failure.value = '';
}

function executeDeletion() {
    if (!auth.can('admin.users.delete') || deletionReason.value.trim().length < 10 ||
        !record.value.privacy_requests?.some(row => row.id === deletionId.value && row.status === 'approved' && row.kind === 'deletion')) return;
    return act(async () => {
        await deleteApprovedAccount(props.row.id, { privacy_request_id: deletionId.value, justification: deletionReason.value.trim() });
        deletionId.value = null;
        await load();
        emit('updated');
    }, t('admin.deletion.completed'));
}

function resolvePrivacy(request, event) {
    const status = event.submitter?.value;
    if (!['approved', 'rejected'].includes(status) || !form.note || request.status !== 'pending') return;
    const note = form.note;
    void runConfirmed(() => ({
        title: t('admin.ui.privacy-requests'),
        description: [title.value, displayValue('kind', request.kind, 'privacy_request_kind'), note,
            status === 'approved' && request.kind === 'deletion' && t('confirmation.admin.approveDeletion')].filter(Boolean).join(' · '),
        confirmLabel: t(status === 'approved' ? 'admin.ui.approve' : 'admin.ui.reject'),
        confirmIcon: status === 'approved' ? 'confirm' : 'reject', variant: status === 'approved' ? 'primary' : 'danger',
    }), () => auth.can('admin.users.export') && act(async () => {
        await updatePrivacyRequest(request.id, { status, note });
        form.note = '';
        await load();
    }, t('admin.record.feedback.privacyReviewed')));
}

function readCompanyDocument(file) {
    return act(async () => {
        const blob = await downloadCompanyDocument(props.row.id, file.id, justification.value);
        download(blob, file.filename);
        justification.value = '';
    }, t('admin.record.feedback.documentAccessRecorded'));
}

function readVerificationDocument(file) {
    return act(async () => {
        const blob = await downloadVerificationFile(props.row.id, file.id, { justification: justification.value }, { responseType: 'blob' });
        download(blob, file.name);
        justification.value = '';
    }, t('admin.record.feedback.documentAccessRecorded'));
}

function readSensitive() {
    const resource = isApplication ? apiRoutes.audienceAdminApplicationsResume : props.path === '/moderation'
        ? apiRoutes.audienceAdminModerationMessage : apiRoutes.audienceAdminCandidatesContacts;
    sensitive.value = null;

    return act(async () => {
        if (isApplication) {
            const file = await accessPrivateRecordResource(resource(props.row.id), { justification: justification.value }, { responseType: 'blob' });
            const extension = { 'application/pdf': '.pdf', 'application/msword': '.doc', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document': '.docx' }[file.type] ?? '';
            download(file, `application-${props.row.id}-resume${extension}`);
        } else {
            sensitive.value = (await accessPrivateRecordResource(resource(props.row.id), { justification: justification.value })).data;
        }
        justification.value = '';
    }, t('admin.record.feedback.accessRecorded'));
}

onMounted(load);
</script>

<template>
  <UiModal scrollable open size="lg" :editor-icon="catalogIcons[kind]" :title="title" :close-label="t('common.ui.close')" :busy="busy" @close="emit('close')">
  <div class="admin-record-content ui-editor-form" :aria-busy="loading || undefined">
    <StateBlock v-if="detailError" :state="detailErrorState" :message="detailError" :action-label="t('common.retry')" @action="load" />
    <StateBlock v-else-if="!data" state="loading" />
    <template v-else>
      <AdminCatalogEditor v-if="editing && canEdit" :kind="kind" :record="record" @saved="saved" @close="editing = false" />
      <UiConfirmDialog v-bind="confirmation" />
      <UiConfirmDialog v-if="canRemove" v-model:open="removing" :title="t('common.ui.confirm-removal')" :description="[t('navigation.admin.' + kind), title, t('confirmation.admin.remove')].join(' · ')"
        confirm-icon="delete" :confirm-label="t('common.ui.remove')" :loading="busy" :close-on-confirm="false" @confirm="remove">
        <p v-if="removalError" class="text-sm text-danger" role="alert">{{ removalError }}</p>
      </UiConfirmDialog>
      <UiDescriptionList class="ui-editor-grid admin-record-fields">
        <UiDescriptionItem v-for="{ field, label } in visibleFields" :key="field"
          class="min-w-0" :class="{ 'ui-editor-wide': ['description', 'details', 'resolution_note', 'moderation_note', 'verification_note', 'legal_address'].includes(field) }"
          :icon="fieldIcon(label)" :label="t(label)" term-class="flex items-start text-xs font-medium text-secondary"
          value-class="mt-1 whitespace-pre-line wrap-anywhere text-sm text-strong">
          <RichTextContent v-if="field === 'description' && record.description_document" :value="record.description_document" />
          <CatalogValue v-else :kind="kind" :field="field" :value="record[field]" />
        </UiDescriptionItem>
      </UiDescriptionList>

      <section v-if="record.companies || record.team" class="text-sm">
        <UiHeading as="h3" class="ui-editor-heading"><UiIcon name="companies" decorative />{{ record.team ? t('admin.ui.hr-team') : t('admin.ui.linked-companies') }}</UiHeading>
        <ul v-if="(record.team ?? record.companies).length" class="mt-2 flex flex-wrap gap-2">
          <li v-for="member in record.team ?? record.companies" :key="member.id" class="rounded-md bg-surface-muted px-2 py-1">{{ member.name }}{{ member.role ? ` · ${displayValue('role', member.role, record.team ? 'team_member_role' : 'cabinet')}` : '' }}</li>
        </ul>
        <p v-else class="mt-1 text-muted">{{ t('admin.ui.none-recorded') }}</p>
      </section>

      <AdminCompanyReview v-if="record.company_status" :record="record" @saved="saved" />
      <UiForm validation-route="audience.admin.companies.update" v-if="record.company_status" class="ui-editor-grid" @submit="changeCompanyStatus">
        <FormField icon="companies" name="company_status" :label="t('company.management.companyStatus')" required>
          <FormSelect v-model="newCompanyStatus" :options="companyStatusChoices" :placeholder="t('candidate.search.select')" />
        </FormField>
        <FormField icon="document" name="note" :label="t('common.ui.reason')" required>
          <FormInput v-model.trim="companyStatusReason" maxlength="1000" />
        </FormField>
        <UiRegion class="ui-editor-actions ui-editor-wide">
          <UiButton type="submit" aria-haspopup="dialog" icon="save" :disabled="busy || !newCompanyStatus || !companyStatusReason">{{ t('admin.ui.save-entry') }}</UiButton>
        </UiRegion>
      </UiForm>
      <section v-if="record.company_documents?.length" class="space-y-2 text-sm">
        <UiHeading as="h3" class="ui-editor-heading"><UiIcon name="document" decorative />{{ t('company.management.documents') }}</UiHeading>
        <FormField icon="security" name="justification" :label="t('admin.ui.document-access-justification')">
          <FormInput v-model.trim="justification" minlength="10" maxlength="500" />
        </FormField>
        <ul class="divide-y divide-subtle">
          <li v-for="document in record.company_documents" :key="document.id" class="ui-split py-2">
            <span class="wrap-anywhere">{{ document.title }}</span>
            <UiButton icon="download" variant="secondary" :disabled="busy || justification.length < 10" @click="readCompanyDocument(document)">{{ t('common.ui.download') }}</UiButton>
          </li>
        </ul>
      </section>
      <section v-if="record.verification_documents" class="space-y-2 text-sm">
        <UiHeading as="h3" class="ui-editor-heading"><UiIcon name="verification" decorative />{{ t('common.ui.verification-documents') }}</UiHeading>
        <p v-if="!record.verification_documents.length" class="text-muted">{{ t('admin.verification.documentsEmpty') }}</p>
        <template v-else>
          <FormField icon="security" name="justification" :label="t('admin.ui.document-access-justification')">
            <FormInput v-model.trim="justification" minlength="10" maxlength="500" />
          </FormField>
          <ul class="divide-y divide-subtle">
            <li v-for="file in record.verification_documents" :key="file.id" class="ui-split py-2">
              <span>{{ file.name }} · {{ displayValue('created_at', file.created_at) }}</span>
              <UiButton icon="download" type="button" variant="secondary" size="sm" :disabled="busy || justification.length < 10" @click="readVerificationDocument(file)">{{ t('common.ui.download') }}</UiButton>
            </li>
          </ul>
        </template>
      </section>
      <section v-if="record.active_sessions"  class="text-sm">
        <UiHeading as="h3" class="ui-editor-heading"><UiIcon name="security" decorative />{{ t('navigation.activeSessions') }}</UiHeading>
        <ul v-if="record.active_sessions.sessions.length" class="mt-1 text-secondary">
          <li v-for="(session, index) in record.active_sessions.sessions" :key="index">{{ displayValue('last_activity_at', session.last_activity_at) }}</li>
        </ul>
        <p v-else class="mt-1 text-muted">{{ record.active_sessions.available ? t('admin.ui.no-active-browser-sessions') : t('admin.sessions.inventoryUnavailable') }}</p>
      </section>

      <section v-if="record.status_history" class="text-sm">
        <UiHeading as="h3" class="ui-editor-heading"><UiIcon name="history" decorative />{{ t('common.ui.change-history') }}</UiHeading>
        <ul v-if="record.status_history.length" class="mt-2 divide-y divide-subtle">
          <li v-for="event in record.status_history" :key="event.id" class="ui-split gap-3 py-2">
            <CatalogValue :kind="kind" field="status" :value="event.status" />
            <time :datetime="event.created_at" class="text-secondary">{{ displayValue('created_at', event.created_at) }}</time>
          </li>
        </ul>
        <p v-else class="mt-1 text-muted">{{ t('admin.ui.no-changes-recorded') }}</p>
      </section>

      <section v-if="record.history" class="text-sm">
        <UiHeading as="h3" class="ui-editor-heading"><UiIcon name="history" decorative />{{ t('common.ui.change-history') }}</UiHeading>
        <ul v-if="record.history.length" class="mt-2 divide-y divide-subtle">
          <li v-for="event in record.history" :key="event.id" class="py-2">
            <div class="flex flex-wrap justify-between gap-3">
              <strong class="font-medium">{{ event.action }}</strong>
              <span class="text-secondary">{{ t('admin.ui.administrator-value1-value2', undefined, { value1: (event.actor_id), value2: (displayValue('created_at', event.created_at)) }) }}</span>
            </div>
            <p v-if="event.meta?.reason" class="mt-1 text-secondary">{{ event.meta.reason }}</p>
            <dl v-if="event.meta?.after && typeof event.meta.after === 'object'" class="mt-2 space-y-1">
              <div v-for="(after, field) in event.meta.after" :key="field" class="flex flex-wrap gap-2 text-xs">
                <dt class="font-medium"><UiIcon :name="fieldIcon(field)" class="me-1" decorative /> {{ detailFields[field] ? t(detailFields[field]) : field }}</dt>
                <dd>
                    {{ displayValue(field, event.meta.before?.[field]) }}
                    <UiIcon name="forward" :label="t('common.ui.transition-to')" />
                    {{ displayValue(field, after) }}
                </dd>
              </div>
            </dl>
          </li>
        </ul>
        <p v-else class="mt-1 text-muted">{{ t('admin.ui.no-changes-recorded') }}</p>
      </section>
      <section v-if="record.privacy_requests?.length" class="space-y-2 text-sm">
        <UiHeading as="h3" class="ui-editor-heading"><UiIcon name="privacy" decorative />{{ t('admin.ui.privacy-requests') }}</UiHeading>
        <div v-for="request in record.privacy_requests" :key="request.id" class="rounded-md border border-subtle p-3">
          <p>{{ displayValue('kind', request.kind, 'privacy_request_kind') }} · {{ displayValue('status', request.status, 'privacy_request_status') }} · {{ displayValue('created_at', request.created_at) }}</p>
          <p v-if="request.resolution_note" class="text-secondary">{{ request.resolution_note }}</p>
          <UiForm validation-route="audience.admin.privacy-requests.update" @submit="resolvePrivacy(request, $event)" v-if="request.status === 'pending' && auth.can('admin.users.export')" class="mt-2 flex flex-wrap items-end gap-2">
            <FormField icon="document" :label="t('admin.ui.review-note')" name="note" class="w-full min-w-0 sm:w-auto sm:min-w-52 sm:flex-1">
              <FormInput v-model.trim="form.note" maxlength="1000" />
            </FormField>
            <UiButton icon="confirm" type="submit" aria-haspopup="dialog" value="approved" :disabled="busy || !form.note" variant="secondary">{{ t('admin.ui.approve') }}</UiButton>
            <UiButton icon="reject" type="submit" aria-haspopup="dialog" value="rejected" :disabled="busy || !form.note" variant="secondary">{{ t('admin.ui.reject') }}</UiButton>
          </UiForm>
          <UiButton icon="delete" aria-haspopup="dialog" v-if="request.kind === 'deletion' && request.status === 'approved' && auth.can('admin.users.delete')"
            class="mt-2" variant="danger" :disabled="busy" @click="beginDeletion(request.id)">{{ t('admin.deletion.execute') }}</UiButton>
        </div>
      </section>
    </template>

    <UiForm :validation-route="`audience.admin.${path.slice(1)}.update`" :validation-values="payload()" v-if="data && !detailError && Object.keys(actions).length" class="ui-editor-grid text-sm" @submit="update">
      <FormErrorSummary v-if="!confirmation.open" :errors="actionErrors" :field-ids="{ message: notificationMessageId }" focus-on-error class="ui-editor-wide" />
      <FormField :label="t('common.ui.action')" required name="action" class="ui-editor-wide" icon="settings" :error="actionErrors.action" :loading="busy">
        <FormSelect v-model="form.action">
          <template #options>
            <option value="">{{ t('admin.ui.select-an-action') }}</option>
            <option v-for="(labelKey, key) in actions" :key="key" :value="key">{{ t(labelKey) }}</option>
          </template>
        </FormSelect>
      </FormField>
      <FormField :label="t('common.ui.reason')" v-if="needsNote" required :name="noteField" class="ui-editor-wide" icon="document" :error="actionErrors[noteField]" :loading="busy">
        <FormInput v-model.trim="form.note" maxlength="1000" />
      </FormField>
      <FormField :label="t('common.ui.role')" v-if="form.action === 'role'" name="role" icon="profile" :error="actionErrors.role" :loading="busy">
        <FormSelect v-model="form.role">
          <template #options>
            <option value="candidate">{{ t('common.ui.candidate') }}</option>
            <option value="employer">{{ t('common.ui.employer') }}</option>
            <option value="admin">{{ t('admin.ui.administrator') }}</option>
          </template>
        </FormSelect>
      </FormField>
      <FormField :label="t('admin.ui.administrator-level')" v-if="form.action === 'role' && form.role === 'admin'" name="admin_level" icon="security" :error="actionErrors.admin_level" :loading="busy">
        <FormSelect v-model="form.admin_level">
          <template #options>
            <option v-for="level in Object.values(AdminLevel)" :key="level" :value="level">{{ t(`enums.admin_level.${level}.label`) }}</option>
          </template>
        </FormSelect>
      </FormField>
      <template v-if="form.action === 'notify'">
        <FormField icon="notifications" id="admin-notification-category" name="category" :label="t('notifications.category.label')" :error="actionErrors.category" :disabled="busy">
          <FormSelect v-model="form.category" :options="categories.map(value => ({ value, label: t(notificationCategories[value].label) }))" />
        </FormField>
        <FormField :label="t('common.ui.title')" required name="title" icon="document" :error="actionErrors.title" :loading="busy">
          <FormInput v-model.trim="form.title" maxlength="120" />
        </FormField>
        <FormField :id="notificationMessageId" name="message_document" icon="notifications" :label="t('editor.notificationMessage')" class="ui-editor-wide"
          :error="actionErrors.message_document ?? actionErrors.message" :disabled="busy" required>
          <FormRichTextEditor v-model="form.message" format="json" />
        </FormField>
      </template>
      <template v-if="form.action === 'assign'">
        <FormField :label="t(auth.can('admin.users') ? 'employer.ui.assignee' : 'admin.ui.assignee-id')" name="assignee_id" icon="profile" :error="actionErrors.assignee_id" :loading="busy">
          <AdminCatalogLookup v-if="auth.can('admin.users')" v-model="form.assignee_id" source="users" moderators />
          <FormInput v-else v-model="form.assignee_id" type="number" min="1" />
        </FormField>
        <FormField :label="t('common.ui.priority')" name="priority" icon="verification" :error="actionErrors.priority" :loading="busy">
          <FormSelect v-model="form.priority">
            <template #options>
              <option v-for="choice in Object.values(ReportPriority)" :key="choice" :value="choice">{{ t(`enums.report_priority.${choice}.label`) }}</option>
            </template>
          </FormSelect>
        </FormField>
      </template>
      <UiRegion class="ui-editor-actions ui-editor-wide">
        <UiButton icon="confirm" :aria-haspopup="['assign', 'open'].includes(form.action) ? undefined : 'dialog'"
          :disabled="busy || !form.action || roleUnchanged" type="submit">{{ t('common.ui.apply-action') }}</UiButton>
      </UiRegion>
    </UiForm>

    <UiForm :validation-route="isApplication ? 'audience.admin.applications.resume' : path === '/moderation' ? 'audience.admin.moderation.message' : 'audience.admin.candidates.contacts'" v-if="data && !detailError && canReadSensitive" class="ui-editor-grid text-sm" @submit="readSensitive">
      <FormField name="justification" icon="security" :label="t('admin.ui.access-justification')" required>
        <FormInput v-model.trim="justification" minlength="10" maxlength="500" />
      </FormField>
      <UiButton icon="security" class="self-end justify-self-end" :disabled="busy" type="submit" variant="secondary">{{ t(sensitiveActionKey) }}</UiButton>
      <div v-if="sensitive" class="ui-editor-wide whitespace-pre-wrap rounded-md bg-surface-muted p-3" role="status">{{ sensitive.content ?? [sensitive.email, sensitive.phone].filter(Boolean).join(' · ') }}</div>
    </UiForm>

    <UiConfirmDialog v-if="auth.can('admin.users.delete')" :open="deletionId !== null" :title="t('admin.deletion.execute')" confirm-icon="delete" :description="title + ' · ' + t('admin.deletion.description')"
      :confirm-label="t('admin.deletion.execute')" :cancel-label="t('editor.cancel')" :loading="busy"
      :disabled="deletionReason.trim().length < 10" :close-on-confirm="false"
      @update:open="deletionId = null" @confirm="executeDeletion">
      <FormField icon="document" name="justification" required :label="t('admin.deletion.justification')" :error="failure">
        <FormTextarea v-model="deletionReason" rows="3" maxlength="500" />
      </FormField>
    </UiConfirmDialog>

    <p v-if="failure && deletionId === null" role="alert" class="text-sm text-danger">{{ failure }}</p>
    <p v-if="result" role="status" class="text-sm text-success">{{ result }}</p>
  </div>
  <template v-if="canEdit" #footer>
    <UiButton v-if="canRemove" icon="delete" variant="danger" aria-haspopup="dialog" :disabled="busy || loading"
      @click="removalError = ''; removing = true">{{ t('common.ui.remove') }}</UiButton>
    <UiButton icon="edit" aria-haspopup="dialog" :disabled="busy || loading" @click="editing = true">{{ t('common.ui.edit') }}</UiButton>
  </template>
  </UiModal>
</template>
