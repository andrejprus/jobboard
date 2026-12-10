<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import FormError from '@/components/forms/FormError.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import { submitContentReport } from '@/modules/reports/api';
import { useLanguageStore } from '@/stores/language';
import { computed, ref } from 'vue';
import { useAuthStore } from '@/stores/auth';
import { errorMessage } from '@/localization/apiErrors';

const props = defineProps({
    label: String,
    targetType: { type: String, required: true },
    targetId: { type: Number, required: true },
    companyId: { type: Number, default: null },
    conversationId: { type: Number, default: null },
});
const auth = useAuthStore();
const capable = computed(() => ['candidate', 'employer'].includes(auth.cabinet));
const reasons = {
    spam: 'components.moderation.reason.spam', scam: 'components.moderation.reason.scam',
    discrimination: 'components.moderation.reason.discrimination', misleading: 'components.moderation.reason.misleading',
    duplicate: 'components.moderation.reason.duplicate', inappropriate: 'components.moderation.reason.inappropriate',
    other: 'components.moderation.reason.other',
};
const reason = ref('');
const details = ref('');
const pending = ref(false);
const sent = ref(false);
const failure = ref('');
const errors = ref({});
const validation = useFieldValidation(errors);

async function submit() {
    pending.value = true;
    failure.value = '';
    errors.value = {};
    try {
        const chatReport = props.targetType === 'message' && props.conversationId;
        const endpoint = chatReport
            ? `/v1/${auth.cabinet}/messages/${props.conversationId}/reports`
            : `/v1/${auth.cabinet}/reports`;
        await submitContentReport(endpoint, {
            ...(chatReport ? { message_id: props.targetId } : { target_type: props.targetType, target_id: props.targetId }),
            reason: reason.value,
            details: details.value,
            ...(props.companyId ? { company_id: props.companyId } : {}),
        });
        sent.value = true;
    } catch (error) {
        errors.value = validationErrors(error);
        failure.value = errorMessage(error, uiText('components.moderation.submitError'));
    } finally {
        pending.value = false;
    }
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <details v-if="capable" class="ui-surface p-3 text-sm">
    <summary class="cursor-pointer font-medium text-secondary">{{ label || uiText('components.ui.report-content') }}</summary>
    <p v-if="sent" class="mt-3 text-success" role="status">{{ uiText('components.moderation.reportSent') }}</p>
    <form v-else class="mt-3 grid gap-2" @submit.prevent="submit">
      <label class="grid gap-1">
        {{ uiText('common.ui.reason') }}
        <FormSelect v-model="reason" v-bind="validation.attrs('reason')" required :placeholder="uiText('components.ui.select-reason')">
          <template #options>
            <option v-for="(label, value) in reasons" :key="value" :value="value">{{ uiText(label) }}</option>
          </template>
        </FormSelect>
      </label>
      <FormError :id="validation.id('reason')" :messages="validation.messages('reason')" />
      <label class="grid gap-1">
        {{ uiText('common.ui.details') }}
        <FormTextarea v-model="details" v-bind="validation.attrs('details')" maxlength="2000" rows="3" />
      </label>
      <FormError :id="validation.id('details')" :messages="validation.messages('details')" />
      <p v-if="failure" role="alert" class="text-danger">{{ failure }}</p>
      <UiButton :disabled="pending" type="submit" variant="secondary" size="sm" class="justify-self-start">{{ uiText('components.ui.send-report') }}</UiButton>
    </form>
  </details>
</template>
