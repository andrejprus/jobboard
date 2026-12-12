<script setup>
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { ApplicationStatus } from '@/generated/enums';
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listCandidateApplications, loadCandidateApplication, withdrawApplication } from '@/modules/applications/api';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { useLanguageStore } from '@/stores/language';
import CandidateOfferPanel from '@/components/applications/CandidateOfferPanel.vue';
import CandidateApplicationDetails from '@/components/applications/CandidateApplicationDetails.vue';
import { button, candidateApplicationStatus, card, link, moment, statusLabel, useCandidateResource, useMutation } from '@/composables/candidateWorkspace';

const { text: t } = useLanguageStore();
const route = useRoute();
const router = useRouter();
const groups = [
    { key: '', label: 'candidate.ui.all-applications' },
    { key: 'active', label: 'candidate.dashboard.activeApplications' },
    { key: 'in_review', label: 'candidate.status.reviewed' },
];
const group = computed(() => groups.find(({ key }) => key === route.query.status_group)?.key ?? '');
const jobId = computed(() => queryId(route.query.job_id));
const applicationId = computed(() => queryId(route.query.application_id));
const { data, meta, busy, error, errorState, refresh } = useCandidateResource((page) => listCandidateApplications({
    params: {
        page,
        ...(group.value ? { status_group: group.value } : {}),
        ...(jobId.value ? { job_id: jobId.value } : {}),
        ...(applicationId.value ? { application_id: applicationId.value } : {}),
    },
}));
const { saving, issue, notice, mutate } = useMutation();
const confirming = ref(null);
const openDetails = ref(new Set());
const openOffers = ref(null);
const filters = ref(null);
const isFiltered = computed(() => Boolean(group.value || jobId.value || applicationId.value));

watch([group, jobId, applicationId], () => loadPage());

function queryId(value) {
    if (typeof value !== 'string' || !/^\d+$/.test(value)) return null;
    const id = Number(value);
    return Number.isSafeInteger(id) && id > 0 ? id : null;
}

function selectGroup(value) {
    return router.push({ name: 'candidate.applications', query: value ? { status_group: value } : {} });
}

function toggleDetails(id, event) {
    if (event.currentTarget.open) openDetails.value.add(id);
    else openDetails.value.delete(id);
}

function loadPage(page) {
    openDetails.value.clear();
    openOffers.value = null;
    return refresh(page);
}

function refreshGroup() {
    const page = meta.value.current_page ?? 1;
    return loadPage(data.value?.length === 1 ? Math.max(1, page - 1) : page);
}

function confirmWithdrawal(application) {
    issue.value = '';
    confirming.value = application;
}

async function offerResponse(application) {
    await mutate(async () => {
        const response = await loadCandidateApplication(application.id);
        Object.assign(application, response.data);
        if (group.value) await refreshGroup();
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
        if (group.value) await refreshGroup();
        await nextTick();
        (document.getElementById(`application-${application.id}-heading`) ?? filters.value)?.focus();
    }
}
</script>

<template>
    <PageHeader :title="t('navigation.candidate.applications')" :description="t('applications.history.intro')">
        <template #actions><UiButton icon="jobs" variant="secondary" :to="{ name: 'candidate.jobs' }" :class="button">{{ t('navigation.candidate.jobs') }}</UiButton></template>
    </PageHeader>
    <div ref="filters" role="group" :aria-label="t('applications.history.filters')" tabindex="-1" class="mb-4 flex flex-wrap gap-2">
        <UiButton icon="category" v-for="option in groups" :key="option.key"
            :variant="group === option.key && !applicationId && !jobId ? 'primary' : 'secondary'"
            :aria-pressed="group === option.key && !applicationId && !jobId" @click="selectGroup(option.key)">
            {{ t(option.label) }}
        </UiButton>
    </div>
    <p v-if="issue && !confirming" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</p>
    <p v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</p>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="t('jobs.search.retry')" @action="loadPage()" />
    <StateBlock v-else-if="!data?.length" :title="t(isFiltered ? 'applications.history.noMatches' : 'applications.ui.no-applications-yet')"
        :message="isFiltered ? undefined : t('applications.history.emptyHint')" />
    <ul v-else class="space-y-3">
        <li v-for="application in data" :key="application.id" :class="card" data-test="candidate-application">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 wrap-anywhere">
                    <UiHeading as="h2" :id="`application-${application.id}-heading`" class="font-semibold text-strong" tabindex="-1">
                        <UiLink v-if="application.job && application.job_available !== false" :to="{ name: 'job-details', params: { slug: application.job.slug } }" purpose="record" :class="link">
                            {{ application.job.title }}
                        </UiLink>
                        <template v-else>{{ application.job?.title ?? t('common.ui.vacancy-unavailable') }}</template>
                    </UiHeading>
                    <p v-if="application.job?.company?.name" class="mt-1 text-sm text-secondary">{{ application.job.company.name }}</p>
                </div>
                <UiStatusBadge :status="candidateApplicationStatus(application)" :label="statusLabel(candidateApplicationStatus(application))" />
            </div>

            <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-sm text-secondary">
                <UiDescriptionItem v-if="application.created_at" icon="calendar" :label="t('applications.history.submittedAt')" term-class="font-medium text-strong">
                    <time :datetime="application.created_at">{{ moment(application.created_at) }}</time>
                </UiDescriptionItem>
                <UiDescriptionItem v-if="application.updated_at" icon="calendar" :label="t('applications.history.updatedAt')" term-class="font-medium text-strong">
                    <time :datetime="application.updated_at">{{ moment(application.updated_at) }}</time>
                </UiDescriptionItem>
            </dl>

            <details class="mt-4 rounded-md bg-canvas p-3 text-sm" @toggle="toggleDetails(application.id, $event)">
                <summary class="cursor-pointer font-medium text-strong">{{ t('common.ui.application-details') }}</summary>
                <CandidateApplicationDetails v-if="openDetails.has(application.id)" :application="application" />
            </details>
            <div class="mt-3 flex flex-wrap gap-2">
                <UiButton icon="view" variant="secondary" :aria-expanded="openOffers === application.id" :aria-controls="`offers-${application.id}`"
                    @click="openOffers = openOffers === application.id ? null : application.id">
                    {{ t('offers.heading') }}
                </UiButton>
                <UiButton icon="reject" v-if="application.can_withdraw" variant="secondary" :disabled="saving" @click="confirmWithdrawal(application)">
                    {{ t('applications.ui.withdraw-application') }}
                </UiButton>
            </div>
            <div :id="`offers-${application.id}`">
                <CandidateOfferPanel v-if="openOffers === application.id" :key="application.status === ApplicationStatus.Withdrawn ? ApplicationStatus.Withdrawn : application.id"
                    :application-id="application.id" @responded="offerResponse(application)" />
            </div>
            <RecruitmentDocuments :key="application.status" class="mt-3" subject="application" :owner="application.id" />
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
