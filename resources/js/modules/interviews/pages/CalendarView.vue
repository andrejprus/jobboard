<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';
import UiHeading from '@/components/ui/UiHeading.vue';
import { InterviewStatus } from '@/generated/enums';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiCalendar from '@/components/data-display/UiCalendar.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useQuery } from '@tanstack/vue-query';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { formatDate as formatLocaleDate } from '@/localization/format';
import { errorMessage } from '@/localization/apiErrors';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import { panel, useOperation, useWorkspaceData } from '@/composables/employerWorkspace';
import { asDay, dayKey, offsetDays, offsetMonths, startOfMonth } from '@/utils/calendar';
import InterviewForm from '../components/InterviewForm.vue';
import InterviewHistory from '../components/InterviewHistory.vue';
import { listEmployerInterviews, loadInterviewCalendar, scheduleInterview, updateInterview } from '../api';
import { browserZone, localInput } from '../clock';
import InterviewSummary from '../components/InterviewSummary.vue';
import InterviewDateFilters from '../components/InterviewDateFilters.vue';

const route = useRoute();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const viewerZone = browserZone();
const today = localInput(new Date(), viewerZone).slice(0, 10);
const month = ref(today.slice(0, 7));
const anchorDay = ref(today);
const view = ref(globalThis.matchMedia?.('(width < 40rem)').matches ? 'agenda' : 'month');
const viewOptions = computed(() => [
    { value: 'month', label: t('interviews.calendar.month') },
    { value: 'week', label: t('interviews.calendar.week') },
    { value: 'day', label: t('interviews.calendar.day') },
    { value: 'agenda', label: t('interviews.calendar.agenda') },
]);
const page = ref(1);
const mine = ref(false);
const from = ref('');
const to = ref('');
const dates = ref({});
const selectedDay = ref('');
const timedView = computed(() => view.value === 'week' || view.value === 'day');
const periodLabel = computed(() => {
    if (!timedView.value) return '';
    const start = asDay(from.value);
    const end = asDay(to.value);
    if (!start || !end) return '';
    const formatOptions = { dateStyle: 'medium', timeZone: 'UTC' };
    const startLabel = formatLocaleDate(start, formatOptions, language.current);
    return from.value === to.value
        ? startLabel
        : `${startLabel} – ${formatLocaleDate(end, formatOptions, language.current)}`;
});
const selectedApplication = computed(() => {
    const id = Number(route.query.application_id);
    return Number.isSafeInteger(id) && id > 0 ? id : null;
});
const calendarFilters = computed(() => ({
    application_id: selectedApplication.value,
    participant_id: mine.value ? auth.user?.id : null,
    view_timezone: viewerZone,
}));
const { data, meta, loading, error, errorState, load, params, scoped } = useWorkspaceData(apiRoutes.audienceEmployerInterviewsIndex(), {
    request: listEmployerInterviews,
    filters: () => ({ page: page.value, ...calendarFilters.value, ...dates.value }),
});
const calendar = useQuery({
    queryKey: computed(() => ['employer-interview-calendar', auth.user?.id, params.value.company_id, language.current, month.value, calendarFilters.value]),
    queryFn: ({ signal }) => loadInterviewCalendar({ signal, params: { ...params.value, ...calendarFilters.value, month: month.value } }),
    enabled: () => Boolean(route.meta.calendar) && view.value === 'month',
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
    anchorDay.value = day;
    from.value = day;
    to.value = day;
    applyDates();
}

function showMonth(day) {
    const first = asDay(day);
    if (!first) return;
    month.value = day.slice(0, 7);
    anchorDay.value = day;
    selectedDay.value = '';
    from.value = day;
    to.value = dayKey(offsetDays(offsetMonths(first, 1), -1));
    applyDates();
}

function showPeriod(day) {
    const date = asDay(day);
    if (!date) return;
    anchorDay.value = day;
    const week = view.value === 'week';
    const start = week ? offsetDays(date, -((date.getUTCDay() + 6) % 7)) : date;
    from.value = dayKey(start);
    to.value = dayKey(week ? offsetDays(start, 6) : start);
    applyDates();
}

function chooseView(value) {
    view.value = value;
    if (timedView.value) showPeriod(anchorDay.value);
    else if (value === 'month') showMonth(dayKey(startOfMonth(asDay(anchorDay.value))));
    else {
        from.value = '';
        to.value = '';
        applyDates();
    }
}

function stepPeriod(direction) {
    showPeriod(dayKey(offsetDays(asDay(anchorDay.value), direction * (view.value === 'week' ? 7 : 1))));
}

function reload() {
    return Promise.all([load(), ...(route.meta.calendar && view.value === 'month' ? [calendar.refetch()] : [])]);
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
      <UiButton icon="calendar" :to="scoped(pagePath('employer.calendar'))" variant="secondary">{{ t('interviews.ui.all-interviews') }}</UiButton>
    </template>
  </PageHeader>
  <UiRegion v-if="route.meta.calendar" class="mb-5 space-y-3">
    <UiRegion class="flex flex-wrap items-end gap-3">
      <FormField icon="calendar" id="recruitment-calendar-view" :label="t('interviews.calendar.view')">
        <FormSelect :model-value="view" :options="viewOptions" :clearable="false" @update:model-value="chooseView" />
      </FormField>
      <UiText inherit class="pb-2 text-sm text-secondary wrap-anywhere">{{ t('interviews.calendar.displayZone', undefined, { zone: viewerZone }) }}</UiText>
    </UiRegion>
    <UiCalendar v-if="view === 'month'" :model-value="selectedDay" :initial-month="anchorDay" :events="events"
      class="w-full" :locale="language.current"
      :label="t('common.ui.interview-calendar')" :previous-label="t('employer.workspace.previousMonth')"
      :next-label="t('employer.workspace.nextMonth')" @change="showDay" @month-change="showMonth">
      <template #event="{ event }">
        <UiText as="span" inherit class="text-sm text-secondary">{{ event.label }}</UiText>
      </template>
    </UiCalendar>
    <UiRegion layout="actions" v-else-if="timedView" class="items-center">
      <UiButton icon="back" variant="secondary" @click="stepPeriod(-1)">{{ t('interviews.calendar.previousPeriod') }}</UiButton>
      <UiText inherit aria-live="polite" class="font-medium tabular-nums wrap-anywhere">{{ periodLabel }}</UiText>
      <UiButton icon="forward" variant="secondary" @click="stepPeriod(1)">{{ t('interviews.calendar.nextPeriod') }}</UiButton>
    </UiRegion>
    <StateBlock v-if="view === 'month' && calendar.isError.value" state="error" :message="errorMessage(calendar.error.value)"
      :action-label="t('jobs.search.retry')" @action="calendar.refetch()" />
  </UiRegion>
  <OperationNotice class="mb-4" :notice="notice" :problem="problem" />
  <UiRegion class="grid items-start gap-5" :class="{ 'xl:layout-main-side': meta.can_manage }">
    <UiRegion as="section" :class="panel" class="min-w-0" aria-labelledby="scheduled-interviews">
      <UiHeading as="h2" id="scheduled-interviews" class="font-semibold">{{ t('employer.ui.scheduled-interviews') }}</UiHeading>
      <UiRegion class="my-4 flex flex-wrap items-center gap-3">
        <InterviewDateFilters v-if="!route.meta.calendar || !timedView" :collapsible="route.meta.calendar && view === 'agenda'"
            v-model:from="from" v-model:to="to" @apply="applyDates" />
        <FormCheckbox icon="calendar" v-model="mine" @change="page = 1">{{ t('employer.ui.my-calendar') }}</FormCheckbox>
      </UiRegion>
      <WorkspaceStatus layout="list" :loading="loading" :error="error" :error-state="errorState" @retry="load">
        <StateBlock v-if="!data?.length" :title="t('employer.interviews.filteredEmpty')" />
        <UiRecordList v-else class="divide-y divide-subtle" :items="data"
          item-class="min-w-0 space-y-2 py-4 wrap-anywhere text-sm" item-test="interview" v-slot="{ item: row }">
          <InterviewSummary :row="row" />
          <UiRegion layout="actions">
            <UiButton icon="resume" :to="scoped(pagePath('employer.applications.show', { id: row.application_id }))" variant="secondary">{{ t('common.ui.application') }}</UiButton>
            <UiButton icon="history" variant="ghost" aria-haspopup="dialog" @click="history = row">{{ t('interviews.history.title') }}</UiButton>
            <template v-if="meta.can_manage && ![InterviewStatus.Cancelled, InterviewStatus.Completed].includes(row.status)">
              <UiButton icon="calendar" variant="secondary" :disabled="saving" @click="edit(row)">{{ row.proposed_at ? t('employer.ui.use-proposed-time') : t('employer.ui.reschedule') }}</UiButton>
              <UiButton icon="confirm" v-if="new Date(row.starts_at) <= new Date()" variant="secondary" :disabled="saving" @click="updateStatus(row, InterviewStatus.Completed)">{{ t('employer.ui.mark-completed') }}</UiButton>
              <UiButton icon="close" variant="ghost" :disabled="saving" @click="cancellation = row">{{ t('employer.ui.cancel-interview') }}</UiButton>
            </template>
          </UiRegion>
          <RecruitmentDocuments v-if="meta.can_manage" subject="interview" :owner="row.id" :company-id="params.company_id" />
        </UiRecordList>
        <UiPagination class="mt-4" :page="meta.current_page ?? page" :last-page="meta.last_page" size="md" compact @update:page="page = $event" />
      </WorkspaceStatus>
    </UiRegion>
    <InterviewForm v-if="meta.can_manage" :key="formRevision" :class="panel" :interview="editing" :application-id="selectedApplication"
      :saving="saving" :errors="errors" @save="save" @discard="edit(null)" />
  </UiRegion>
  <InterviewHistory v-if="history" :key="history.id" :interview="history" @close="history = null" />
  <UiConfirmDialog :open="Boolean(cancellation)" :title="t('employer.ui.cancel-interview')" :description="cancellation?.title ?? cancellation?.job?.title"
    :confirm-label="t('employer.ui.cancel-interview')" :loading="saving" :close-on-confirm="false"
    @update:open="!$event && (cancellation = null)" @confirm="updateStatus(cancellation, InterviewStatus.Cancelled)">
    <OperationNotice :problem="problem" />
  </UiConfirmDialog>
</template>
