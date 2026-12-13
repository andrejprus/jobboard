<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import { pagePath } from '../../../router/pagePath.ts';
import UiHeading from '@/components/ui/UiHeading.vue';
import { loadCandidateDashboard } from '@/modules/candidate/api';
import { computed } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiStatCard from '@/components/charts/UiStatCard.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import JobList from '@/components/jobs/JobList.vue';
import { useJobCardStates } from '@/modules/jobs/composables/useJobCardStates';
import CandidateActivityMetrics from '@/components/dashboard/CandidateActivityMetrics.vue';
import CandidateRecentApplications from '@/components/dashboard/CandidateRecentApplications.vue';
import CandidateSavedSearches from '@/components/dashboard/CandidateSavedSearches.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { card, day, link, moment, primary, useCandidateResource } from '@/composables/candidateWorkspace';
import CandidateCompletionCard from '../components/CandidateCompletionCard.vue';
import CandidateResumeGuidance from '../components/CandidateResumeGuidance.vue';
import CandidateDashboardFeed from '@/components/dashboard/CandidateDashboardFeed.vue';

const auth = useAuthStore();
const { text: t } = useLanguageStore();
const { data, busy, error, errorState, refresh } = useCandidateResource(() => loadCandidateDashboard());
const metrics = [
    { key: 'interviews', icon: 'interview', label: 'candidate.dashboard.upcomingInterviews', to: pagePath('candidate.interviews') },
    { key: 'open_offers', icon: 'send', label: 'candidate.dashboard.openOffers', to: pagePath('candidate.offers') },
    { key: 'unread_messages', icon: 'messages', label: 'candidate.dashboard.unreadMessages', to: pagePath('candidate.messages') },
    { key: 'active_applications', icon: 'documents', label: 'candidate.dashboard.activeApplications', to: { name: 'candidate.applications', query: { status_group: 'active' } } },
    { key: 'in_review', icon: 'view', label: 'candidate.status.reviewed', to: { name: 'candidate.applications', query: { status_group: 'in_review' } } },
    { key: 'unread_notifications', icon: 'notifications', label: 'candidate.dashboard.unreadNotifications', to: { name: 'candidate.notifications', query: { unread: '1' } } },
    { key: 'favorites', icon: 'favorites', label: 'navigation.candidate.favorites', to: pagePath('candidate.favorites') },
];
const activeMetrics = computed(() => metrics.filter(({ key }) => data.value?.stats[key] > 0));

const lists = computed(() => [
    { title: 'candidate.dashboard.recommendedJobs', action: 'candidate.ui.view-recommendations', items: data.value?.recommendations, to: pagePath('candidate.recommendations'), show: data.value?.recommendations_enabled },
    { title: 'candidate.dashboard.savedSearchMatches', action: 'candidate.dashboard.viewSavedSearchMatches', items: data.value?.saved_matches, to: { name: 'candidate.saved-matches' }, show: true },
    { title: 'navigation.candidate.favorites', action: 'candidate.dashboard.viewFavorites', items: data.value?.favorites, to: pagePath('candidate.favorites'), show: true },
].filter((list) => list.show));
const invitedJobs = computed(() => (data.value?.application_invitations ?? []).map((invitation) => invitation.vacancy ?? ({
    id: invitation.id, slug: invitation.slug, title: invitation.title, company: { name: invitation.company },
})));
const dashboardJobs = computed(() => [...invitedJobs.value, ...lists.value.flatMap((list) => list.items ?? [])]);
const cardStates = useJobCardStates(() => [...new Set(dashboardJobs.value.map((job) => job.id))]);
const firstList = computed(() => lists.value.find((list) => list.items?.length)?.title);

function updateFavorites(id, saved) {
    const dashboard = data.value;
    const job = dashboardJobs.value.find((item) => item.id === id);
    if (!dashboard || !job) return;
    const rest = dashboard.favorites.filter((item) => item.id !== id);
    data.value = {
        ...dashboard,
        favorites: saved ? [{ ...job, is_favorite: true }, ...rest].slice(0, 4) : rest,
        stats: { ...dashboard.stats, favorites: Math.max(0, dashboard.stats.favorites + (saved ? 1 : -1)) },
    };
}
</script>

