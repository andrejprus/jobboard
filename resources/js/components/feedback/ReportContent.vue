<script setup>
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import * as apiRoutes from '@/generated/apiRoutes';

import UiForm from '@/components/forms/UiForm.vue';
import UiButton from '@/components/ui/UiButton.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import { submitContentReport } from '@/modules/reports/api';
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, ref } from 'vue';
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
const form = ref(null);
const chatReport = computed(() => props.targetType === 'message' && props.conversationId);
const validationRoute = computed(() => {
    if (chatReport.value) return auth.cabinet === 'employer' ? 'audience.employer.messages.reports.store' : 'audience.candidate.messages.reports.store';
    return auth.cabinet === 'employer' ? 'audience.employer.reports.store' : 'audience.candidate.reports';
});

async function submit() {
    if (pending.value || sent.value) return;
    pending.value = true;
    failure.value = '';
    errors.value = {};
    try {
        const endpoint = chatReport.value
            ? (auth.cabinet === 'employer' ? apiRoutes.audienceEmployerMessagesReportsStore : apiRoutes.audienceCandidateMessagesReportsStore)(props.conversationId)
            : (auth.cabinet === 'employer' ? apiRoutes.audienceEmployerReportsStore : apiRoutes.audienceCandidateReports)();
        await submitContentReport(endpoint, {
            ...(chatReport.value ? { message_id: props.targetId } : { target_type: props.targetType, target_id: props.targetId }),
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
    if (!sent.value) {
        await nextTick();
        form.value?.querySelector('[aria-invalid="true"], [role="alert"]')?.focus();
    }
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <UiDisclosure v-if="capable" class="ui-surface p-3 text-sm" summary-class="cursor-pointer font-medium text-secondary" :summary="label || uiText('components.ui.report-content')">
    <p v-if="sent" class="mt-3 text-success" role="status">{{ uiText('components.moderation.reportSent') }}</p>
    <UiForm v-else :validation-route="validationRoute" :ref="el => { form = el && '$el' in el ? el.$el : null }" class="mt-3 grid gap-3" :aria-busy="pending || undefined" @submit="submit">
      <FormField name="reason" :label="uiText('common.ui.reason')" :error="errors.reason" :disabled="pending" required>
        <FormSelect v-model="reason" :placeholder="uiText('components.ui.select-reason')">
          <template #options>
            <option v-for="(label, value) in reasons" :key="value" :value="value">{{ uiText(label) }}</option>
          </template>
        </FormSelect>
      </FormField>
      <FormField name="details" :label="uiText('common.ui.details')" :error="errors.details" :readonly="pending">
        <FormTextarea v-model="details" maxlength="2000" rows="3" />
      </FormField>
      <p v-if="failure" role="alert" tabindex="-1" class="text-danger">{{ failure }}</p>
      <UiButton icon="flag" :loading="pending" type="submit" variant="secondary" class="justify-self-start">{{ uiText('components.ui.send-report') }}</UiButton>
    </UiForm>
  </UiDisclosure>
</template>
