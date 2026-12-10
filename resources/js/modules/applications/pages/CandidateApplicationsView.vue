<script setup>
import { ApplicationStatus } from '@/generated/enums';
import { nextTick, ref } from 'vue';
import { listCandidateApplications, loadCandidateApplication, withdrawApplication } from '@/modules/applications/api';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { useLanguageStore } from '@/stores/language';
import CandidateOfferPanel from '@/components/applications/CandidateOfferPanel.vue';
import CandidateApplicationDetails from '@/components/applications/CandidateApplicationDetails.vue';
import { button, card, link, moment, statusLabel, useCandidateResource, useMutation } from '@/composables/candidateWorkspace';

const { text: t } = useLanguageStore();
const { data, meta, busy, error, refresh } = useCandidateResource((page) => listCandidateApplications({ params: { page } }));
const { saving, issue, notice, mutate } = useMutation();
const confirming = ref(null);
const openDetails = ref(new Set());
const openOffers = ref(null);

function toggleDetails(id, event) {
    if (event.currentTarget.open) openDetails.value.add(id);
    else openDetails.value.delete(id);
}

function loadPage(page) {
    openDetails.value.clear();
    openOffers.value = null;
    return refresh(page);
}

function displayStatus(application) {
    return application.status === ApplicationStatus.OfferAccepted ? application.status : (application.public_status ?? application.status);
}

function confirmWithdrawal(application) {
    issue.value = '';
    confirming.value = application;
}

async function offerResponse(application) {
    await mutate(async () => {
        const response = await loadCandidateApplication(application.id);
        Object.assign(application, response.data);
    });
}

async function withdraw() {
    const application = confirming.value;
    if (!application) return;
    const done = await mutate(async () => {
        const response = await withdrawApplication(application.id, {});
        Object.assign(application, response.data);
    }, t('applications.history.withdrawn'));
    if (done) {
        confirming.value = null;
        await nextTick();
        document.getElementById(`application-${application.id}-heading`)?.focus();
    }
}
</script>

<template>
    <PageHeader :title="t('navigation.candidate.applications')" :description="t('applications.history.intro')">
        <template #actions><RouterLink to="/candidate/jobs" :class="button">{{ t('navigation.candidate.jobs') }}</RouterLink></template>
    </PageHeader>
    <p v-if="issue && !confirming" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</p>
    <p v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</p>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" :action-label="t('jobs.search.retry')" @action="loadPage()" />
    <StateBlock v-else-if="!data?.length" :title="t('applications.ui.no-applications-yet')" :message="t('applications.history.emptyHint')" />
    <ul v-else class="space-y-3">
        <li v-for="application in data" :key="application.id" :class="card" data-test="candidate-application">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 wrap-anywhere">
                    <h2 :id="`application-${application.id}-heading`" class="font-semibold text-strong" tabindex="-1">
                        <RouterLink v-if="application.job && application.job_available !== false" :to="{ name: 'job-details', params: { slug: application.job.slug } }" :class="link">
                            {{ application.job.title }}
                        </RouterLink>
                        <template v-else>{{ application.job?.title ?? t('common.ui.vacancy-unavailable') }}</template>
                    </h2>
                    <p v-if="application.job?.company?.name" class="mt-1 text-sm text-secondary">{{ application.job.company.name }}</p>
                </div>
                <UiStatusBadge :status="displayStatus(application)" :label="statusLabel(displayStatus(application))" />
            </div>

            <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-sm text-secondary">
                <div v-if="application.created_at">
                    <dt class="font-medium text-strong">{{ t('applications.history.submittedAt') }}</dt>
                    <dd><time :datetime="application.created_at">{{ moment(application.created_at) }}</time></dd>
                </div>
                <div v-if="application.updated_at">
                    <dt class="font-medium text-strong">{{ t('applications.history.updatedAt') }}</dt>
                    <dd><time :datetime="application.updated_at">{{ moment(application.updated_at) }}</time></dd>
                </div>
            </dl>

            <details class="mt-4 rounded-md bg-canvas p-3 text-sm" @toggle="toggleDetails(application.id, $event)">
                <summary class="cursor-pointer font-medium text-strong">{{ t('common.ui.application-details') }}</summary>
                <CandidateApplicationDetails v-if="openDetails.has(application.id)" :application="application" />
            </details>
            <div class="mt-3 flex flex-wrap gap-2">
                <UiButton variant="secondary" :aria-expanded="openOffers === application.id" :aria-controls="`offers-${application.id}`"
                    @click="openOffers = openOffers === application.id ? null : application.id">
                    {{ t('offers.heading') }}
                </UiButton>
                <UiButton v-if="application.can_withdraw" variant="secondary" :disabled="saving" @click="confirmWithdrawal(application)">
                    {{ t('applications.ui.withdraw-application') }}
                </UiButton>
            </div>
            <div :id="`offers-${application.id}`">
                <CandidateOfferPanel v-if="openOffers === application.id" :key="application.status === ApplicationStatus.Withdrawn ? ApplicationStatus.Withdrawn : application.id"
                    :application-id="application.id" @responded="offerResponse(application)" />
            </div>
        </li>
    </ul>
    <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" size="md" compact @update:page="loadPage" />
    <UiConfirmDialog :open="!!confirming" :title="t('applications.ui.withdraw-application')"
        :description="t('applications.ui.withdraw-this-application')" :confirm-label="t('applications.ui.confirm-withdrawal')"
        :cancel-label="t('editor.cancel')" :loading="saving && !!confirming" :close-on-confirm="false"
        @confirm="withdraw" @cancel="confirming = null">
        <p v-if="issue" role="alert" class="text-sm text-danger">{{ issue }}</p>
    </UiConfirmDialog>
</template>
