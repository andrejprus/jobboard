<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { FormField, FormSelect } from '@/components/forms';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import type { AccountResponse } from '@/types/openapi.generated';
import { inviteCandidate, listInvitationJobs } from '../api';

const props = defineProps<{ candidateId: number; companyId?: string | number | null }>();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const page = ref(1);
const job = ref<number | ''>('');
const sending = ref(false);
const sent = ref(false);
const issue = ref('');
const { data, isFetching, error, refetch } = useQuery({
    queryKey: () => ['candidate-invitation-jobs', (auth.user as AccountResponse['data'] | null)?.id, props.companyId, props.candidateId, language.current, page.value],
    queryFn: async ({ signal }) => (await listInvitationJobs(props.candidateId, {
        params: { company_id: props.companyId, page: page.value }, signal,
    })).data,
    retry: false,
});

watch(page, () => { job.value = ''; });
async function invite() {
    if (sending.value || sent.value || job.value === '') return;
    sending.value = true;
    issue.value = '';
    try {
        await inviteCandidate(props.candidateId, { job_id: job.value }, { params: { company_id: props.companyId } });
        sent.value = true;
    } catch (reason) {
        issue.value = errorMessage(reason, t('candidate.invite.sendError'));
    } finally {
        sending.value = false;
    }
}
</script>

<template>
  <div class="space-y-3">
    <p v-if="sent" role="status" class="text-sm font-medium text-success">{{ t('candidate.invite.sent') }}</p>
    <WorkspaceStatus v-else :loading="isFetching" :error="error ? errorMessage(error, t('candidate.invite.jobsError')) : ''" @retry="refetch()">
      <UiForm validation-route="audience.employer.candidates.invite" :validation-values="{ job_id: job }" v-if="data?.data.length" class="ui-editor-form" @submit="invite">
        <FormField icon="jobs" name="job_id" :label="t('candidate.ui.open-vacancy')" required>
          <FormSelect searchable v-model="job" :placeholder="t('candidate.ui.select-a-vacancy')"
            :options="data.data.map(({ id, title }) => ({ value: id, label: title }))" :disabled="sending" />
        </FormField>
        <p v-if="issue" class="text-sm text-danger" role="alert">{{ issue }}</p>
        <UiPagination :page="page" :last-page="data.meta.last_page" :disabled="sending" size="md" compact @update:page="page = $event" />
        <UiRegion class="ui-editor-actions">
          <UiButton icon="send" type="submit" :disabled="job === ''" :loading="sending" :loading-label="t('common.ui.loading')">{{ t('common.ui.send-invitation') }}</UiButton>
        </UiRegion>
      </UiForm>
      <p v-else class="text-sm text-secondary">{{ t('candidate.invite.availableJobsEmpty') }}</p>
    </WorkspaceStatus>
  </div>
</template>
