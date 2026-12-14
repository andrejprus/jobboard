<script setup>
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import UiForm from '@/components/forms/UiForm.vue';
import { OfferAction, OfferStatus } from '@/generated/enums';
import { validationErrors } from '@/components/forms/validationErrors';
import { changeOfferStatus, createOffer, offerCollection, updateOffer } from '@/modules/offers/api';
import { useConfirmation } from '@/composables/useConfirmation';
import { richTextPlain } from '@/components/forms/richTextContent';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiErrorState from '@/components/feedback/UiErrorState.vue';
import UiSpinner from '@/components/feedback/UiSpinner.vue';
import OfferVersions from '@/components/applications/OfferVersions.vue';
import { useLanguageStore } from '@/stores/language';
import { panel, useWorkspaceData } from '@/composables/employerWorkspace.js';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const props = defineProps({ recipient: String, applicationId: { type: [Number, String], required: true } });
const emit = defineEmits(['stage-changed']);
const language = useLanguageStore();
const label = (key) => language.text(`offers.${key}`);
const base = () => offerCollection(props.applicationId);
const page = ref(1);
const { data, meta, loading, error, load, params } = useWorkspaceData(base, { filters: () => ({ page: page.value }) });
const form = ref(null);
const pending = ref(null);
const saving = ref(false);
const { ask, confirmation, cancel } = useConfirmation();
let original;
function draftKey() {
    const { terms, ...values } = form.value;
    return JSON.stringify([values, richTextPlain(terms).trim() ? terms : '']);
}
const dirty = computed(() => Boolean(form.value && original !== draftKey()));
const confirming = computed(() => Boolean(pending.value || confirmation.value.open));
defineExpose({ dirty, saving, confirming });

async function closeEditor(reload = false) {
    if (saving.value) return;
    if (dirty.value && !await ask(() => ({
        title: language.text('confirmation.discardTitle'),
        description: [form.value?.title, language.text('confirmation.discardDescription')].filter(Boolean).join(' · '),
        confirmLabel: language.text('confirmation.discard'), confirmIcon: 'delete',
    }))) return;
    form.value = null;
    problem.value = '';
    if (reload) await load();
}
const errors = ref({});
const notice = ref('');
const problem = ref('');
watch([() => props.applicationId, () => params.value.company_id], () => {
    cancel();
    pending.value = null;
    form.value = null;
    problem.value = '';
    notice.value = '';
    page.value = 1;
});

function edit(offer) {
    errors.value = {};
    problem.value = '';
    form.value = offer ? {
        id: offer.id, revision: offer.revision, title: offer.title,
        terms: offer.terms_document ?? offer.terms, expires_on: offer.expires_on,
    } : { title: '', terms: '', expires_on: '' };
    original = draftKey();
}

const actionIcons = {
    edit: 'edit', [OfferAction.Submit]: 'review', [OfferAction.Approve]: 'confirm', [OfferAction.ReturnToDraft]: 'draft',
    [OfferAction.Send]: 'send', [OfferAction.Withdraw]: 'reject',
};

function actions(offer) {
    const choices = [];
    if (meta.value.application_open) {
        if (offer.status === OfferStatus.Draft && meta.value.can_manage) choices.push('edit', OfferAction.Submit);
        if (offer.status === OfferStatus.Pending && meta.value.can_approve) choices.push(OfferAction.Approve, OfferAction.ReturnToDraft);
        if (offer.status === OfferStatus.Approved && meta.value.can_manage) choices.push(OfferAction.Send);
    }
    if (meta.value.can_manage && [OfferStatus.Draft, OfferStatus.Pending, OfferStatus.Approved, OfferStatus.Sent].includes(offer.status)) choices.push(OfferAction.Withdraw);
    return choices;
}

function choose(offer, action) {
    if (action === 'edit') edit(offer);
    else if ([OfferAction.Send, OfferAction.Withdraw].includes(action)) {
        problem.value = '';
        pending.value = { offer, action };
    } else change(offer, action);
}

async function run(operation, stageChanged = false) {
    if (saving.value) return;
    saving.value = true;
    errors.value = {};
    notice.value = '';
    problem.value = '';
    const current = props.applicationId;
    const company = params.value.company_id;
    try {
        await operation();
        if (props.applicationId !== current || company !== params.value.company_id) return;
        form.value = null;
        pending.value = null;
        notice.value = label('saved');
        if (page.value !== 1) page.value = 1;
        else await load();
        if (stageChanged) emit('stage-changed');
    } catch (issue) {
        if (props.applicationId !== current || company !== params.value.company_id) return;
        errors.value = validationErrors(issue);
        problem.value = issue.response?.data?.message || label('changeError');
        if (pending.value && (issue.status ?? issue.response?.status) === 409) {
            pending.value.conflict = true;
            await load();
        }
    } finally {
        saving.value = false;
    }
}

