<script setup>
import { answerOffer, listCandidateOffers } from '@/modules/offers/api';
import { ref } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiErrorState from '@/components/feedback/UiErrorState.vue';
import UiSpinner from '@/components/feedback/UiSpinner.vue';
import OfferVersions from '@/modules/offers/components/OfferVersions.vue';
import { useLanguageStore } from '@/stores/language';
import { useCandidateResource } from '../../../composables/candidateWorkspace';

const props = defineProps({ applicationId: { type: Number, required: true }, offerId: { type: Number, default: undefined } });
const emit = defineEmits(['responded']);
const language = useLanguageStore();
const label = (key) => language.text(`offers.${key}`);
const { data, meta, busy, error, refresh } = useCandidateResource((page) =>
    listCandidateOffers(props.applicationId, { params: { page, ...(props.offerId ? { offer_id: props.offerId } : {}) } }));
const pending = ref(null);
const saving = ref(false);
const notice = ref('');
const failure = ref('');

async function respond() {
    if (saving.value || !pending.value) return;
    const { offer, response } = pending.value;
    saving.value = true;
    notice.value = '';
    failure.value = '';
    try {
        const result = await answerOffer(props.applicationId, offer.id, { response });
        pending.value = null;
        notice.value = label('responseSaved');
        emit('responded', result.data);
        await refresh();
    } catch (issue) {
        failure.value = issue.response?.data?.message || label('changeError');
        pending.value = null;
    } finally {
        saving.value = false;
    }
}

function reload() {
    failure.value = '';
    refresh(meta.value.current_page);
}
</script>

<template>
    <div class="mt-3 space-y-3">
        <UiAlert v-if="notice" variant="success" :message="notice" announce />
        <UiAlert v-if="failure" variant="danger" :message="failure" announce>
            <template #actions><UiButton variant="secondary" @click="reload">{{ label('refresh') }}</UiButton></template>
        </UiAlert>
        <UiSpinner v-if="busy" :label="label('loading')" />
        <UiErrorState v-else-if="error" :message="label('loadError')" :action-label="label('refresh')" @retry="reload" />
        <OfferVersions v-else-if="data" :offers="data" :meta="meta" :busy="saving" @page="refresh">
            <template #actions="{ offer }">
                <div v-if="offer.status === 'sent' && meta.can_respond" class="flex flex-wrap gap-2">
                    <UiButton :disabled="saving" @click="pending = { offer, response: 'accept' }">{{ label('action.accept') }}</UiButton>
                    <UiButton variant="secondary" :disabled="saving" @click="pending = { offer, response: 'decline' }">{{ label('action.decline') }}</UiButton>
                </div>
            </template>
        </OfferVersions>
        <UiConfirmDialog :open="!!pending" :title="pending ? label(`action.${pending.response}`) : ''"
            :description="pending ? label(`confirm.${pending.response}`) : ''" :confirm-label="label('confirm')"
            :cancel-label="label('cancel')" :variant="pending?.response === 'accept' ? 'primary' : 'danger'"
            :loading="saving && !!pending" :close-on-confirm="false" @confirm="respond" @cancel="pending = null" />
    </div>
</template>
