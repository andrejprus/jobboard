<script setup>
import { computed, ref } from 'vue';
import { useAuthStore } from '@/stores/auth';
import api, { errorMessage } from '@/services/api';

const props = defineProps({
    targetType: { type: String, required: true },
    targetId: { type: Number, required: true },
    companyId: { type: Number, default: null },
    conversationId: { type: Number, default: null },
});
const auth = useAuthStore();
const capable = computed(() => ['candidate', 'employer'].includes(auth.cabinet));
const reasons = { spam: 'Spam', scam: 'Suspected scam', discrimination: 'Discrimination', misleading: 'Misleading information', duplicate: 'Duplicate content', inappropriate: 'Inappropriate content', other: 'Other' };
const reason = ref('');
const details = ref('');
const pending = ref(false);
const sent = ref(false);
const failure = ref('');

async function submit() {
    pending.value = true;
    failure.value = '';
    try {
        const chatReport = props.targetType === 'message' && props.conversationId;
        const endpoint = chatReport
            ? `/v1/${auth.cabinet}/messages/${props.conversationId}/reports`
            : `/v1/${auth.cabinet}/reports`;
        await api.post(endpoint, {
            ...(chatReport ? { message_id: props.targetId } : { target_type: props.targetType, target_id: props.targetId }),
            reason: reason.value,
            details: details.value,
            ...(props.companyId ? { company_id: props.companyId } : {}),
        });
        sent.value = true;
    } catch (error) {
        failure.value = errorMessage(error, 'Could not submit the report.');
    } finally {
        pending.value = false;
    }
}
</script>

<template>
  <details v-if="capable" class="rounded-md border border-subtle bg-surface p-3 text-sm">
    <summary class="cursor-pointer font-medium text-secondary">Report content</summary>
    <p v-if="sent" class="mt-3 text-success" role="status">Your report was sent to moderation.</p>
    <form v-else class="mt-3 grid gap-2" @submit.prevent="submit">
      <label class="grid gap-1">
        Reason
        <select v-model="reason" required class="rounded-md border-control text-sm">
          <option value="" disabled>Select reason</option>
          <option v-for="(label, value) in reasons" :key="value" :value="value">{{ label }}</option>
        </select>
      </label>
      <label class="grid gap-1">
        Details
        <textarea v-model="details" maxlength="2000" rows="3" class="rounded-md border-control text-sm" />
      </label>
      <p v-if="failure" role="alert" class="text-danger">{{ failure }}</p>
      <button :disabled="pending" class="justify-self-start rounded-md border border-control px-3 py-1.5 font-semibold hover:bg-canvas disabled:opacity-50">Send report</button>
    </form>
  </details>
</template>
