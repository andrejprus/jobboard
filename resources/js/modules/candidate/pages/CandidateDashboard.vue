<script setup>
import { pagePath } from '../../../router/pagePath.ts';
import UiHeading from '@/components/ui/UiHeading.vue';
import { loadCandidateDashboard } from '@/modules/candidate/api';
import { computed } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiStatCard from '@/components/charts/UiStatCard.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import UiCard from '@/components/ui/UiCard.vue';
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
const suggestions = {
    headline: { label: 'candidate.dashboard.completion.headline', section: 'professional' },
    summary: { label: 'candidate.dashboard.completion.summary', section: 'professional' },
    profession: { label: 'candidate.dashboard.completion.profession', section: 'professional' },
    skills: { label: 'candidate.dashboard.completion.skills', section: 'skill' },
    experience: { label: 'candidate.dashboard.completion.experience', section: 'work' },
    education: { label: 'candidate.dashboard.completion.education', section: 'education' },
    languages: { label: 'candidate.dashboard.completion.languages', section: 'language' },
    preferences: { label: 'candidate.dashboard.completion.preferences', section: 'preferences' },
    resume: { label: 'candidate.dashboard.completion.resume', section: 'resumes' },
};
const profileSuggestions = computed(() => (data.value?.completion.missing ?? [])
    .filter((item) => Object.hasOwn(suggestions, item)).slice(0, 3).map((item) => suggestions[item]));
