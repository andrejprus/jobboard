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
import { useConfirmation } from '@/composables/useConfirmation';
import { useDraftGuard } from '@/composables/useDraftGuard';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useQuery } from '@tanstack/vue-query';
import { computed, inject, ref, watch } from 'vue';
import { matchedRouteKey, onBeforeRouteUpdate, useRoute } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { formatDate as formatLocaleDate } from '@/localization/format';
import { errorMessage } from '@/localization/apiErrors';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import { formatDate, panel, useOperation, useWorkspaceData } from '@/composables/employerWorkspace';
import { adjacentPeriod, asDay, calendarPeriod, dayKey, today } from '@/utils/calendar';
import InterviewForm from '../components/InterviewForm.vue';
import InterviewHistory from '../components/InterviewHistory.vue';
import { listEmployerInterviews, loadInterviewCalendar, scheduleInterview, updateInterview } from '../api';
import { browserZone } from '../clock';
import InterviewSummary from '../components/InterviewSummary.vue';
import InterviewDateFilters from '../components/InterviewDateFilters.vue';

const route = useRoute();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const viewerZone = browserZone();
const anchorDay = ref(dayKey(today()));
const month = ref(anchorDay.value.slice(0, 7));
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
const previous = computed(() => adjacentPeriod(anchorDay.value, view.value, -1, language.current));
const next = computed(() => adjacentPeriod(anchorDay.value, view.value, 1, language.current));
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
function applicationId(query) {
    const id = Number(query.application_id);
    return Number.isSafeInteger(id) && id > 0 ? id : null;
}
const selectedApplication = computed(() => applicationId(route.query));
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
const editor = ref(null);
const editorReady = ref(false);
const formRevision = ref(0);
const statusChange = ref(null);
const dirty = computed(() => Boolean(editor.value?.dirty));
const dialog = useConfirmation();
const { confirmation, canLeave } = useDraftGuard(
    () => dirty.value, () => saving.value || (dirty.value && !!statusChange.value), dialog,
);
if (inject(matchedRouteKey, null)?.value) {
    onBeforeRouteUpdate((next, previous) => (
        next.query.company_id === previous.query.company_id && applicationId(next.query) === applicationId(previous.query)
    ) || canLeave());
}
const completing = computed(() => statusChange.value?.status === InterviewStatus.Completed);
const statusAction = computed(() => t(completing.value ? 'employer.ui.mark-completed' : 'employer.ui.cancel-interview'));
const statusDescription = computed(() => {
    const row = statusChange.value?.row;
    if (!row) return '';
    return [row.candidate?.name, row.title ?? row.job?.title, formatDate(row.starts_at), viewerZone,
        row.proposed_at && !completing.value ? t('confirmation.hiring.clearProposal') : '',
        editing.value?.id === row.id && dirty.value ? t('confirmation.discardDescription') : ''].filter(Boolean).join(' · ');
});
const history = ref(null);

watch([() => params.value.company_id, () => auth.user?.id, selectedApplication], () => {
    dialog.cancel();
    editorReady.value = false;
    editing.value = null;
    formRevision.value++;
    statusChange.value = null;
    history.value = null;
    page.value = 1;
    notice.value = '';
    problem.value = '';
    errors.value = {};
});

// List filters temporarily clear the response metadata. Keep the form mounted
// across the refresh, but show it only with current management permission.
watch([loading, meta], () => {
    if (loading.value || (error.value && !['forbidden', 'not-found'].includes(errorState.value))) return;
    editorReady.value = Boolean(meta.value.can_manage);
    if (!editorReady.value) {
        dialog.cancel();
        statusChange.value = null;
        editing.value = null;
    }
});

async function edit(row) {
    if (row === editing.value || !await canLeave()) return;
    setInterview(row);
}

function setInterview(row) {
    editing.value = row;
    problem.value = '';
    errors.value = {};
}

function applyDates() {
    page.value = 1;
    dates.value = { from: from.value || undefined, to: to.value || undefined };
}

function showDay(day) {
    month.value = day.slice(0, 7);
    selectedDay.value = day;
    anchorDay.value = day;
    from.value = day;
    to.value = day;
    applyDates();
}

