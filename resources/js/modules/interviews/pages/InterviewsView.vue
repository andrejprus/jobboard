<script setup>
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { FormField, FormInput } from '@/components/forms';
import { InterviewFormat, InterviewResponse, InterviewStatus, InterviewStatusUpcoming } from '@/generated/enums';
import { answerInterview, listCandidateInterviews } from '@/modules/interviews/api';
import { interviewStatusKey, interviewTypeKey } from '@/modules/interviews/labels';
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { button, card, input, link, moment, primary, useCandidateResource, useMutation } from '../../../composables/candidateWorkspace';

const route = useRoute();
const language = useLanguageStore();
const proposing = ref(null);
const date = ref('');
const { data, meta, busy, error, errorState, refresh } = useCandidateResource((page) => listCandidateInterviews({ params: {
    page,
    application_id: route.query.application_id,
    interview_id: route.query.interview_id,
} }));
const { notice, issue, saving, mutate } = useMutation();
watch(() => route.query, () => refresh());
const responsive = (entry) => InterviewStatusUpcoming.includes(entry.status) && new Date(entry.starts_at) > new Date();
const video = (entry) => entry.format === InterviewFormat.Remote && /^https?:\/\//i.test(entry.location || '');

async function respond(interview, status) {
    const done = await mutate(async () => {
        const proposed = status === InterviewResponse.RescheduleRequested ? { proposed_at: new Date(date.value).toISOString() } : {};
        const response = await answerInterview(interview.id, { status, ...proposed });
        Object.assign(interview, response.data);
    }, uiText('interviews.feedback.responseSent'));
    if (done) proposing.value = null;
}

const { text: uiText } = useLanguageStore();
</script>

<template>
    <PageHeader :title="uiText('common.ui.interview-calendar')" :description="uiText('interviews.calendar.intro')">
        <template v-if="route.query.application_id || route.query.interview_id" #actions>
            <UiButton icon="interview" variant="secondary" :to="{ name: 'candidate.interviews' }" :class="button">{{ uiText('interviews.ui.all-interviews') }}</UiButton>
        </template>
    </PageHeader>
    <p v-if="issue" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</p>
    <p v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</p>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" :title="uiText('interviews.calendar.pageEmpty')" :message="uiText('interviews.calendar.emptyHint')" />
    <ol v-else class="space-y-3">
        <li v-for="entry in data" :id="`interview-${entry.id}`" :key="entry.id" :class="card" class="target:ring-2 target:ring-primary">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 space-y-1">
                    <UiHeading as="h2" class="font-semibold text-strong">{{ entry.title ?? entry.job?.title }}</UiHeading>
                    <p v-if="entry.company?.name" class="text-sm text-secondary">{{ entry.company.name }}</p>
                    <p v-if="entry.job?.title && entry.job.title !== entry.title" class="text-sm text-secondary">{{ entry.job.title }}</p>
                </div>
                <span class="rounded-sm bg-info-surface px-3 py-1 text-sm font-medium text-info">{{ uiText(interviewStatusKey(entry.status)) }}</span>
            </div>
            <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                <UiDescriptionItem icon="calendar" :label="language.text('interviews.start')" term-class="font-medium">
                    <time :datetime="entry.starts_at">{{ moment(entry.starts_at) }}</time>
                </UiDescriptionItem>
                <UiDescriptionItem icon="calendar" :label="language.text('interviews.end')" term-class="font-medium">
                    <time :datetime="entry.ends_at">{{ moment(entry.ends_at) }}</time>
                </UiDescriptionItem>
                <UiDescriptionItem icon="category" :label="uiText('common.ui.format')" term-class="font-medium">
                    {{ uiText(interviewTypeKey(entry.interview_type, entry.format)) }}
                </UiDescriptionItem>
                <UiDescriptionItem v-if="entry.contact" icon="messages" :label="uiText('interviews.ui.contact')" term-class="font-medium">
                    {{ entry.contact }}
                </UiDescriptionItem>
                <UiDescriptionItem v-if="entry.location" icon="remote" :label="video(entry) ? uiText('interviews.ui.video-conference') : uiText('common.ui.location')" term-class="font-medium">
                    <UiLink v-if="video(entry)" :href="entry.location" purpose="reference" :class="link" target="_blank" rel="noopener noreferrer">{{ uiText('interviews.ui.open-meeting-link') }}</UiLink><template v-else>{{ entry.location }}</template>
                </UiDescriptionItem>
                <UiDescriptionItem v-if="entry.instructions" class="sm:col-span-2" icon="document" :label="uiText('interviews.ui.preparation')" term-class="font-medium">
                    <RichTextContent :value="entry.instructions_document ?? entry.instructions" />
                </UiDescriptionItem>
                <UiDescriptionItem v-if="entry.description" class="sm:col-span-2" icon="document" :label="uiText('candidate.profile.description')" term-class="font-medium" value-class="whitespace-pre-line wrap-anywhere">
                    {{ entry.description }}
                </UiDescriptionItem>
                <UiDescriptionItem v-if="entry.candidate_message" class="sm:col-span-2" icon="messages" :label="uiText('interviews.form.candidateMessage')" term-class="font-medium" value-class="whitespace-pre-line wrap-anywhere">
                    {{ entry.candidate_message }}
                </UiDescriptionItem>
                <UiDescriptionItem v-if="entry.proposed_at" icon="time" :label="language.text('interviews.proposedTime')" term-class="font-medium">
                    <time :datetime="entry.proposed_at">{{ moment(entry.proposed_at) }}</time>
                </UiDescriptionItem>
            </dl>
            <div v-if="responsive(entry)" class="mt-4 flex flex-wrap gap-2">
                <UiButton v-if="entry.status !== InterviewStatus.Accepted" type="button" :class="primary" :disabled="saving" @click="respond(entry, InterviewResponse.Accepted)"><UiIcon name="confirm" size="inline" /> {{ uiText('offers.confirm') }}</UiButton>
                <UiButton variant="secondary" type="button" :class="button" :disabled="saving" @click="respond(entry, InterviewResponse.Declined)"><UiIcon name="reject" size="inline" /> {{ uiText('interviews.ui.decline') }}</UiButton>
                <UiButton variant="secondary" type="button" :class="button" @click="proposing = entry.id; date = ''"><UiIcon name="calendar" size="inline" /> {{ uiText('interviews.ui.propose-another-time') }}</UiButton>
            </div>
            <UiForm validation-route="audience.candidate.interviews.respond" v-if="proposing === entry.id" class="mt-3 flex flex-wrap items-end gap-2" @submit="respond(entry, InterviewResponse.RescheduleRequested)">
                <FormField name="proposed_at" icon="time" :label="language.text('interviews.proposedDateTime')" required>
                  <FormInput v-model="date" type="datetime-local" :class="input" />
                </FormField>
                <UiButton type="submit" :class="primary" :disabled="saving"><UiIcon name="send" size="inline" /> {{ uiText('interviews.ui.send-proposal') }}</UiButton>
                <UiButton variant="secondary" type="button" :class="button" @click="proposing = null"><UiIcon name="close" size="inline" /> {{ uiText('editor.cancel') }}</UiButton>
            </UiForm>
            <RecruitmentDocuments v-if="![InterviewStatus.Cancelled, InterviewStatus.Declined].includes(entry.status)"
                subject="interview" :owner="entry.id" class="mt-3" />
        </li>
    </ol>
    <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" size="md" compact @update:page="refresh" />
</template>
