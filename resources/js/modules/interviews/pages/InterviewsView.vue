<script setup>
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
            <RouterLink to="/candidate/interviews" :class="button">{{ uiText('interviews.ui.all-interviews') }}</RouterLink>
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
                    <h2 class="font-semibold text-strong">{{ entry.title ?? entry.job?.title }}</h2>
                    <p v-if="entry.company?.name" class="text-sm text-secondary">{{ entry.company.name }}</p>
                    <p v-if="entry.job?.title && entry.job.title !== entry.title" class="text-sm text-secondary">{{ entry.job.title }}</p>
                </div>
                <span class="rounded-sm bg-info-surface px-3 py-1 text-sm font-medium text-info">{{ uiText(interviewStatusKey(entry.status)) }}</span>
            </div>
            <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                <div><dt class="font-medium">{{ language.text('interviews.start') }}</dt><dd><time :datetime="entry.starts_at">{{ moment(entry.starts_at) }}</time></dd></div>
                <div><dt class="font-medium">{{ language.text('interviews.end') }}</dt><dd><time :datetime="entry.ends_at">{{ moment(entry.ends_at) }}</time></dd></div>
                <div><dt class="font-medium">{{ uiText('common.ui.format') }}</dt><dd>{{ uiText(interviewTypeKey(entry.interview_type, entry.format)) }}</dd></div>
                <div v-if="entry.contact"><dt class="font-medium">{{ uiText('interviews.ui.contact') }}</dt><dd>{{ entry.contact }}</dd></div>
                <div v-if="entry.location">
                    <dt class="font-medium">{{ video(entry) ? uiText('interviews.ui.video-conference') : uiText('common.ui.location') }}</dt>
                    <dd><a v-if="video(entry)" :href="entry.location" :class="link" target="_blank" rel="noopener noreferrer">{{ uiText('interviews.ui.open-meeting-link') }}</a><template v-else>{{ entry.location }}</template></dd>
                </div>
                <div v-if="entry.instructions" class="sm:col-span-2">
                    <dt class="font-medium">{{ uiText('interviews.ui.preparation') }}</dt>
                    <dd><RichTextContent :value="entry.instructions_document ?? entry.instructions" /></dd>
                </div>
                <div v-if="entry.description" class="sm:col-span-2">
                    <dt class="font-medium">{{ uiText('candidate.profile.description') }}</dt><dd class="whitespace-pre-line wrap-anywhere">{{ entry.description }}</dd>
                </div>
                <div v-if="entry.candidate_message" class="sm:col-span-2">
                    <dt class="font-medium">{{ uiText('interviews.form.candidateMessage') }}</dt><dd class="whitespace-pre-line wrap-anywhere">{{ entry.candidate_message }}</dd>
                </div>
                <div v-if="entry.proposed_at"><dt class="font-medium">{{ language.text('interviews.proposedTime') }}</dt><dd><time :datetime="entry.proposed_at">{{ moment(entry.proposed_at) }}</time></dd></div>
            </dl>
            <div v-if="responsive(entry)" class="mt-4 flex flex-wrap gap-2">
                <button v-if="entry.status !== InterviewStatus.Accepted" type="button" :class="primary" :disabled="saving" @click="respond(entry, InterviewResponse.Accepted)">{{ uiText('offers.confirm') }}</button>
                <button type="button" :class="button" :disabled="saving" @click="respond(entry, InterviewResponse.Declined)">{{ uiText('interviews.ui.decline') }}</button>
                <button type="button" :class="button" @click="proposing = entry.id; date = ''">{{ uiText('interviews.ui.propose-another-time') }}</button>
            </div>
            <form v-if="proposing === entry.id" class="mt-3 flex flex-wrap items-end gap-2" @submit.prevent="respond(entry, InterviewResponse.RescheduleRequested)">
                <FormField :label="language.text('interviews.proposedDateTime')" required>
                  <FormInput v-model="date" type="datetime-local" :class="input" />
                </FormField>
                <button :class="primary" :disabled="saving">{{ uiText('interviews.ui.send-proposal') }}</button>
                <button type="button" :class="button" @click="proposing = null">{{ uiText('editor.cancel') }}</button>
            </form>
        </li>
    </ol>
    <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" size="md" compact @update:page="refresh" />
</template>
