<script setup>
import { formatScreeningAnswer } from '@/modules/applications/screening';
import { ref } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useLanguageStore } from '@/stores/language';
import CandidateOfferPanel from '../components/CandidateOfferPanel.vue';
import CandidatePagination from '../components/CandidatePagination.vue';
import candidateApi from '../api';
import { button, card, day, link, primary, statusLabel, useCandidateResource, useMutation } from '../career';

const { data, meta, busy, error, refresh } = useCandidateResource((page) => candidateApi.get('/applications', { params: { page } }));
const { saving, issue, notice, mutate } = useMutation();
const confirming = ref(null);
const openOffers = ref(null);
const language = useLanguageStore();
const applicationStatus = (status) => language.text(`offers.applicationStatus.${status}`, statusLabel(status));

function offerResponse(application, offer) {
    application.status = offer.status === 'accepted' ? 'offer_accepted' : 'reviewed';
    application.can_withdraw = offer.status !== 'accepted';
    application.history.push({ status: application.status, created_at: offer.responded_at });
}

async function withdraw(application) {
    const done = await mutate(async () => {
        const response = await candidateApi.patch(`/applications/${application.id}/withdraw`, {});
        Object.assign(application, response.data);
    }, 'Application withdrawn.');
    if (done) confirming.value = null;
}
</script>

<template>
    <PageHeader title="My applications" description="Review where each application stands and what you sent.">
        <template #actions><RouterLink to="/candidate/jobs" :class="button">Find jobs</RouterLink></template>
    </PageHeader>
    <p v-if="issue" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</p>
    <p v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</p>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" title="No applications yet" message="Apply from a listing to start tracking your progress." />
    <ul v-else class="space-y-3">
        <li v-for="application in data" :key="application.id" :class="card">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-strong">
                        <RouterLink v-if="application.job" :to="{ name: 'job-details', params: { slug: application.job.slug } }" :class="link">{{ application.job.title }}</RouterLink>
                        <template v-else>Vacancy unavailable</template>
                    </h2>
                    <p class="mt-1 text-sm text-secondary">{{ application.job?.company?.name }} · {{ day(application.created_at) }}</p>
                </div>
                <span class="rounded-full bg-info-surface px-3 py-1 text-sm font-medium text-info">{{ applicationStatus(application.status) }}</span>
            </div>
            <details class="mt-4 rounded-md bg-canvas p-3 text-sm">
                <summary class="cursor-pointer font-medium text-strong">Application details</summary>
                <div class="mt-3 space-y-3">
                    <a v-if="application.resume" :href="application.resume.download_url" :class="link">Download {{ application.resume.name || 'submitted resume' }}<template v-if="application.resume.version"> (version {{ application.resume.version }})</template></a>
                    <div v-if="application.cover_letter"><h3 class="font-semibold">Cover letter</h3><p class="whitespace-pre-wrap">{{ application.cover_letter }}</p></div>
                    <div v-if="application.answers?.length">
                        <h3 class="font-semibold">Screening questions</h3>
                        <dl class="mt-1 grid gap-2">
                            <div v-for="answer in application.answers" :key="answer.id">
                                <dt class="font-medium">{{ answer.question }}</dt>
                                <dd class="whitespace-pre-wrap text-secondary">{{ formatScreeningAnswer(answer.answer) }}</dd>
                            </div>
                        </dl>
                    </div>
                    <div>
                        <h3 class="font-semibold">Status history</h3>
                        <ol class="mt-1 space-y-1">
                            <li v-for="(event, index) in application.history" :key="index">{{ applicationStatus(event.status) }} · {{ day(event.created_at) }}</li>
                        </ol>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <RouterLink :to="{ path: '/candidate/interviews', query: { application_id: application.id } }" :class="link">Interviews for this application</RouterLink>
                        <RouterLink v-for="conversation in application.conversations" :key="conversation.id"
                            :to="{ path: '/candidate/messages', query: { id: conversation.id } }" :class="link">
                            {{ conversation.contact ? `Messages with ${conversation.contact}` : 'Messages' }}
                        </RouterLink>
                    </div>
                </div>
            </details>
            <div class="mt-3">
                <UiButton variant="secondary" :aria-expanded="openOffers === application.id" :aria-controls="`offers-${application.id}`"
                    @click="openOffers = openOffers === application.id ? null : application.id">
                    {{ language.text('offers.heading') }}
                </UiButton>
                <div :id="`offers-${application.id}`">
                    <CandidateOfferPanel v-if="openOffers === application.id" :application-id="application.id" @responded="offerResponse(application, $event)" />
                </div>
            </div>
            <div v-if="application.can_withdraw" class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                <template v-if="confirming === application.id">
                    Withdraw this application?
                    <button type="button" :class="primary" :disabled="saving" @click="withdraw(application)">Confirm withdrawal</button>
                    <button type="button" :class="button" @click="confirming = null">Cancel</button>
                </template>
                <button v-else type="button" :class="button" @click="confirming = application.id">Withdraw application</button>
            </div>
        </li>
    </ul>
    <CandidatePagination :meta="meta" :busy="busy" @page="refresh" />
</template>
