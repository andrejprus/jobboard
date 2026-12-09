<script setup>
import { defineAsyncComponent, ref } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiAlert from '@/components/ui/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiConfirmDialog from '@/components/ui/UiConfirmDialog.vue';
import UiErrorState from '@/components/ui/UiErrorState.vue';
import UiSpinner from '@/components/ui/UiSpinner.vue';
import OfferVersions from '@/modules/recruitment/components/OfferVersions.vue';
import { useLanguageStore } from '@/stores/language';
import { employerApi } from '../api';
import { panel, useWorkspaceData } from '../workspace';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const props = defineProps({ applicationId: { type: [Number, String], required: true } });
const emit = defineEmits(['stage-changed']);
const language = useLanguageStore();
const label = (key) => language.text(`offers.${key}`);
const base = () => `/applications/${props.applicationId}/offers`;
const page = ref(1);
const { data, meta, loading, error, load, params } = useWorkspaceData(base, { filters: () => ({ page: page.value }) });
const form = ref(null);
const pending = ref(null);
const saving = ref(false);
const errors = ref({});
const notice = ref('');
const problem = ref('');

function edit(offer) {
    errors.value = {};
    problem.value = '';
    form.value = offer ? {
        id: offer.id, revision: offer.revision, title: offer.title,
        terms: offer.terms_document ?? offer.terms, expires_on: offer.expires_on,
    } : { title: '', terms: '', expires_on: '' };
}

function actions(offer) {
    const choices = [];
    if (meta.value.application_open) {
        if (offer.status === 'draft' && meta.value.can_manage) choices.push('edit', 'submit');
        if (offer.status === 'pending' && meta.value.can_approve) choices.push('approve', 'return');
        if (offer.status === 'approved' && meta.value.can_manage) choices.push('send');
    }
    if (meta.value.can_manage && ['draft', 'pending', 'approved', 'sent'].includes(offer.status)) choices.push('withdraw');
    return choices;
}

function choose(offer, action) {
    if (action === 'edit') edit(offer);
    else if (['send', 'withdraw'].includes(action)) pending.value = { offer, action };
    else change(offer, action);
}

async function run(operation, stageChanged = false) {
    if (saving.value) return;
    saving.value = true;
    errors.value = {};
    notice.value = '';
    problem.value = '';
    try {
        await operation();
        form.value = null;
        pending.value = null;
        notice.value = label('saved');
        if (page.value !== 1) page.value = 1;
        else await load();
        if (stageChanged) emit('stage-changed');
    } catch (issue) {
        errors.value = issue.response?.data?.errors ?? {};
        problem.value = issue.response?.data?.message || label('changeError');
        pending.value = null;
    } finally {
        saving.value = false;
    }
}

function save() {
    const { id, terms, ...fields } = form.value;
    const input = { ...fields, ...(typeof terms === 'string' ? { terms } : { terms_document: terms }) };
    run(() => id
        ? employerApi.patch(`${base()}/${id}`, input, { params: params.value })
        : employerApi.post(base(), input, { params: params.value }));
}

function change(offer, action) {
    run(() => employerApi.post(`${base()}/${offer.id}/actions`, {
        action, revision: offer.revision,
    }, { params: params.value }), action === 'send' || (action === 'withdraw' && !!offer.sent_at));
}

function reload() {
    problem.value = '';
    form.value = null;
    load();
}
</script>

<template>
    <section :class="panel" class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-strong">{{ label('heading') }}</h2>
            <UiButton v-if="meta.can_create && !form" variant="secondary" :disabled="saving" @click="edit()">
                {{ label('create') }}
            </UiButton>
        </div>
        <UiAlert v-if="notice" variant="success" :message="notice" announce />
        <UiAlert v-if="problem" variant="danger" :message="problem" announce>
            <template #actions><UiButton variant="secondary" @click="reload">{{ label('refresh') }}</UiButton></template>
        </UiAlert>
        <form v-if="form" class="space-y-3" @submit.prevent="save">
            <FormField :label="label('title')" :error="errors.title" required :disabled="saving">
                <FormInput v-model="form.title" maxlength="150" />
            </FormField>
            <FormField :label="label('terms')" :description="label('termsHint')" :error="errors.terms_document ?? errors.terms" required :disabled="saving">
                <FormRichTextEditor v-model="form.terms" format="json" />
            </FormField>
            <FormField :label="label('deadline')" :error="errors.expires_on" required :disabled="saving">
                <FormInput v-model="form.expires_on" type="date" />
            </FormField>
            <div class="flex flex-wrap gap-2">
                <UiButton type="submit" :loading="saving" :loading-label="label('loading')">{{ label('save') }}</UiButton>
                <UiButton variant="secondary" :disabled="saving" @click="form = null">{{ label('cancel') }}</UiButton>
            </div>
        </form>
        <UiSpinner v-if="loading" :label="label('loading')" />
        <UiErrorState v-else-if="error" :message="label('loadError')" :action-label="label('refresh')" @retry="reload" />
        <OfferVersions v-else-if="data" :offers="data" :meta="meta" :busy="saving" @page="page = $event">
            <template #actions="{ offer }">
                <div v-if="!form" class="flex flex-wrap gap-2">
                    <UiButton v-for="action in actions(offer)" :key="action" variant="secondary" :disabled="saving" @click="choose(offer, action)">
                        {{ label(`action.${action}`) }}
                    </UiButton>
                </div>
            </template>
        </OfferVersions>
        <UiConfirmDialog :open="!!pending" :title="pending ? label(`action.${pending.action}`) : ''"
            :description="pending ? label(`confirm.${pending.action}`) : ''"
            :confirm-label="label('confirm')" :cancel-label="label('cancel')"
            :variant="pending?.action === 'send' ? 'primary' : 'danger'" :loading="saving && !!pending"
            :close-on-confirm="false" @confirm="change(pending.offer, pending.action)" @cancel="pending = null" />
    </section>
</template>
