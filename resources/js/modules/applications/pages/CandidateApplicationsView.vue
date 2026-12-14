<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import { ApplicationStatus } from '@/generated/enums';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listCandidateApplications, loadCandidateApplication, withdrawApplication } from '@/modules/applications/api';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { useLanguageStore } from '@/stores/language';
import CandidateOfferPanel from '@/components/applications/CandidateOfferPanel.vue';
import CandidateApplicationDetails from '@/components/applications/CandidateApplicationDetails.vue';
import { button, card, useCandidateResource, useMutation } from '@/composables/candidateWorkspace';
import CandidateApplicationSummary from '../components/CandidateApplicationSummary.vue';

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
const filters = useTemplateRef('filters');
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
    <UiRegion layout="actions" ref="filters" role="group" :aria-label="t('applications.history.filters')" tabindex="-1" class="mb-4">
        <UiButton icon="category" v-for="option in groups" :key="option.key"
            :variant="group === option.key && !applicationId && !jobId ? 'primary' : 'secondary'"
            :aria-pressed="group === option.key && !applicationId && !jobId" @click="selectGroup(option.key)">
            {{ t(option.label) }}
        </UiButton>
    </UiRegion>
    <UiText inherit v-if="issue && !confirming" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</UiText>
    <UiText inherit v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</UiText>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="t('jobs.search.retry')" @action="loadPage()" />
    <StateBlock v-else-if="!data?.length" :title="t(isFiltered ? 'applications.history.noMatches' : 'applications.ui.no-applications-yet')"
        :message="isFiltered ? undefined : t('applications.history.emptyHint')" />
    <UiRecordList v-else class="space-y-3" :items="data"
        :item-class="card" item-test="candidate-application" v-slot="{ item: application }">
        <CandidateApplicationSummary :application="application" />

        <UiDisclosure class="mt-4 rounded-md bg-canvas p-3 text-sm" @toggle="toggleDetails(application.id, $event)" :summary="t('common.ui.application-details')" summary-class="cursor-pointer font-medium text-strong">
            <CandidateApplicationDetails v-if="openDetails.has(application.id)" :application="application" />
        </UiDisclosure>
        <UiRegion layout="actions" class="mt-3">
            <UiButton icon="view" variant="secondary" :aria-expanded="openOffers === application.id" :aria-controls="`offers-${application.id}`"
                @click="openOffers = openOffers === application.id ? null : application.id">
                {{ t('offers.heading') }}
            </UiButton>
            <UiButton icon="reject" aria-haspopup="dialog" v-if="application.can_withdraw" variant="secondary" :disabled="saving" @click="confirmWithdrawal(application)">
                {{ t('applications.ui.withdraw-application') }}
            </UiButton>
        </UiRegion>
        <UiRegion :id="`offers-${application.id}`">
            <CandidateOfferPanel v-if="openOffers === application.id" :key="application.status === ApplicationStatus.Withdrawn ? ApplicationStatus.Withdrawn : application.id"
                :job="application.job?.title" :company="application.job?.company?.name" :application-id="application.id" @responded="offerResponse(application)" />
        </UiRegion>
        <RecruitmentDocuments :key="application.status" class="mt-3" subject="application" :owner="application.id" />
    </UiRecordList>
    <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" size="md" compact @update:page="loadPage" />
    <UiConfirmDialog :open="!!confirming" :title="t('applications.ui.withdraw-application')"
        :description="[confirming?.job?.title, confirming?.job?.company?.name, t('confirmation.account.withdraw')].filter(Boolean).join(' · ')"
        confirm-icon="reject" :confirm-label="t('applications.ui.confirm-withdrawal')"
        :cancel-label="t('editor.cancel')" :loading="saving && !!confirming" :close-on-confirm="false"
        :error="issue" @confirm="withdraw" @cancel="confirming = null" />
</template>
