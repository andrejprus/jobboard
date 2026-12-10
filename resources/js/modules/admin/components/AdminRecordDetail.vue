<script setup>
import { validationErrors } from '@/components/forms/validationErrors';
import { AdminLevel } from '@/generated/enums';
import { accessPrivateRecordResource, downloadVerificationFile, executePrivacyDeletion, loadAdminRecord, updateAdminRecord, updatePrivacyRequest } from '@/modules/admin/api';
import { computed, defineAsyncComponent, onMounted, reactive, ref } from 'vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import FormField from '@/components/forms/FormField.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import { longFields, readableValue } from '../workbench';
import { useAdminQuery } from '../composables/useAdminQuery';
import { download } from '../download';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const props = defineProps({
    path: { type: String, required: true },
    row: { type: Object, required: true },
});
const emit = defineEmits(['close', 'updated']);
const auth = useAuthStore();
const { text: t } = useLanguageStore();
const endpoint = `${props.path}/${props.row.id}`;
const isApplication = props.path === '/applications';
const { data, loading, error: detailError, load } = useAdminQuery((signal) => loadAdminRecord(endpoint, { signal }));
const record = computed(() => data.value ?? props.row);
const title = computed(() => record.value.name ?? record.value.title ?? `Record #${props.row.id}`);
const heading = ref(null);
const form = reactive({ action: '', note: '', role: 'candidate', admin_level: AdminLevel.Moderator, title: '', message: '', priority: 'normal', assignee_id: '' });
const justification = ref('');
const result = ref('');
const failure = ref('');
const actionErrors = ref({});
const sensitive = ref(null);
const busy = ref(false);
const deletionId = ref(null);
const deletionReason = ref('');
let notificationAttempt;

const actions = computed(() => {
    switch (props.path) {
    case '/users':
        if (record.value.account_deleted_at) return {};
        if (auth.user?.id === props.row.id) return { notify: 'Notify' };
        if (record.value.role === 'admin' && !auth.can('admin.users.roles')) return {};
        return {
            ...(record.value.status === 'blocked' ? { unblock: 'Unblock account' } : { block: 'Block account' }),
            revoke_sessions: 'End sessions and revoke access credentials', notify: 'Send notification',
            ...(auth.can('admin.users.roles') ? { role: 'Change role' } : {}),
        };
    case '/candidates':
        return record.value.status === 'hidden' ? { restore_profile: 'Restore profile' } : { hide_profile: 'Hide profile' };
    case '/companies':
        return {
            verify: 'Verify company', reject: 'Reject verification', request_documents: 'Request documents',
            ...(record.value.publishing_restricted ? { restore: 'Restore publication access' } : { restrict: 'Restrict publishing' }),
        };
    case '/jobs':
        return { approve: 'Approve publication', reject: 'Reject publication', request_corrections: 'Request corrections', hide: 'Hide vacancy', archive: 'Archive vacancy' };
    case '/moderation':
        return { assign: 'Assign and prioritize', open: 'Reopen complaint', resolved: 'Resolve complaint', dismissed: 'Dismiss complaint' };
    default:
        return {};
    }
});

const needsNote = computed(() => ['block', 'reject', 'request_documents', 'restrict', 'request_corrections', 'hide', 'archive', 'restore_profile', 'hide_profile', 'resolved', 'dismissed'].includes(form.action));

const canReadSensitive = computed(() => {
    if (props.path === '/moderation') return props.row.target_type === 'message' && auth.can('admin.messages.review');
    if (isApplication) return props.row.has_resume && auth.can('admin.pii');
    return props.path === '/candidates' && auth.can('admin.pii');
});

const sensitiveAction = computed(() => ({
    '/moderation': 'Review reported message',
    '/applications': 'Download submitted resume',
    '/candidates': 'Review private contacts',
}[props.path]));

function payload() {
    if (props.path === '/candidates') return { hidden: form.action === 'hide_profile', note: form.note };
    if (props.path === '/moderation') {
        return form.action === 'assign'
            ? { assignee_id: form.assignee_id === '' ? null : Number(form.assignee_id), priority: form.priority }
            : { status: form.action, resolution_note: form.note || null };
    }
    if (props.path !== '/users') return { action: form.action, note: form.note || null };

    switch (form.action) {
    case 'block': return { action: form.action, reason: form.note };
    case 'notify': return {
        action: form.action, title: form.title,
        ...(typeof form.message === 'string' ? { message: form.message } : { message_document: form.message }),
    };
    case 'role': return { action: form.action, role: form.role, ...(form.role === 'admin' ? { admin_level: form.admin_level } : {}) };
    default: return { action: form.action };
    }
}

