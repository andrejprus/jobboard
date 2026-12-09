<script setup>
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useLanguageStore } from '@/stores/language';
import CandidatePagination from '../components/CandidatePagination.vue';
import candidateApi from '../api';
import { button, card, input, link, moment, primary, statusLabel, useCandidateResource, useMutation } from '../career';

const route = useRoute();
const language = useLanguageStore();
const proposing = ref(null);
const date = ref('');
const { data, meta, busy, error, refresh } = useCandidateResource((page) => candidateApi.get('/interviews', { params: {
    page,
    application_id: route.query.application_id,
    interview_id: route.query.interview_id,
} }));
const { notice, issue, saving, mutate } = useMutation();
watch(() => route.query, () => refresh());
const responsive = (entry) => ['invited', 'accepted', 'reschedule_requested'].includes(entry.status) && new Date(entry.starts_at) > new Date();
const video = (entry) => entry.format === 'remote' && /^https?:\/\//i.test(entry.location || '');

async function respond(interview, status) {
    const done = await mutate(async () => {
        const proposed = status === 'reschedule_requested' ? { proposed_at: new Date(date.value).toISOString() } : {};
        const response = await candidateApi.patch(`/interviews/${interview.id}`, { status, ...proposed });
        Object.assign(interview, response.data);
    }, 'Response sent.');
    if (done) proposing.value = null;
}
</script>

<template>
    <PageHeader title="Interview calendar" description="Review upcoming appointments and respond to invitations.">
        <template v-if="route.query.application_id || route.query.interview_id" #actions>
            <RouterLink to="/candidate/interviews" :class="button">All interviews</RouterLink>
        </template>
    </PageHeader>
    <p v-if="issue" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</p>
    <p v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</p>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" title="No interviews on this page" message="Interview invitations from companies will appear here." />
    <ol v-else class="space-y-3">
        <li v-for="entry in data" :id="`interview-${entry.id}`" :key="entry.id" :class="card" class="target:ring-2 target:ring-primary-600">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-strong">{{ entry.job.title }}</h2>
                    <p class="mt-1 text-sm text-secondary">{{ entry.company.name }}</p>
                </div>
                <span class="rounded-full bg-info-surface px-3 py-1 text-sm font-medium text-info">{{ statusLabel(entry.status) }}</span>
            </div>
            <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                <div><dt class="font-medium">{{ language.text('interviews.start') }}</dt><dd><time :datetime="entry.starts_at">{{ moment(entry.starts_at) }}</time></dd></div>
                <div><dt class="font-medium">{{ language.text('interviews.end') }}</dt><dd><time :datetime="entry.ends_at">{{ moment(entry.ends_at) }}</time></dd></div>
                <div><dt class="font-medium">Format</dt><dd>{{ entry.format }}</dd></div>
                <div v-if="entry.contact"><dt class="font-medium">Contact</dt><dd>{{ entry.contact }}</dd></div>
                <div v-if="entry.location">
                    <dt class="font-medium">{{ video(entry) ? 'Video conference' : 'Location' }}</dt>
                    <dd><a v-if="video(entry)" :href="entry.location" :class="link" target="_blank" rel="noopener noreferrer">Open meeting link</a><template v-else>{{ entry.location }}</template></dd>
                </div>
                <div v-if="entry.instructions"><dt class="font-medium">Preparation</dt><dd class="whitespace-pre-wrap">{{ entry.instructions }}</dd></div>
                <div v-if="entry.proposed_at"><dt class="font-medium">{{ language.text('interviews.proposedTime') }}</dt><dd><time :datetime="entry.proposed_at">{{ moment(entry.proposed_at) }}</time></dd></div>
            </dl>
            <div v-if="responsive(entry)" class="mt-4 flex flex-wrap gap-2">
                <button v-if="entry.status !== 'accepted'" type="button" :class="primary" :disabled="saving" @click="respond(entry, 'accepted')">Confirm</button>
                <button type="button" :class="button" :disabled="saving" @click="respond(entry, 'declined')">Decline</button>
                <button type="button" :class="button" @click="proposing = entry.id; date = ''">Propose another time</button>
            </div>
            <form v-if="proposing === entry.id" class="mt-3 flex flex-wrap items-end gap-2" @submit.prevent="respond(entry, 'reschedule_requested')">
                <label class="text-sm font-medium">{{ language.text('interviews.proposedDateTime') }}
                    <input v-model="date" type="datetime-local" :class="input" required>
                </label>
                <button :class="primary" :disabled="saving">Send proposal</button>
                <button type="button" :class="button" @click="proposing = null">Cancel</button>
            </form>
        </li>
    </ol>
    <CandidatePagination :meta="meta" :busy="busy" @page="refresh" />
</template>