const resumeSuggestions = {
    add_resume: 'candidate.dashboard.resume.add',
    choose_default: 'candidate.dashboard.resume.default',
    review_version: 'candidate.dashboard.resume.review',
    tailor_resume: 'candidate.dashboard.resume.tailor',
};
const resumeGuidance = computed(() => (data.value?.resume_guidance ?? []).filter((item) => Object.hasOwn(resumeSuggestions, item))
    .map((item) => resumeSuggestions[item]));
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
        <section class="grid gap-4" :class="{ 'lg:layout-candidate-dashboard': activeMetrics.length }">
            <UiCard variant="muted" padding="lg" aria-labelledby="candidate-dashboard-completion">
                <UiProgress :value="data.completion.percent" :label="t('candidate.ui.profile-completeness')" show-value>
                    <template #label><UiHeading as="h2" id="candidate-dashboard-completion" class="text-card-title text-strong">{{ t('candidate.ui.profile-completeness') }}</UiHeading></template>
                </UiProgress>
                <ul v-if="profileSuggestions.length" role="list" class="mt-3 space-y-1">
                    <li v-for="suggestion in profileSuggestions" :key="suggestion.label">
                        <UiButton :to="{ name: 'candidate.profile', query: { section: suggestion.section } }" icon="edit" variant="ghost" size="sm">{{ t(suggestion.label) }}</UiButton>
                    </li>
                </ul>
                <p v-else class="mt-3 text-sm text-secondary">{{ t('candidate.ui.your-profile-is-complete') }}</p>
                <UiButton :to="{ name: 'candidate.profile', query: { focus: 'identity' } }" class="mt-4" variant="secondary">
                    <UiIcon name="edit" size="button" />{{ t('candidate.ui.edit-profile') }}
                </UiButton>
            </UiCard>
            <div v-if="activeMetrics.length" class="grid gap-3" :class="{ 'grid-cols-2 md:grid-cols-3': activeMetrics.length > 1 }" data-test="candidate-active-metrics">
                <UiLink v-for="metric in activeMetrics" :key="metric.key" :to="metric.to" purpose="record" variant="plain" class="rounded-xl">
                    <UiStatCard :label="t(metric.label)" :value="data.stats[metric.key]" :icon="metric.icon" class="h-full" />
                </UiLink>
            </div>
        </section>

        <div class="mt-6 grid gap-5 lg:grid-cols-2">
            <CandidateRecentApplications :applications="data.latest_applications" />
            <section :class="card">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.ui.interview-invitations') }}</UiHeading>
                    <UiButton :to="{ name: 'candidate.interviews' }" icon="calendar" variant="ghost" size="sm">{{ t('candidate.ui.open-calendar') }}</UiButton>
                </div>
                <p v-if="!data.interview_invitations.length" class="mt-4 text-sm text-secondary">{{ t('candidate.dashboard.interviewInvitesEmpty') }}</p>
                <ul v-else class="mt-2 divide-y divide-subtle">
                    <li v-for="invitation in data.interview_invitations" :key="invitation.id" class="wrap-anywhere py-3 text-sm">
                        <UiLink :to="{ path: pagePath('candidate.interviews'), query: { interview_id: invitation.id } }" purpose="record" :class="link">{{ invitation.job }}</UiLink>
                        <p class="text-secondary">{{ invitation.company }} · <time :datetime="invitation.starts_at">{{ moment(invitation.starts_at) }}</time></p>
                    </li>
                </ul>
            </section>
        </div>

        <div class="mt-5 grid gap-5 lg:grid-cols-2">
            <section :class="card">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <UiHeading as="h2" class="font-semibold text-strong">{{ t('offers.heading') }}</UiHeading>
                    <UiButton :to="{ name: 'candidate.offers' }" icon="offer" variant="ghost" size="sm">{{ t('candidate.offers.all') }}</UiButton>
                </div>
                <p v-if="!data.latest_offers?.length" class="mt-4 text-sm text-secondary">{{ t('candidate.offers.empty') }}</p>
                <ul v-else class="mt-2 divide-y divide-subtle">
                    <li v-for="offer in data.latest_offers" :key="offer.id" class="flex flex-wrap justify-between gap-2 py-3 text-sm">
                        <div class="min-w-0 wrap-anywhere">
                            <UiLink :to="{ name: 'candidate.offers', query: { offer_id: offer.id } }" purpose="record" :class="link">{{ offer.title }}</UiLink>
                            <p class="text-secondary">{{ offer.job }} · {{ offer.company }}</p>
                        </div>
                        <span class="text-secondary">{{ t('offers.status.' + offer.status) }}</span>
                    </li>
                </ul>
            </section>
            <section :class="card">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <UiHeading as="h2" class="font-semibold text-strong">{{ t('navigation.candidate.notifications') }}</UiHeading>
                    <UiButton :to="{ name: 'candidate.notifications' }" icon="notifications" variant="ghost" size="sm">{{ t('candidate.dashboard.allNotifications') }}</UiButton>
                </div>
                <p v-if="!data.recent_notifications?.length" class="mt-4 text-sm text-secondary">{{ t('notifications.ui.no-notifications') }}</p>
                <ul v-else class="mt-2 divide-y divide-subtle">
                    <li v-for="notification in data.recent_notifications" :key="notification.id" class="flex flex-wrap justify-between gap-2 py-3 text-sm">
                        <div class="min-w-0 wrap-anywhere">
                            <p :class="{ 'font-semibold': !notification.read_at }">{{ notification.title }}</p>
                            <time v-if="notification.created_at" :datetime="notification.created_at" class="text-secondary">{{ day(notification.created_at) }}</time>
                        </div>
                        <span v-if="!notification.read_at" class="text-secondary">{{ t('candidate.dashboard.notificationUnread') }}</span>
                    </li>
                </ul>
            </section>
        </div>

        <section v-if="invitedJobs.length" :class="card" class="mt-5 space-y-3">
            <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.ui.invitations-to-apply') }}</UiHeading>
            <JobList :jobs="invitedJobs" :columns="3" :card-states="cardStates" @favorite-change="updateFavorites" />
        </section>

        <div class="mt-5 grid items-start gap-5 lg:grid-cols-2">
            <section v-for="list in lists" :key="list.title" :class="list.items?.length ? 'lg:col-span-2' : card" class="min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <UiHeading as="h2" class="text-section-title font-semibold wrap-anywhere">{{ t(list.title) }}</UiHeading>
                    <UiButton :to="list.to" variant="ghost" size="sm">
                        {{ t(list.action) }}<UiIcon name="forward" />
                    </UiButton>
                </div>
                <p v-if="!list.items?.length" class="mt-2 text-sm text-secondary">{{ t('candidate.ui.no-matching-vacancies-yet') }}</p>
                <JobList v-else :jobs="list.items" :columns="2" :card-states="cardStates"
                    :hide-state-feedback="Boolean(invitedJobs.length) || list.title !== firstList" class="mt-3" @favorite-change="updateFavorites" />
            </section>
        </div>

        <div class="mt-5 grid gap-5 lg:grid-cols-2">
            <CandidateSavedSearches :searches="data.saved_searches ?? []" />
            <section :class="card">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.dashboard.resume.heading') }}</UiHeading>
                    <UiButton :to="{ name: 'candidate.resumes' }" icon="resume" variant="ghost" size="sm">{{ t('navigation.candidate.resumes') }}</UiButton>
                </div>
                <ul class="mt-3 list-disc space-y-1 ps-4 text-sm text-secondary">
                    <li v-for="suggestion in resumeGuidance" :key="suggestion">{{ t(suggestion) }}</li>
                </ul>
            </section>
        </div>
        <CandidateActivityMetrics class="mt-5" :stats="data.stats" />
    </template>
</template>
