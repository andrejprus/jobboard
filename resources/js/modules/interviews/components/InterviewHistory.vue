<script setup lang="ts">
import { computed, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import UiModal from '@/components/overlays/UiModal.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import { useCompanyContext, formatDate } from '@/composables/employerWorkspace';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { AccountResponse, EmployerInterview } from '@/types/openapi.generated';
import { loadInterviewHistory } from '../api';
import { interviewStatusKey } from '../labels';
import { InterviewStatus } from '@/generated/enums';

const props = defineProps<{ interview: EmployerInterview }>();
const emit = defineEmits<{ close: [] }>();
const page = ref(1);
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const { companyId, params } = useCompanyContext();
const { data, isFetching, error, refetch } = useQuery({
    queryKey: computed(() => ['employer-interview-history', (auth.user as AccountResponse['data'] | null)?.id, companyId.value, props.interview.id, language.current, page.value]),
    queryFn: ({ signal }) => loadInterviewHistory(props.interview.id, { params: { ...params.value, page: page.value }, signal }),
    staleTime: 0, gcTime: 0, retry: false,
});
const events: Readonly<Record<string, string>> = {
    'interview.scheduled': 'interviews.history.scheduled',
    'interview.rescheduled': 'interviews.history.rescheduled',
    'interview.responded': 'interviews.history.responded',
    'interview.cancelled': 'interviews.feedback.cancelled',
    'interview.completed': 'interviews.feedback.completed',
};
function statusLabel(value: string) {
    const status = Object.values(InterviewStatus).find((status) => status === value);
    return status ? t(interviewStatusKey(status)) : value;
}
</script>

<template>
  <UiModal scrollable open :title="t('interviews.history.title')" :description="interview.title ?? interview.job?.title" @close="emit('close')">
    <WorkspaceStatus :loading="isFetching" :error="error ? errorMessage(error) : ''" @retry="refetch()">
      <ol v-if="data?.data.length" class="divide-y divide-subtle">
        <li v-for="event in data.data" :key="event.id" class="space-y-1 py-3 wrap-anywhere text-sm">
          <p class="font-semibold">{{ t(events[event.action]) }}</p>
          <p class="text-secondary">
            <time v-if="event.created_at" :datetime="event.created_at">{{ formatDate(event.created_at) }}</time>
            <span v-if="event.actor"> · {{ event.actor }}</span>
          </p>
          <p v-if="event.status">{{ statusLabel(event.status) }}</p>
          <p v-if="event.previous_starts_at && event.starts_at && event.previous_starts_at !== event.starts_at">
            <time :datetime="event.previous_starts_at">{{ formatDate(event.previous_starts_at) }}</time>
            <UiIcon name="forward" class="mx-1" :label="t('common.ui.transition-to')" />
            <time :datetime="event.starts_at">{{ formatDate(event.starts_at) }}</time>
          </p>
          <p v-else-if="event.starts_at"><time :datetime="event.starts_at">{{ formatDate(event.starts_at) }}</time></p>
          <p v-if="event.proposed_at">{{ t('interviews.proposedTime') }} <time :datetime="event.proposed_at">{{ formatDate(event.proposed_at) }}</time></p>
        </li>
      </ol>
      <p v-else class="text-sm text-secondary">{{ t('employer.ui.no-recorded-changes') }}</p>
      <UiPagination v-if="data" :page="page" :last-page="data.meta.last_page" class="mt-4" @update:page="page = $event" />
    </WorkspaceStatus>
  </UiModal>
</template>
