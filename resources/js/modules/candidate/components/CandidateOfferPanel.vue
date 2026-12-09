<script setup>
import { ref } from 'vue';
import UiAlert from '@/components/ui/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiConfirmDialog from '@/components/ui/UiConfirmDialog.vue';
import UiErrorState from '@/components/ui/UiErrorState.vue';
import UiSpinner from '@/components/ui/UiSpinner.vue';
import OfferVersions from '@/modules/recruitment/components/OfferVersions.vue';
import { useLanguageStore } from '@/stores/language';
import candidateApi from '../api';
import { useCandidateResource } from '../career';

const props = defineProps({ applicationId: { type: Number, required: true } });
const emit = defineEmits(['responded']);
const language = useLanguageStore();
const label = (key) => language.text(`offers.${key}`);
const base = `/applications/${props.applicationId}/offers`;
const { data, meta, busy, error, refresh } = useCandidateResource((page) => candidateApi.get(base, { params: { page } }));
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
        const result = await candidateApi.post(`${base}/${offer.id}/response`, { response });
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
