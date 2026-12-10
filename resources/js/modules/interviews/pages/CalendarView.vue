<script setup>
import { InterviewFormat, InterviewStatus } from '@/generated/enums';
import FormError from '@/components/forms/FormError.vue';
import FormDatePicker from '@/components/forms/FormDatePicker.vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { scheduleInterview, updateInterview } from '@/modules/interviews/api';
import { interviewFormatKey } from '@/modules/interviews/labels';
import { computed, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiCalendar from '@/components/data-display/UiCalendar.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import FormField from '@/components/forms/FormField.vue';
import FormRichTextEditor from '@/components/forms/FormRichTextEditor.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import { field, formatDate, humanize, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const route = useRoute();
const auth = useAuthStore();
const language = useLanguageStore();
const page = ref(1);
const mine = ref(false);
const from = ref('');
const to = ref('');
const dates = ref({});
const selectedDay = ref('');
const { data, meta, loading, error, load, params, scoped } = useWorkspaceData('/interviews', {
    filters: () => ({ page: page.value, organizer_id: mine.value ? auth.user?.id : null, ...dates.value }),
});
const { data: applicants } = useWorkspaceData('/applications', { filters: () => ({ per_page: 50 }) });
const { saving, notice, problem, errors, submit } = useOperation();
const validation = useFieldValidation(errors);
const editing = ref(null);
const form = reactive({
    application_id: route.query.application_id ? Number(route.query.application_id) : '',
    starts_at: '', ends_at: '', format: InterviewFormat.Remote, location: '', contact: '', instructions: '',
});
const targetApplication = computed(() => Number(route.query.application_id) || null);
const events = computed(() => (data.value ?? []).map((row) => ({
    id: row.id, label: row.job?.title, date: row.starts_at.slice(0, 10),
})));

function localInput(date) {
    const value = new Date(date);
    return new Date(value.getTime() - value.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}

function edit(row) {
    editing.value = row?.id ?? null;
    const start = row?.proposed_at || row?.starts_at;
    const duration = row ? (new Date(row.ends_at) - new Date(row.starts_at)) : 0;
    Object.assign(form, {
        application_id: row?.application_id ?? targetApplication.value ?? '',
        starts_at: start ? localInput(start) : '',
        ends_at: start ? localInput(new Date(new Date(start).getTime() + duration)) : '',
        format: row?.format ?? InterviewFormat.Remote,
        location: row?.location ?? '',
        contact: row?.contact ?? '',
        instructions: row?.instructions_document ?? row?.instructions ?? '',
    });
}

function updateDates() {
    page.value = 1;
    dates.value = { from: from.value || undefined, to: to.value || undefined };
}

function showDay(day) {
    selectedDay.value = day;
    from.value = day;
    to.value = day;
    updateDates();
}

function showMonth(day) {
    const [year, month] = day.split('-').map(Number);
    selectedDay.value = '';
    from.value = day;
    to.value = `${day.slice(0, 8)}${new Date(year, month, 0).getDate()}`;
    updateDates();
}

function save() {
    submit(async () => {
        const { application_id, instructions, ...values } = form;
        if (typeof instructions === 'string') values.instructions = instructions || null;
        else values.instructions_document = instructions;
        values.starts_at = new Date(values.starts_at).toISOString();
        values.ends_at = new Date(values.ends_at).toISOString();
        if (editing.value) await updateInterview(editing.value, values, { params: params.value });
        else await scheduleInterview({ ...values, application_id }, { params: params.value });
        edit(null);
        await load();
    }, editing.value ? uiText('interviews.feedback.updated') : uiText('interviews.feedback.invitationCreated'));
}

function updateStatus(row, status) {
    submit(async () => {
        await updateInterview(row.id, { status }, { params: params.value });
        if (editing.value === row.id) edit(null);
        await load();
    }, status === InterviewStatus.Completed ? uiText('interviews.feedback.completed') : uiText('interviews.feedback.cancelled'));
}

const { text: uiText } = useLanguageStore();
const formatOptions = computed(() => Object.values(InterviewFormat).map(value => ({ value, label: uiText(interviewFormatKey(value)) })));
</script>

<template>
  <PageHeader :title="uiText(route.meta.calendar ? 'common.ui.interview-calendar' : 'navigation.candidate.interviews')" :description="uiText('employer.interviews.intro')" />
  <UiCalendar v-if="route.meta.calendar" class="mb-5 max-w-lg" :model-value="selectedDay" :events="events" :locale="language.current"
    :label="uiText('common.ui.interview-calendar')" :previous-label="uiText('employer.workspace.previousMonth')"
    :next-label="uiText('employer.workspace.nextMonth')" @change="showDay" @month-change="showMonth" />
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <OperationNotice class="mb-4" :notice="notice" :problem="problem" />
    <div v-if="data" class="grid items-start gap-5 xl:layout-main-side">
      <section :class="panel" aria-labelledby="scheduled-interviews">
        <h2 id="scheduled-interviews" class="font-semibold">{{ uiText('employer.ui.scheduled-interviews') }}</h2>
        <form class="my-4 flex flex-wrap items-end gap-3" @submit.prevent="updateDates">
          <FormField :label="uiText('employer.ui.from')"><FormDatePicker v-model="from" /></FormField>
          <FormField :label="uiText('employer.ui.through')"><FormDatePicker v-model="to" /></FormField>
          <button type="submit" :class="secondaryButton">{{ uiText('employer.ui.apply-dates') }}</button>
          <label class="flex items-center gap-2 self-center text-sm"><input v-model="mine" type="checkbox" @change="page = 1"> {{ uiText('employer.ui.my-calendar') }}</label>
        </form>

        <StateBlock v-if="!data.length" :title="uiText('employer.interviews.filteredEmpty')" />
        <ul v-else class="divide-y divide-subtle">
          <li v-for="row in data" :key="row.id" class="space-y-2 py-4 text-sm">
            <div class="flex items-start justify-between gap-3">
              <p class="min-w-0 wrap-anywhere font-semibold">{{ row.job.title }}</p>
              <span class="rounded-sm bg-surface-muted px-2 py-1 text-xs">{{ humanize(row.status) }}</span>
            </div>
            <p class="text-secondary"><time :datetime="row.starts_at">{{ formatDate(row.starts_at) }}</time> – <time :datetime="row.ends_at">{{ formatDate(row.ends_at) }}</time></p>
            <p v-if="row.proposed_at" class="font-medium text-info">{{ language.text('interviews.proposedTime') }} <time :datetime="row.proposed_at">{{ formatDate(row.proposed_at) }}</time></p>
            <p class="text-secondary">{{ uiText(interviewFormatKey(row.format)) }}<span v-if="row.location"> · {{ row.location }}</span></p>
            <RichTextContent v-if="row.instructions" :value="row.instructions_document ?? row.instructions" class="text-secondary" />
            <div class="flex flex-wrap gap-2">
              <RouterLink :to="scoped(`/employer/applications/${row.application_id}`)" :class="secondaryButton">{{ uiText('common.ui.application') }}</RouterLink>
              <template v-if="meta.can_manage && ![InterviewStatus.Cancelled, InterviewStatus.Completed].includes(row.status)">
                <button type="button" :class="secondaryButton" @click="edit(row)">{{ row.proposed_at ? uiText('employer.ui.use-proposed-time') : uiText('employer.ui.reschedule') }}</button>
                <button v-if="new Date(row.starts_at) <= new Date()" type="button" :class="secondaryButton" :disabled="saving" @click="updateStatus(row, InterviewStatus.Completed)">{{ uiText('employer.ui.mark-completed') }}</button>
                <button type="button" :class="secondaryButton" :disabled="saving" @click="updateStatus(row, InterviewStatus.Cancelled)">{{ uiText('employer.ui.cancel-interview') }}</button>
              </template>
            </div>
          </li>
        </ul>
        <UiPagination class="mt-4" :page="meta.current_page ?? page" :last-page="meta.last_page" size="md" compact @update:page="page = $event" />
      </section>

      <form v-if="meta.can_manage" :class="panel" class="space-y-3" @submit.prevent="save">
        <h2 class="font-semibold">{{ editing ? uiText('employer.ui.reschedule-interview') : uiText('employer.ui.invite-to-interview') }}</h2>
        <label class="block space-y-1 text-sm">
          <span>{{ uiText('common.ui.application') }}</span>
          <select v-model="form.application_id" v-bind="validation.attrs('application_id')" required :disabled="Boolean(editing)" :class="field">
            <option value="">{{ uiText('employer.ui.choose-an-application') }}</option>
            <option v-if="form.application_id && !applicants?.some((item) => item.id === form.application_id)" :value="form.application_id">{{ uiText('employer.ui.application-value1', undefined, { value1: (form.application_id) }) }}</option>
            <option v-for="item in applicants ?? []" :key="item.id" :value="item.id">{{ item.candidate.name }} · {{ item.job.title }}</option>
          </select>
        </label>
        <FormError :id="validation.id('application_id')" :messages="validation.messages('application_id')" />
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="block space-y-1 text-sm"><span>{{ language.text('interviews.start') }}</span><input v-model="form.starts_at" v-bind="validation.attrs('starts_at')" type="datetime-local" required :class="field"></label>
          <FormError :id="validation.id('starts_at')" :messages="validation.messages('starts_at')" />
          <label class="block space-y-1 text-sm"><span>{{ language.text('interviews.end') }}</span><input v-model="form.ends_at" v-bind="validation.attrs('ends_at')" type="datetime-local" required :class="field"></label>
          <FormError :id="validation.id('ends_at')" :messages="validation.messages('ends_at')" />
        </div>
        <label class="block space-y-1 text-sm">
          <span>{{ uiText('common.ui.format') }}</span>
          <FormSelect v-model="form.format" v-bind="validation.attrs('format')" :options="formatOptions" />
        </label>
        <FormError :id="validation.id('format')" :messages="validation.messages('format')" />
        <label class="block space-y-1 text-sm"><span>{{ uiText('employer.ui.address-or-meeting-url') }}</span><input v-model="form.location" v-bind="validation.attrs('location')" :type="form.format === InterviewFormat.Remote ? 'url' : 'text'" maxlength="500" :class="field"></label>
        <FormError :id="validation.id('location')" :messages="validation.messages('location')" />
        <label class="block space-y-1 text-sm"><span>{{ uiText('employer.ui.candidate-contact-person') }}</span><input v-model="form.contact" v-bind="validation.attrs('contact')" maxlength="255" :class="field"></label>
        <FormError :id="validation.id('contact')" :messages="validation.messages('contact')" />
        <FormField id="interview-instructions" name="instructions" :error="errors.instructions_document ?? errors.instructions" :label="language.text('editor.preparationInstructions')" :disabled="saving">
          <FormRichTextEditor v-model="form.instructions" format="json" />
        </FormField>
        <div class="flex gap-2">
          <button type="submit" :class="primaryButton" :disabled="saving">{{ editing ? uiText('employer.ui.send-new-time') : uiText('common.ui.send-invitation') }}</button>
          <button v-if="editing" type="button" :class="secondaryButton" @click="edit(null)">{{ uiText('employer.ui.discard') }}</button>
        </div>
      </form>
    </div>
  </WorkspaceStatus>
</template>