async function act(write, success) {
    busy.value = true;
    failure.value = '';
    result.value = '';
    actionErrors.value = {};

    try {
        await write();
        result.value = success;
    } catch (requestError) {
        actionErrors.value = validationErrors(requestError);
        try {
            failure.value = requestError.response?.data instanceof Blob
                ? JSON.parse(await requestError.response.data.text()).message
                : errorMessage(requestError);
        } catch {
            failure.value = 'The action could not be completed.';
        }
    } finally {
        busy.value = false;
    }
}

function update() {
    const data = payload();
    if (data.action === 'notify') {
        const content = JSON.stringify([data.title, data.message_document ?? data.message]);
        if (notificationAttempt?.content !== content) {
            notificationAttempt = { content, key: crypto.randomUUID() };
        }
    }

    return act(async () => {
        const config = data.action === 'notify' ? { headers: { 'Idempotency-Key': notificationAttempt.key } } : undefined;
        await updateAdminRecord(endpoint, data, config);
        notificationAttempt = undefined;
        form.action = '';
        form.note = '';
        form.message = '';
        await load();
        emit('updated');
    }, 'Change saved.');
}

function beginDeletion(id) {
    deletionId.value = id;
    deletionReason.value = '';
    failure.value = '';
}

function executeDeletion() {
    return act(async () => {
        await executePrivacyDeletion('/privacy-requests/' + deletionId.value + '/execute', { justification: deletionReason.value.trim() });
        deletionId.value = null;
        await load();
        emit('updated');
    }, t('admin.deletion.completed'));
}

function resolvePrivacy(id, status) {
    return act(async () => {
        await updatePrivacyRequest(id, { status, note: form.note });
        form.note = '';
        await load();
    }, 'Privacy request reviewed.');
}

function readVerificationDocument(file) {
    return act(async () => {
        const blob = await downloadVerificationFile(endpoint, file.id, { justification: justification.value }, { responseType: 'blob' });
        download(blob, file.name);
        justification.value = '';
    }, 'Document access recorded in the audit log.');
}