function showMonth(day) {
    month.value = day.slice(0, 7);
    selectedDay.value = '';
    showPeriod(day);
}

function showPeriod(day) {
    const period = calendarPeriod(day, view.value, language.current);
    if (!period) return;
    anchorDay.value = day;
    from.value = period.from;
    to.value = period.to;
    applyDates();
}

watch(() => language.current, () => {
    if (view.value === 'week') showPeriod(anchorDay.value);
});

function chooseView(value) {
    view.value = value;
    if (timedView.value) showPeriod(anchorDay.value);
    else if (value === 'month') showMonth(anchorDay.value);
    else {
        from.value = '';
        to.value = '';
        applyDates();
    }
}

function reload() {
    return Promise.all([load(), ...(route.meta.calendar && view.value === 'month' ? [calendar.refetch()] : [])]);
}

function save(input) {
    if (!meta.value.can_manage) return;
    const row = editing.value;
    submit(async () => {
        if (row) {
            const { application_id: _application, ...fields } = input;
            await updateInterview(row.id, fields, { params: params.value });
        } else {
            await scheduleInterview(input, { params: params.value });
            formRevision.value++;
        }
        setInterview(null);
        await reload();
    }, t(row ? 'interviews.feedback.updated' : 'interviews.feedback.invitationCreated'));
}

function chooseStatus(row, status) {
    problem.value = '';
    statusChange.value = { row, status };
}

function updateStatus() {
    if (!statusChange.value || !meta.value.can_manage) return;
    const { row, status } = statusChange.value;
    submit(async () => {
        await updateInterview(row.id, { status }, { params: params.value });
        statusChange.value = null;
        if (editing.value?.id === row.id) setInterview(null);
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
      <UiButton icon="back" variant="secondary" :disabled="!previous" @click="showPeriod(previous)">{{ t('interviews.calendar.previousPeriod') }}</UiButton>
      <UiText inherit aria-live="polite" class="font-medium tabular-nums wrap-anywhere">{{ periodLabel }}</UiText>
      <UiButton icon="forward" variant="secondary" :disabled="!next" @click="showPeriod(next)">{{ t('interviews.calendar.nextPeriod') }}</UiButton>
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
              <UiButton icon="calendar" variant="secondary" :disabled="saving" :aria-haspopup="dirty && row !== editing ? 'dialog' : undefined" @click="edit(row)">{{ row.proposed_at ? t('employer.ui.use-proposed-time') : t('employer.ui.reschedule') }}</UiButton>
              <UiButton icon="confirm" v-if="new Date(row.starts_at) <= new Date()" variant="secondary" :disabled="saving" aria-haspopup="dialog" @click="chooseStatus(row, InterviewStatus.Completed)">{{ t('employer.ui.mark-completed') }}</UiButton>
              <UiButton icon="close" variant="ghost" :disabled="saving" aria-haspopup="dialog" @click="chooseStatus(row, InterviewStatus.Cancelled)">{{ t('employer.ui.cancel-interview') }}</UiButton>
            </template>
          </UiRegion>
          <RecruitmentDocuments v-if="meta.can_manage" subject="interview" :owner="row.id" :company-id="params.company_id" />
        </UiRecordList>
        <UiPagination class="mt-4" :page="meta.current_page ?? page" :last-page="meta.last_page" size="md" compact @update:page="page = $event" />
      </WorkspaceStatus>
    </UiRegion>
    <InterviewForm v-if="editorReady" v-show="meta.can_manage" ref="editor" :key="formRevision" :class="panel" :interview="editing" :application-id="selectedApplication"
      :saving="saving" :errors="errors" @save="save" @discard="edit(null)" />
  </UiRegion>
  <InterviewHistory v-if="history" :key="history.id" :interview="history" @close="history = null" />
  <UiConfirmDialog v-bind="confirmation" />
  <UiConfirmDialog :open="Boolean(statusChange)" :title="statusAction" :description="statusDescription" :error="problem"
    :variant="completing ? 'primary' : 'danger'" :confirm-icon="completing ? 'confirm' : 'status-cancelled'" :confirm-label="statusAction"
    :loading="saving" :close-on-confirm="false" @cancel="statusChange = null" @confirm="updateStatus" />
</template>
