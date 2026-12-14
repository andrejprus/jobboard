<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import * as apiRoutes from '@/generated/apiRoutes';

import UiForm from '@/components/forms/UiForm.vue';
import { richTextFromPlain } from '@/components/forms/richTextContent';
import UiHeading from '@/components/ui/UiHeading.vue';
import { computed, defineAsyncComponent, reactive, ref, watch, type Ref } from 'vue';
import { FormErrorSummary, FormField, FormInput, FormMultiSelect, FormSelect, FormTextarea } from '@/components/forms';
import UiButton from '@/components/ui/UiButton.vue';
import { useWorkspaceData } from '@/composables/employerWorkspace';
import { InterviewType } from '@/generated/enums';
import { listEmployerApplications, loadEmployerApplication } from '@/modules/applications/api';
import { listEligibleTeam } from '@/modules/companies/api';
import { useLanguageStore } from '@/stores/language';
import type { EmployerApplication, EmployerInterview, ScheduleInterviewInput } from '@/types/openapi.generated';
import { browserZone, localInput, nextInterviewMinute } from '../clock';
import { interviewTypeKey } from '../labels';
import { schedulePeriod } from '../schemas/schedule';

const RichEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));
const props = defineProps<{
    interview: EmployerInterview | null;
    applicationId: number | null;
    saving: boolean;
    errors: Record<string, string[]>;
}>();
const emit = defineEmits<{ save: [input: ScheduleInterviewInput]; discard: [] }>();
const { text: t } = useLanguageStore();
const viewerZone = browserZone();
const zone = computed(() => props.interview?.timezone || viewerZone);
const earliest = ref('');
function refreshMinimum() {
    earliest.value = nextInterviewMinute(zone.value);
}
const form = reactive({
    application_id: 0,
    title: '',
    interview_type: InterviewType.Online as InterviewType,
    starts_at: '',
    ends_at: '',
    location: '',
    meeting_url: '',
    contact: '',
    description: '',
    candidate_message: '',
    interviewers: [] as number[],
    instructions: '' as string | Record<string, unknown>,
});

const typeOptions = computed(() => Object.values(InterviewType).map((value) => ({ value, label: t(interviewTypeKey(value)) })));
const values = computed(() => JSON.stringify({
    ...form, instructions: typeof form.instructions === 'string' ? richTextFromPlain(form.instructions) : form.instructions,
}));
const baseline = ref('');
const dirty = computed(() => values.value !== baseline.value);
defineExpose({ dirty });

const applicants = useWorkspaceData(apiRoutes.audienceEmployerApplicationsIndex(), { request: listEmployerApplications, filters: () => ({ per_page: 50 }) });
const applicationRows = applicants.data as Ref<EmployerApplication[] | null>;
const extraApplication = computed(() => form.application_id && !applicationRows.value?.some(({ id }) => id === form.application_id)
    ? form.application_id : null);
const outsidePage = useWorkspaceData(() => extraApplication.value ? apiRoutes.audienceEmployerApplicationsShow(extraApplication.value) : null, {
    request: (options: Parameters<typeof loadEmployerApplication>[1]) => extraApplication.value ? loadEmployerApplication(extraApplication.value, options) : Promise.resolve({ data: null }),
});
const extraRow = outsidePage.data as Ref<EmployerApplication | null>;
const choices = computed((): EmployerApplication[] => {
    const listed = applicationRows.value ?? [];
    const selected = extraRow.value;
    return selected && !listed.some(({ id }) => id === selected.id) ? [selected, ...listed] : listed;
});
const job = computed(() => choices.value.find(({ id }) => id === form.application_id)?.job?.id ?? props.interview?.job?.id);
const team = useWorkspaceData(() => job.value ? apiRoutes.audienceEmployerTeamEligible() : null, {
    request: (options: Parameters<typeof listEligibleTeam>[0]) => job.value ? listEligibleTeam(options) : Promise.resolve({ data: [] }),
    filters: () => ({ job_id: job.value, ability: 'applications.view' }),
});
const teamOptions = computed(() => {
    const selected = props.interview?.interviewers ?? [];
    const eligible = team.data.value ?? [];
    return [...new Map<number, string>([...selected, ...eligible].map(({ id, name }) => [id, name])).entries()]
        .map(([value, label]) => ({ value, label }));
});

