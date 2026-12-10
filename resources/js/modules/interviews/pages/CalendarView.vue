<script setup>
import { InterviewStatus, InterviewType } from '@/generated/enums';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormDatePicker from '@/components/forms/FormDatePicker.vue';
import FormField from '@/components/forms/FormField.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiCalendar from '@/components/data-display/UiCalendar.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useQuery } from '@tanstack/vue-query';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import { formatDate, panel, useOperation, useWorkspaceData } from '@/composables/employerWorkspace';
import InterviewForm from '../components/InterviewForm.vue';
import InterviewHistory from '../components/InterviewHistory.vue';
import { listEmployerInterviews, loadInterviewCalendar, scheduleInterview, updateInterview } from '../api';
import { browserZone, localInput } from '../clock';
import { interviewStatusKey, interviewTypeKey } from '../labels';

const route = useRoute();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const viewerZone = browserZone();
const month = ref(localInput(new Date(), viewerZone).slice(0, 7));
const page = ref(1);
const mine = ref(false);
const from = ref('');
const to = ref('');
const dates = ref({});
const selectedDay = ref('');
const selectedApplication = computed(() => {
    const id = Number(route.query.application_id);
    return Number.isSafeInteger(id) && id > 0 ? id : null;
});
const calendarFilters = computed(() => ({
    application_id: selectedApplication.value,
    participant_id: mine.value ? auth.user?.id : null,
    view_timezone: viewerZone,
}));
const { data, meta, loading, error, errorState, load, params, scoped } = useWorkspaceData('/interviews', {
    request: listEmployerInterviews,
    filters: () => ({ page: page.value, ...calendarFilters.value, ...dates.value }),
});
const calendar = useQuery({
    queryKey: computed(() => ['employer-interview-calendar', auth.user?.id, params.value.company_id, language.current, month.value, calendarFilters.value]),
    queryFn: ({ signal }) => loadInterviewCalendar({ signal, params: { ...params.value, ...calendarFilters.value, month: month.value } }),
    enabled: () => Boolean(route.meta.calendar),
});
const events = computed(() => calendar.data.value?.data.map(({ date, count }) => ({
    id: date, date, count, label: t('interviews.calendar.dayCount', undefined, { count }),
})) ?? []);
const { saving, notice, problem, errors, submit } = useOperation();
const editing = ref(null);
const formRevision = ref(0);
const cancellation = ref(null);
const history = ref(null);

watch([() => params.value.company_id, selectedApplication], () => {
    editing.value = null;
    formRevision.value++;
    cancellation.value = null;
    history.value = null;
    page.value = 1;
    problem.value = '';
    errors.value = {};
});

function edit(row) {
    editing.value = row;
    problem.value = '';
    errors.value = {};
}

function applyDates() {
    page.value = 1;
    dates.value = { from: from.value || undefined, to: to.value || undefined };
}

function showDay(day) {
    selectedDay.value = day;
    from.value = day;
    to.value = day;
    applyDates();
}

function showMonth(day) {
    const [year, selectedMonth] = day.split('-').map(Number);
    month.value = day.slice(0, 7);
    selectedDay.value = '';
    from.value = day;
    to.value = `${day.slice(0, 8)}${new Date(year, selectedMonth, 0).getDate()}`;
    applyDates();
}

function reload() {
    return Promise.all([load(), ...(route.meta.calendar ? [calendar.refetch()] : [])]);
}

function save(input) {
    const row = editing.value;
    submit(async () => {
        if (row) {
            const { application_id: _application, ...fields } = input;
            await updateInterview(row.id, fields, { params: params.value });
        } else {
            await scheduleInterview(input, { params: params.value });
            formRevision.value++;
        }
        edit(null);
        await reload();
    }, t(row ? 'interviews.feedback.updated' : 'interviews.feedback.invitationCreated'));
}

function updateStatus(row, status) {
    submit(async () => {
        await updateInterview(row.id, { status }, { params: params.value });
        cancellation.value = null;
        if (editing.value?.id === row.id) edit(null);
        await reload();
    }, t(status === InterviewStatus.Completed ? 'interviews.feedback.completed' : 'interviews.feedback.cancelled'));
}
</script>