function save() {
    const { id, terms, ...fields } = form.value;
    const input = { ...fields, ...(typeof terms === 'string' ? { terms } : { terms_document: terms }) };
    run(() => id
        ? updateOffer(props.applicationId, id, input, { params: params.value })
        : createOffer(props.applicationId, input, { params: params.value }));
}

function change(offer, action) {
    run(() => changeOfferStatus(props.applicationId, offer.id, {
        action, revision: offer.revision,
    }, { params: params.value }), action === OfferAction.Send || (action === OfferAction.Withdraw && !!offer.sent_at));
}

function reload() {
    return closeEditor(true);
}
</script>

<template>
    <section :class="panel" class="space-y-4">
        <div class="ui-split gap-3">
            <h2 class="font-semibold text-strong">{{ label('heading') }}</h2>
            <UiButton icon="add" v-if="meta.can_create && !form" variant="secondary" :disabled="saving" @click="edit()">
                {{ label('create') }}
            </UiButton>
        </div>
        <UiAlert v-if="notice" variant="success" :message="notice" announce />
        <UiAlert v-if="problem && !pending" variant="danger" :message="problem" announce>
            <template #actions><UiButton icon="refresh" variant="secondary" @click="reload">{{ label('refresh') }}</UiButton></template>
        </UiAlert>
        <UiForm :validation-route="form.id ? 'audience.employer.applications.offers.update' : 'audience.employer.applications.offers.store'" :validation-values="form" v-if="form" class="space-y-3" @submit="save">
            <FormField name="title" icon="document" :label="label('title')" :error="errors.title" required :disabled="saving">
                <FormInput v-model="form.title" maxlength="150" />
            </FormField>
            <FormField name="terms" icon="security" :label="label('terms')" :description="label('termsHint')" :error="errors.terms_document ?? errors.terms" required :disabled="saving">
                <FormRichTextEditor v-model="form.terms" format="json" />
            </FormField>
            <FormField name="expires_on" icon="calendar" :label="label('deadline')" :error="errors.expires_on" required :disabled="saving">
                <FormInput v-model="form.expires_on" type="date" />
            </FormField>
            <div class="ui-editor-actions">
                <UiButton icon="save" type="submit" :loading="saving" :loading-label="label('loading')">{{ label('save') }}</UiButton>
                <UiButton icon="close" variant="secondary" :disabled="saving" :aria-haspopup="dirty ? 'dialog' : undefined" @click="closeEditor()">{{ label('cancel') }}</UiButton>
            </div>
        </UiForm>
        <UiSpinner v-if="loading" :label="label('loading')" />
        <UiErrorState v-else-if="error" :message="label('loadError')" :action-label="label('refresh')" @retry="reload" />
        <OfferVersions v-else-if="data" :offers="data" :meta="meta" :busy="saving" @page="page = $event">
            <template #actions="{ offer }">
                <RecruitmentDocuments v-if="!form" subject="offer" :owner="offer.id" :company-id="params.company_id" />
                <div v-if="!form" class="ui-wrap">
                    <UiButton :icon="actionIcons[action]" v-for="action in actions(offer)" :key="action" variant="secondary"
                        :aria-haspopup="[OfferAction.Send, OfferAction.Withdraw].includes(action) ? 'dialog' : undefined" :disabled="saving" @click="choose(offer, action)">
                        {{ label(`action.${action}`) }}
                    </UiButton>
                </div>
            </template>
        </OfferVersions>
        <UiConfirmDialog v-bind="confirmation" />
        <UiConfirmDialog :open="!!pending" :title="pending ? label(`action.${pending.action}`) : ''"
            :description="pending ? [recipient, pending.offer.title, label(`confirm.${pending.action}`)].filter(Boolean).join(' · ') : ''"
            :confirm-icon="actionIcons[pending?.action]" :disabled="pending?.conflict" :error="problem"
            :confirm-label="label('confirm')" :cancel-label="label('cancel')"
            :variant="pending?.action === OfferAction.Send ? 'primary' : 'danger'" :loading="saving && !!pending"
            :close-on-confirm="false" @confirm="change(pending.offer, pending.action)" @cancel="pending = null" />
    </section>
</template>