const original = ref({ starts_at: '', ends_at: '' });
const schedule = computed(() => schedulePeriod(form, original.value, zone.value));
const periodIssues = computed(() => {
    const errors = schedule.value.errors;
    return {
        starts_at: form.starts_at && errors?.starts_at ? t(errors.starts_at) : undefined,
        ends_at: form.ends_at && errors?.ends_at ? t(errors.ends_at) : undefined,
    };
});

watch([() => props.interview, () => props.applicationId], ([row, applicationId]) => {
    refreshMinimum();
    const originalStart = row?.proposed_at || row?.starts_at || '';
    let originalEnd = row?.ends_at || '';
    if (row?.proposed_at) {
        const duration = Date.parse(row.ends_at) - Date.parse(row.starts_at);
        originalEnd = new Date(Date.parse(row.proposed_at) + duration).toISOString();
    }
    original.value = { starts_at: originalStart, ends_at: originalEnd };
    Object.assign(form, {
        application_id: row?.application_id ?? applicationId ?? 0,
        title: row?.title ?? '',
        interview_type: row?.interview_type ?? InterviewType.Online,
        starts_at: originalStart ? localInput(originalStart, zone.value) : '',
        ends_at: originalEnd ? localInput(originalEnd, zone.value) : '',
        location: row?.interview_type === InterviewType.Onsite ? row.location ?? '' : '',
        meeting_url: row?.meeting_url ?? '',
        contact: row?.contact ?? '',
        description: row?.description ?? '',
        candidate_message: row?.candidate_message ?? '',
        interviewers: row?.interviewers.map(({ id }) => id) ?? [],
        instructions: row?.instructions_document ?? row?.instructions ?? '',
    });
    baseline.value = values.value;
}, { immediate: true });

function changeApplication(value: number) {
    form.application_id = value;
    form.interviewers = [];
}

function fieldError(name: string) {
    return Object.entries(props.errors).flatMap(([path, messages]) =>
        path === name || path.startsWith(`${name}.`) ? messages : []);
}

function save() {
    const period = schedule.value;
    if (period.errors) return;
    emit('save', {
        application_id: form.application_id, title: form.title,
        interview_type: form.interview_type, timezone: zone.value, ...period.value,
        location: form.interview_type === InterviewType.Onsite ? form.location
            : form.interview_type === InterviewType.Phone && props.interview?.interview_type === InterviewType.Phone ? props.interview.location : null,
        meeting_url: form.interview_type === InterviewType.Online ? form.meeting_url : null,
        contact: form.contact || null, description: form.description || null,
        candidate_message: form.candidate_message || null, interviewers: form.interviewers,
        instructions: typeof form.instructions === 'string' ? form.instructions || null : null,
        instructions_document: typeof form.instructions === 'object' ? form.instructions : null,
    });
}
</script>