<template>
    <PageHeader :title="auth.user?.name ? t('dashboard.candidate.welcome', undefined, { name: auth.user.name }) : t('navigation.workspace.candidate')"
      :description="t('dashboard.candidate.description')">
        <template #actions><UiButton icon="jobs" :to="{ name: 'candidate.jobs' }" :class="primary">{{ t('navigation.candidate.jobs') }}</UiButton></template>
    </PageHeader>

    <StateBlock v-if="busy" state="loading" layout="dashboard" />
    <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="t('jobs.search.retry')" @action="refresh()" />
    <template v-else-if="data">
        <UiRegion as="section" class="grid gap-4" :class="{ 'lg:layout-candidate-dashboard': activeMetrics.length }">
            <CandidateCompletionCard :completion="data.completion" />
            <UiRegion v-if="activeMetrics.length" class="grid gap-3" :class="{ 'grid-cols-2 md:grid-cols-3': activeMetrics.length > 1 }" data-test="candidate-active-metrics">
                <UiLink v-for="metric in activeMetrics" :key="metric.key" :to="metric.to" purpose="record" variant="plain" class="rounded-xl">
                    <UiStatCard :label="t(metric.label)" :value="data.stats[metric.key]" :icon="metric.icon" class="h-full" />
                </UiLink>
            </UiRegion>
        </UiRegion>

        <UiRegion layout="pair" class="mt-6">
            <CandidateRecentApplications :applications="data.latest_applications" />
            <CandidateDashboardFeed :title="t('candidate.ui.interview-invitations')" route="candidate.interviews" icon="calendar"
                :action="t('candidate.ui.open-calendar')" :empty="t('candidate.dashboard.interviewInvitesEmpty')" :items="data.interview_invitations"
                v-slot="{ item: invitation }" item-class="wrap-anywhere py-3 text-sm">
                <UiLink :to="{ path: pagePath('candidate.interviews'), query: { interview_id: invitation.id } }" purpose="record" :class="link">{{ invitation.job }}</UiLink>
                <UiText inherit class="text-secondary">{{ invitation.company }} · <UiText as="time" inherit :datetime="invitation.starts_at">{{ moment(invitation.starts_at) }}</UiText></UiText>
            </CandidateDashboardFeed>
        </UiRegion>

        <UiRegion layout="pair" class="mt-5">
            <CandidateDashboardFeed :title="t('offers.heading')" route="candidate.offers" icon="offer"
                :action="t('candidate.offers.all')" :empty="t('candidate.offers.empty')" :items="data.latest_offers"
                v-slot="{ item: offer }">
                <UiRegion class="min-w-0 wrap-anywhere">
                    <UiLink :to="{ name: 'candidate.offers', query: { offer_id: offer.id } }" purpose="record" :class="link">{{ offer.title }}</UiLink>
                    <UiText inherit class="text-secondary">{{ offer.job }} · {{ offer.company }}</UiText>
                </UiRegion>
                <UiText as="span" inherit class="text-secondary">{{ t('offers.status.' + offer.status) }}</UiText>
            </CandidateDashboardFeed>
            <CandidateDashboardFeed :title="t('navigation.candidate.notifications')" route="candidate.notifications" icon="notifications"
                :action="t('candidate.dashboard.allNotifications')" :empty="t('notifications.ui.no-notifications')" :items="data.recent_notifications"
                v-slot="{ item: notification }">
                <UiRegion class="min-w-0 wrap-anywhere">
                    <UiText inherit :class="{ 'font-semibold': !notification.read_at }">{{ notification.title }}</UiText>
                    <UiText as="time" inherit v-if="notification.created_at" :datetime="notification.created_at" class="text-secondary">{{ day(notification.created_at) }}</UiText>
                </UiRegion>
                <UiText as="span" inherit v-if="!notification.read_at" class="text-secondary">{{ t('candidate.dashboard.notificationUnread') }}</UiText>
            </CandidateDashboardFeed>
        </UiRegion>

        <UiRegion as="section" v-if="invitedJobs.length" :class="card" class="mt-5 space-y-3">
            <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.ui.invitations-to-apply') }}</UiHeading>
            <JobList :jobs="invitedJobs" :columns="3" :card-states="cardStates" @favorite-change="updateFavorites" />
        </UiRegion>

        <UiRegion layout="pair" class="mt-5 items-start">
            <UiRegion as="section" v-for="list in lists" :key="list.title" :class="list.items?.length ? 'lg:col-span-2' : card" class="min-w-0">
                <UiRegion class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <UiHeading as="h2" class="text-section-title font-semibold wrap-anywhere">{{ t(list.title) }}</UiHeading>
                    <UiButton :to="list.to" variant="ghost" size="sm">
                        {{ t(list.action) }}<UiIcon name="forward" />
                    </UiButton>
                </UiRegion>
                <UiText inherit v-if="!list.items?.length" class="mt-2 text-sm text-secondary">{{ t('candidate.ui.no-matching-vacancies-yet') }}</UiText>
                <JobList v-else :jobs="list.items" :columns="2" :card-states="cardStates"
                    :hide-state-feedback="Boolean(invitedJobs.length) || list.title !== firstList" class="mt-3" @favorite-change="updateFavorites" />
            </UiRegion>
        </UiRegion>

        <UiRegion layout="pair" class="mt-5">
            <CandidateSavedSearches :searches="data.saved_searches ?? []" />
            <CandidateResumeGuidance :guidance="data.resume_guidance" />
        </UiRegion>
        <CandidateActivityMetrics class="mt-5" :stats="data.stats" />
    </template>
</template>
