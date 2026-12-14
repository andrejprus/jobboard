<script setup>
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useConfirmation } from '@/composables/useConfirmation';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { FormField, FormInput } from '@/components/forms';
import { InterviewResponse, InterviewStatus, InterviewStatusUpcoming } from '@/generated/enums';
import { answerInterview, listCandidateInterviews } from '@/modules/interviews/api';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useLanguageStore } from '@/stores/language';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { button, card, input, moment, primary, useCandidateResource, useMutation } from '../../../composables/candidateWorkspace';
import CandidateInterviewSummary from '../components/CandidateInterviewSummary.vue';
import { browserZone, interviewInstant, nextInterviewMinute } from '../clock';

const { confirmation, runConfirmed } = useConfirmation();
const route = useRoute();
const language = useLanguageStore();
const proposing = ref(null);
const date = ref('');
const zone = browserZone();
const proposal = computed(() => interviewInstant(date.value, zone));
const proposalIssues = computed(() => date.value && !proposal.value
    ? { proposed_at: language.text('interviews.form.invalidLocalTime') } : {});
const { data, meta, busy, error, errorState, refresh } = useCandidateResource((page) => listCandidateInterviews({ params: {
    page,
    application_id: route.query.application_id,
    interview_id: route.query.interview_id,
} }));
const { notice, issue, saving, mutate } = useMutation();
watch(() => route.query, () => refresh());
const responsive = (entry) => InterviewStatusUpcoming.includes(entry.status) && new Date(entry.starts_at) > new Date();

function decline(interview) {
    runConfirmed(() => ({
        title: uiText('interviews.ui.decline'), confirmLabel: uiText('interviews.ui.decline'), confirmIcon: 'reject',
        description: [interview.company?.name, interview.title || interview.job?.title, moment(interview.starts_at)].filter(Boolean).join(' · '),
    }), () => respond(interview, InterviewResponse.Declined));
}

async function respond(interview, status) {
    const rescheduling = status === InterviewResponse.RescheduleRequested;
    if (rescheduling && !proposal.value) return;
    const done = await mutate(async () => {
        const proposed = rescheduling ? { proposed_at: proposal.value } : {};
        const response = await answerInterview(interview.id, { status, ...proposed });
        Object.assign(interview, response.data);
    }, uiText('interviews.feedback.responseSent'));
    if (done) proposing.value = null;
    return done || issue.value;
}

const { text: uiText } = useLanguageStore();
</script>

<template>
    <PageHeader :title="uiText('common.ui.interview-calendar')" :description="uiText('interviews.calendar.intro')">
        <template v-if="route.query.application_id || route.query.interview_id" #actions>
            <UiButton icon="interview" variant="secondary" :to="{ name: 'candidate.interviews' }" :class="button">{{ uiText('interviews.ui.all-interviews') }}</UiButton>
        </template>
    </PageHeader>
    <UiText inherit v-if="issue && !confirmation.open" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</UiText>
    <UiText inherit v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</UiText>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" :title="uiText('interviews.calendar.pageEmpty')" :message="uiText('interviews.calendar.emptyHint')" />
    <UiRecordList v-else class="space-y-3" ordered id-prefix="interview-" :items="data"
        :item-class="`${card} target:ring-2 target:ring-primary`" v-slot="{ item: entry }">
        <CandidateInterviewSummary :entry="entry" />
        <UiRegion layout="actions" v-if="responsive(entry)" class="mt-4">
            <UiButton v-if="entry.status !== InterviewStatus.Accepted" type="button" :class="primary" :disabled="saving" @click="respond(entry, InterviewResponse.Accepted)"><UiIcon name="confirm" size="inline" /> {{ uiText('offers.confirm') }}</UiButton>
            <UiButton variant="secondary" type="button" :class="button" :disabled="saving" aria-haspopup="dialog" @click="decline(entry)"><UiIcon name="reject" size="inline" /> {{ uiText('interviews.ui.decline') }}</UiButton>
            <UiButton variant="secondary" type="button" :class="button" @click="proposing = entry.id; date = ''"><UiIcon name="calendar" size="inline" /> {{ uiText('interviews.ui.propose-another-time') }}</UiButton>
        </UiRegion>
        <UiForm validation-route="audience.candidate.interviews.respond" v-if="proposing === entry.id" :validation-issues="proposalIssues"
            class="mt-3 flex flex-wrap items-end gap-2" @submit="respond(entry, InterviewResponse.RescheduleRequested)">
            <FormField name="proposed_at" icon="time" :label="language.text('interviews.proposedDateTime')" required>
              <FormInput v-model="date" type="datetime-local" :min="nextInterviewMinute(zone)" :class="input" />
            </FormField>
            <UiButton type="submit" :class="primary" :disabled="saving"><UiIcon name="send" size="inline" /> {{ uiText('interviews.ui.send-proposal') }}</UiButton>
            <UiButton variant="secondary" type="button" :class="button" @click="proposing = null"><UiIcon name="close" size="inline" /> {{ uiText('editor.cancel') }}</UiButton>
        </UiForm>
        <RecruitmentDocuments v-if="![InterviewStatus.Cancelled, InterviewStatus.Declined].includes(entry.status)"
            subject="interview" :owner="entry.id" class="mt-3" />
    </UiRecordList>
    <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" size="md" compact @update:page="refresh" />
    <UiConfirmDialog v-bind="confirmation" />
</template>