<template>
  <UiForm :validation-route="interview ? 'audience.employer.interviews.update' : 'audience.employer.interviews.store'" :validation-values="form"
    :validation-issues="periodIssues" class="min-w-0 space-y-4" @submit="save">
    <UiHeading as="h2" class="font-semibold">{{ t(interview ? 'employer.ui.reschedule-interview' : 'employer.ui.invite-to-interview') }}</UiHeading>
    <FormErrorSummary :errors="errors" focus-on-error />
    <FormField id="interview-application" name="application_id" :loading="saving" :label="t('common.ui.application')" :error="fieldError('application_id')" required>
      <FormSelect :model-value="form.application_id" :options="choices.map(({ id, candidate, job: vacancy }) => ({ value: id, label: candidate.name + ' · ' + vacancy.title }))"
        :placeholder="t('employer.ui.choose-an-application')" :disabled="saving || Boolean(interview)" @update:model-value="changeApplication($event)" />
    </FormField>
    <UiButton icon="forward" v-if="applicants.hasNext.value && !interview" variant="ghost" size="sm" :loading="applicants.loading.value" @click="applicants.loadNext()">
      {{ t('interviews.form.moreApplications') }}
    </UiButton>
    <p v-if="applicants.error.value || outsidePage.error.value" class="text-sm text-danger" role="alert">{{ applicants.error.value || outsidePage.error.value }}</p>

    <FormField id="interview-title" name="title" :loading="saving" :label="t('interviews.form.title')" :error="fieldError('title')" required>
      <FormInput v-model.trim="form.title" :maxlength="150" />
    </FormField>
    <FormField id="interview-type" name="interview_type" :loading="saving" :label="t('common.ui.format')" :error="fieldError('interview_type')" required>
      <FormSelect v-model="form.interview_type" :options="typeOptions" />
    </FormField>
    <p v-if="interview && zone !== viewerZone" class="text-sm text-secondary wrap-anywhere">{{ t('interviews.calendar.displayZone', undefined, { zone }) }}</p>
    <div class="grid min-w-0 gap-3 sm:grid-cols-2" @focusin="refreshMinimum">
      <FormField icon="calendar" id="interview-start" name="starts_at" :loading="saving" :label="t('interviews.start')" :error="fieldError('starts_at')" required>
        <FormInput v-model="form.starts_at" type="datetime-local" :min="earliest" :max="form.ends_at > earliest ? form.ends_at : undefined" />
      </FormField>
      <FormField icon="calendar" id="interview-end" name="ends_at" :loading="saving" :label="t('interviews.end')" :error="fieldError('ends_at')" required>
        <FormInput v-model="form.ends_at" type="datetime-local" :min="form.starts_at > earliest ? form.starts_at : earliest" />
      </FormField>
    </div>
    <FormField name="meeting_url" icon="link" v-if="form.interview_type === InterviewType.Online" id="interview-url" :loading="saving" :label="t('interviews.form.meetingUrl')" :error="fieldError('meeting_url')" required>
      <FormInput v-model.trim="form.meeting_url" type="url" :maxlength="500" />
    </FormField>
    <FormField name="location" icon="location" v-if="form.interview_type === InterviewType.Onsite" id="interview-address" :loading="saving" :label="t('common.ui.location')" :error="fieldError('location')" required>
      <FormInput v-model.trim="form.location" :maxlength="500" />
    </FormField>
    <FormField icon="messages" id="interview-contact" name="contact" :loading="saving" :label="t('employer.ui.candidate-contact-person')" :error="fieldError('contact')">
      <FormInput v-model.trim="form.contact" :maxlength="255" />
    </FormField>
    <FormField id="interview-team" name="interviewers" :loading="saving" :label="t('interviews.form.interviewers')" :error="fieldError('interviewers')">
      <FormMultiSelect :model-value="form.interviewers" :options="teamOptions" :disabled="!job || saving" :loading="team.loading.value"
        @update:model-value="form.interviewers = $event.filter((id): id is number => typeof id === 'number').slice(0, 20)">
        <template #option="{ option }">{{ option.label }}</template>
      </FormMultiSelect>
    </FormField>
    <UiButton icon="add" v-if="team.hasNext.value" variant="ghost" size="sm" :loading="team.loading.value" @click="team.loadNext()">{{ t('interviews.form.moreInterviewers') }}</UiButton>
    <p v-if="team.error.value" class="text-sm text-danger" role="alert">{{ team.error.value }}</p>
    <FormField id="interview-description" name="description" :loading="saving" :label="t('candidate.profile.description')" :error="fieldError('description')">
      <FormTextarea v-model="form.description" :maxlength="5000" :rows="3" />
    </FormField>
    <FormField id="interview-message" name="candidate_message" :loading="saving" :label="t('interviews.form.candidateMessage')" :error="fieldError('candidate_message')">
      <FormTextarea v-model="form.candidate_message" :maxlength="5000" :rows="3" />
    </FormField>
    <FormField id="interview-instructions" name="instructions_document" :error="fieldError('instructions_document').concat(fieldError('instructions'))" :label="t('editor.preparationInstructions')" :disabled="saving">
      <RichEditor v-model="form.instructions" format="json" />
    </FormField>
    <UiRegion layout="actions">
      <UiButton icon="send" type="submit" :loading="saving" :disabled="!form.application_id">{{ t(interview ? 'employer.ui.send-new-time' : 'common.ui.send-invitation') }}</UiButton>
      <UiButton icon="close" v-if="interview" variant="secondary" :disabled="saving" :aria-haspopup="dirty ? 'dialog' : undefined" @click="emit('discard')">{{ t('employer.ui.discard') }}</UiButton>
    </UiRegion>
  </UiForm>
</template>