<template>
  <PageHeader :title="t(route.meta.calendar ? 'common.ui.interview-calendar' : 'navigation.candidate.interviews')" :description="t('employer.interviews.intro')">
    <template v-if="selectedApplication" #actions>
      <UiButton :to="scoped('/employer/calendar')" variant="secondary">{{ t('interviews.ui.all-interviews') }}</UiButton>
    </template>
  </PageHeader>
  <div v-if="route.meta.calendar" class="mb-5 max-w-lg">
    <UiCalendar :model-value="selectedDay" :events="events" :locale="language.current"
      :label="t('common.ui.interview-calendar')" :previous-label="t('employer.workspace.previousMonth')"
      :next-label="t('employer.workspace.nextMonth')" @change="showDay" @month-change="showMonth" />
    <StateBlock v-if="calendar.isError.value" state="error" :message="errorMessage(calendar.error.value)"
      :action-label="t('jobs.search.retry')" @action="calendar.refetch()" />
  </div>
  <OperationNotice class="mb-4" :notice="notice" :problem="problem" />
  <div class="grid items-start gap-5" :class="{ 'xl:layout-main-side': meta.can_manage }">
    <section :class="panel" class="min-w-0" aria-labelledby="scheduled-interviews">
      <h2 id="scheduled-interviews" class="font-semibold">{{ t('employer.ui.scheduled-interviews') }}</h2>
      <form class="my-4 flex flex-wrap items-end gap-3" @submit.prevent="applyDates">
        <FormField :label="t('employer.ui.from')"><FormDatePicker v-model="from" /></FormField>
        <FormField :label="t('employer.ui.through')"><FormDatePicker v-model="to" /></FormField>
        <UiButton type="submit" variant="secondary">{{ t('employer.ui.apply-dates') }}</UiButton>
        <FormCheckbox v-model="mine" @change="page = 1">{{ t('employer.ui.my-calendar') }}</FormCheckbox>
      </form>
      <WorkspaceStatus layout="list" :loading="loading" :error="error" :error-state="errorState" @retry="load">
        <StateBlock v-if="!data?.length" :title="t('employer.interviews.filteredEmpty')" />
        <ul v-else class="divide-y divide-subtle">
          <li v-for="row in data" :key="row.id" class="min-w-0 space-y-2 py-4 wrap-anywhere text-sm" data-test="interview">
            <div class="flex flex-wrap items-start justify-between gap-2">
              <div>
                <h3 class="font-semibold">{{ row.title ?? row.job?.title }}</h3>
                <p v-if="row.job?.title && row.job.title !== row.title" class="text-secondary">{{ row.job.title }}</p>
              </div>
              <UiBadge variant="info">{{ t(interviewStatusKey(row.status)) }}</UiBadge>
            </div>
            <p class="text-secondary">
              <time :datetime="row.starts_at">{{ formatDate(row.starts_at) }}</time> – <time :datetime="row.ends_at">{{ formatDate(row.ends_at) }}</time>
            </p>
            <p v-if="row.proposed_at" class="font-medium text-info">{{ t('interviews.proposedTime') }} <time :datetime="row.proposed_at">{{ formatDate(row.proposed_at) }}</time></p>
            <p class="text-secondary">
              {{ t(interviewTypeKey(row.interview_type, row.format)) }}
              <span v-if="row.interview_type === InterviewType.Onsite && row.location"> · {{ row.location }}</span>
              <template v-if="row.meeting_url && /^https?:\/\//i.test(row.meeting_url)">
                <span> · </span><a :href="row.meeting_url" target="_blank" rel="noopener noreferrer" class="text-info underline">{{ t('interviews.ui.open-meeting-link') }}</a>
              </template>
            </p>
            <p v-if="row.interviewers.length" class="text-secondary">{{ t('interviews.form.interviewers') }} · {{ row.interviewers.map(({ name }) => name).join(', ') }}</p>
            <p v-if="row.description" class="whitespace-pre-line text-secondary">{{ row.description }}</p>
            <RichTextContent v-if="row.instructions" :value="row.instructions_document ?? row.instructions" class="text-secondary" />
            <div class="flex flex-wrap gap-2">
              <UiButton :to="scoped(`/employer/applications/${row.application_id}`)" variant="secondary">{{ t('common.ui.application') }}</UiButton>
              <UiButton variant="ghost" @click="history = row">{{ t('interviews.history.title') }}</UiButton>
              <template v-if="meta.can_manage && ![InterviewStatus.Cancelled, InterviewStatus.Completed].includes(row.status)">
                <UiButton variant="secondary" :disabled="saving" @click="edit(row)">{{ row.proposed_at ? t('employer.ui.use-proposed-time') : t('employer.ui.reschedule') }}</UiButton>
                <UiButton v-if="new Date(row.starts_at) <= new Date()" variant="secondary" :disabled="saving" @click="updateStatus(row, InterviewStatus.Completed)">{{ t('employer.ui.mark-completed') }}</UiButton>
                <UiButton variant="ghost" :disabled="saving" @click="cancellation = row">{{ t('employer.ui.cancel-interview') }}</UiButton>
              </template>
            </div>
          </li>
        </ul>
        <UiPagination class="mt-4" :page="meta.current_page ?? page" :last-page="meta.last_page" size="md" compact @update:page="page = $event" />
      </WorkspaceStatus>
    </section>
    <InterviewForm v-if="meta.can_manage" :key="formRevision" :class="panel" :interview="editing" :application-id="selectedApplication"
      :saving="saving" :errors="errors" @save="save" @discard="edit(null)" />
  </div>
  <InterviewHistory v-if="history" :key="history.id" :interview="history" @close="history = null" />
  <UiConfirmDialog :open="Boolean(cancellation)" :title="t('employer.ui.cancel-interview')" :description="cancellation?.title ?? cancellation?.job?.title"
    :confirm-label="t('employer.ui.cancel-interview')" :loading="saving" :close-on-confirm="false"
    @update:open="!$event && (cancellation = null)" @confirm="updateStatus(cancellation, InterviewStatus.Cancelled)">
    <OperationNotice :problem="problem" />
  </UiConfirmDialog>
</template>