function readSensitive() {
    const resource = isApplication ? 'resume' : props.path === '/moderation' ? 'message' : 'contacts';
    sensitive.value = null;

    return act(async () => {
        if (isApplication) {
            const file = await accessPrivateRecordResource(endpoint, resource, { justification: justification.value }, { responseType: 'blob' });
            const extension = { 'application/pdf': '.pdf', 'application/msword': '.doc', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document': '.docx' }[file.type] ?? '';
            download(file, `application-${props.row.id}-resume${extension}`);
        } else {
            sensitive.value = (await accessPrivateRecordResource(endpoint, resource, { justification: justification.value })).data;
        }
        justification.value = '';
    }, 'Access recorded in the audit log.');
}

onMounted(() => {
    heading.value?.focus();
    if (!isApplication) load();
});
</script>

<template>
  <section class="ui-surface space-y-5 border-info-line p-5 shadow-sm" :aria-label="t('admin.ui.record-details')">
    <div class="flex items-start justify-between gap-4">
      <h2 ref="heading" tabindex="-1" class="text-section-heading text-strong">{{ title }}</h2>
      <UiButton type="button" variant="secondary" size="sm" @click="emit('close')">{{ t('common.ui.close') }}</UiButton>
    </div>

    <StateBlock v-if="detailError" state="error" :message="detailError" :action-label="t('common.retry')" @action="load" />
    <StateBlock v-else-if="loading && !data" state="loading" />
    <template v-else>
      <dl class="grid gap-x-5 gap-y-3 rounded-lg bg-canvas p-4 sm:grid-cols-2 lg:grid-cols-3">
        <div v-for="(label, field) in longFields" v-show="record[field] !== undefined" :key="field">
          <dt class="text-xs font-medium text-muted">{{ label }}</dt>
          <dd class="mt-1 whitespace-pre-line break-words text-sm text-strong">
            <RichTextContent v-if="field === 'description' && record.description_document" :value="record.description_document" />
            <template v-else>{{ readableValue(field, record[field]) }}</template>
          </dd>
        </div>
      </dl>

      <section v-if="record.companies || record.team" class="text-sm">
        <h3 class="font-semibold">{{ record.team ? t('admin.ui.hr-team') : t('admin.ui.linked-companies') }}</h3>
        <ul v-if="(record.team ?? record.companies).length" class="mt-2 flex flex-wrap gap-2">
          <li v-for="member in record.team ?? record.companies" :key="member.id" class="rounded-md bg-surface-muted px-2 py-1">{{ member.name }}{{ member.role ? ` · ${readableValue('role', member.role)}` : '' }}</li>
        </ul>
        <p v-else class="mt-1 text-muted">{{ t('admin.ui.none-recorded') }}</p>
      </section>

      <section v-if="record.verification_documents" class="space-y-2 text-sm">
        <h3 class="font-semibold">{{ t('common.ui.verification-documents') }}</h3>
        <p v-if="!record.verification_documents.length" class="text-muted">{{ t('admin.verification.documentsEmpty') }}</p>
        <template v-else>
          <label class="block max-w-lg font-medium">{{ t('admin.ui.document-access-justification') }}
            <input v-model.trim="justification" minlength="10" maxlength="500" class="form-control mt-1" />
          </label>
          <ul class="divide-y divide-subtle rounded-md border border-subtle">
            <li v-for="file in record.verification_documents" :key="file.id" class="flex flex-wrap items-center justify-between gap-2 p-2">
              <span>{{ file.name }} · {{ readableValue('created_at', file.created_at) }}</span>
              <UiButton type="button" variant="secondary" size="sm" :disabled="busy || justification.length < 10" @click="readVerificationDocument(file)">{{ t('common.ui.download') }}</UiButton>
            </li>
          </ul>
        </template>
      </section>
      <section v-if="record.active_sessions"  class="text-sm">
        <h3 class="font-semibold">{{ t('navigation.activeSessions') }}</h3>
        <ul v-if="record.active_sessions.sessions.length" class="mt-1 text-secondary">
          <li v-for="(session, index) in record.active_sessions.sessions" :key="index">{{ readableValue('last_activity_at', session.last_activity_at) }}</li>
        </ul>
        <p v-else class="mt-1 text-muted">{{ record.active_sessions.available ? t('admin.ui.no-active-browser-sessions') : t('admin.sessions.inventoryUnavailable') }}</p>
      </section>

      <section v-if="record.history" class="text-sm">
        <h3 class="font-semibold">{{ t('common.ui.change-history') }}</h3>
        <ul v-if="record.history.length" class="mt-2 divide-y divide-subtle rounded-md border border-subtle">
          <li v-for="event in record.history" :key="event.id" class="px-3 py-2">
            <div class="flex flex-wrap justify-between gap-3">
              <strong class="font-medium">{{ event.action }}</strong>
              <span class="text-secondary">{{ t('admin.ui.administrator-value1-value2', undefined, { value1: (event.actor_id), value2: (readableValue('created_at', event.created_at)) }) }}</span>
            </div>
            <p v-if="event.meta?.reason" class="mt-1 text-secondary">{{ event.meta.reason }}</p>
            <dl v-if="event.meta?.after && typeof event.meta.after === 'object'" class="mt-2 space-y-1">
              <div v-for="(after, field) in event.meta.after" :key="field" class="flex flex-wrap gap-2 text-xs">
                <dt class="font-medium">{{ longFields[field] ?? field }}</dt>
                <dd>
                    {{ readableValue(field, event.meta.before?.[field]) }}
                    <UiIcon name="forward" :label="t('common.ui.transition-to')" />
                    {{ readableValue(field, after) }}
                </dd>
              </div>
            </dl>
          </li>
        </ul>
        <p v-else class="mt-1 text-muted">{{ t('admin.ui.no-changes-recorded') }}</p>
      </section>
      <section v-if="record.privacy_requests?.length" class="space-y-2 text-sm">
        <h3 class="font-semibold">{{ t('admin.ui.privacy-requests') }}</h3>
        <div v-for="request in record.privacy_requests" :key="request.id" class="rounded-md border border-subtle p-3">
          <p>{{ request.kind }} · {{ request.status }} · {{ readableValue('created_at', request.created_at) }}</p>
          <p v-if="request.resolution_note" class="text-secondary">{{ request.resolution_note }}</p>
          <form v-if="request.status === 'pending' && auth.can('admin.users.export')" class="mt-2 flex flex-wrap items-end gap-2" @submit.prevent>
            <label class="min-w-52 flex-1">{{ t('admin.ui.review-note') }}<input v-model.trim="form.note" maxlength="1000" class="form-control mt-1" /></label>
            <UiButton type="button" :disabled="busy || !form.note" variant="secondary" @click="resolvePrivacy(request.id, 'approved')">{{ t('admin.ui.approve') }}</UiButton>
            <UiButton type="button" :disabled="busy || !form.note" variant="secondary" @click="resolvePrivacy(request.id, 'rejected')">{{ t('admin.ui.reject') }}</UiButton>
          </form>
          <UiButton v-if="request.kind === 'deletion' && request.status === 'approved' && auth.can('admin.users.delete')"
            class="mt-2" variant="danger" :disabled="busy" @click="beginDeletion(request.id)">{{ t('admin.deletion.execute') }}</UiButton>
        </div>
      </section>
    </template>

    <form v-if="Object.keys(actions).length" class="flex flex-wrap items-end gap-3 rounded-md border border-subtle p-4 text-sm" @submit.prevent="update">
      <label class="min-w-52 font-medium">{{ t('common.ui.action') }}
        <select v-model="form.action" required class="form-control mt-1">
          <option value="">{{ t('admin.ui.select-an-action') }}</option>
          <option v-for="(label, key) in actions" :key="key" :value="key">{{ label }}</option>
        </select>
      </label>
      <label v-if="needsNote" class="min-w-52 flex-1 font-medium">{{ t('common.ui.reason') }}
        <input v-model.trim="form.note" required maxlength="1000" class="form-control mt-1" />
      </label>
      <label v-if="form.action === 'role'" class="font-medium">{{ t('common.ui.role') }}
        <select v-model="form.role" class="form-control mt-1">
          <option value="candidate">{{ t('common.ui.candidate') }}</option><option value="employer">{{ t('common.ui.employer') }}</option><option value="admin">{{ t('admin.ui.administrator') }}</option>
        </select>
      </label>
      <label v-if="form.action === 'role' && form.role === 'admin'" class="font-medium">{{ t('admin.ui.administrator-level') }}
        <select v-model="form.admin_level" class="form-control mt-1">
          <option v-for="level in Object.values(AdminLevel)" :key="level" :value="level">{{ t(`enums.admin_level.${level}.label`, readableValue('admin_level', level)) }}</option>
        </select>
      </label>
      <template v-if="form.action === 'notify'">
        <label class="min-w-52 flex-1 font-medium">{{ t('common.ui.title') }}<input v-model.trim="form.title" required maxlength="120" class="form-control mt-1" /></label>
        <FormField id="admin-notification-message" :label="t('editor.notificationMessage')" class="w-full"
          :error="actionErrors.message_document ?? actionErrors.message" :disabled="busy" required>
          <FormRichTextEditor v-model="form.message" format="json" />
        </FormField>
      </template>
      <template v-if="form.action === 'assign'">
        <label class="font-medium">{{ t('admin.ui.assignee-id') }}<input v-model="form.assignee_id" type="number" min="1" class="form-control mt-1" /></label>
        <label class="font-medium">{{ t('common.ui.priority') }}
          <select v-model="form.priority" class="form-control mt-1">
            <option v-for="choice in ['low', 'normal', 'high', 'urgent']" :key="choice" :value="choice">{{ readableValue('priority', choice) }}</option>
          </select>
        </label>
      </template>
      <UiButton :disabled="busy || !form.action" type="submit">{{ t('common.ui.apply-action') }}</UiButton>
    </form>

    <form v-if="canReadSensitive" class="flex flex-wrap items-end gap-3 rounded-md border border-subtle p-4 text-sm" @submit.prevent="readSensitive">
      <label class="min-w-52 flex-1 font-medium">{{ t('admin.ui.access-justification') }}
        <input v-model.trim="justification" required minlength="10" maxlength="500" class="form-control mt-1" />
      </label>
      <UiButton :disabled="busy" type="submit" variant="secondary">{{ sensitiveAction }}</UiButton>
      <div v-if="sensitive" class="w-full whitespace-pre-wrap rounded-md bg-surface-muted p-3" role="status">{{ sensitive.content ?? [sensitive.email, sensitive.phone].filter(Boolean).join(' · ') }}</div>
    </form>

    <UiConfirmDialog :open="deletionId !== null" :title="t('admin.deletion.execute')" :description="t('admin.deletion.description')"
      :confirm-label="t('admin.deletion.execute')" :cancel-label="t('editor.cancel')" :loading="busy"
      :disabled="deletionReason.trim().length < 10" :close-on-confirm="false"
      @update:open="deletionId = null" @confirm="executeDeletion">
      <FormField required :label="t('admin.deletion.justification')" :error="failure">
        <FormTextarea v-model="deletionReason" rows="3" maxlength="500" />
      </FormField>
    </UiConfirmDialog>

    <p v-if="failure && deletionId === null" role="alert" class="text-sm text-danger">{{ failure }}</p>
    <p v-if="result" role="status" class="text-sm text-success">{{ result }}</p>
  </section>
</template>
