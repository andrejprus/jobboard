<script setup>
import { loadCandidateDashboard } from '@/modules/candidate/api';
import { computed } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiStatCard from '@/components/charts/UiStatCard.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import JobList from '@/components/jobs/JobList.vue';
import { useJobCardStates } from '@/modules/jobs/composables/useJobCardStates';
import { formatNumber } from '@/localization/format';
import CandidateActivityMetrics from '@/components/dashboard/CandidateActivityMetrics.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { card, day, link, moment, primary, statusLabel, useCandidateResource } from '../../../composables/candidateWorkspace';

const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const { data, busy, error, refresh } = useCandidateResource(() => loadCandidateDashboard());
const completionPercent = computed(() => data.value
    ? formatNumber(data.value.completion.percent / 100, { style: 'percent' }, language.current)
    : '');
const metrics = [
    { key: 'active_applications', label: 'candidate.dashboard.activeApplications', to: '/candidate/applications' },
    { key: 'in_review', label: 'candidate.status.reviewed', to: '/candidate/applications' },
    { key: 'interviews', label: 'candidate.dashboard.upcomingInterviews', to: '/candidate/interviews' },
    { key: 'unread_messages', label: 'candidate.dashboard.unreadMessages', to: '/candidate/messages' },
    { key: 'favorites', label: 'navigation.candidate.favorites', to: '/candidate/favorites' },
    { key: 'open_offers', label: 'candidate.dashboard.openOffers', to: '/candidate/offers' },
    { key: 'unread_notifications', label: 'candidate.dashboard.unreadNotifications', to: '/candidate/notifications' },
];
const suggestions = {
    headline: 'candidate.dashboard.completion.headline',
    summary: 'candidate.dashboard.completion.summary',
    profession: 'candidate.dashboard.completion.profession',
    skills: 'candidate.dashboard.completion.skills',
    experience: 'candidate.dashboard.completion.experience',
    education: 'candidate.dashboard.completion.education',
    languages: 'candidate.dashboard.completion.languages',
    preferences: 'candidate.dashboard.completion.preferences',
    resume: 'candidate.dashboard.completion.resume',
};
const profileSuggestions = computed(() => (data.value?.completion.missing ?? []).filter((item) => Object.hasOwn(suggestions, item))
    .slice(0, 3).map((item) => suggestions[item]));
const resumeSuggestions = {
    add_resume: 'candidate.dashboard.resume.add',
    choose_default: 'candidate.dashboard.resume.default',
    review_version: 'candidate.dashboard.resume.review',
    tailor_resume: 'candidate.dashboard.resume.tailor',
};
const resumeGuidance = computed(() => (data.value?.resume_guidance ?? []).filter((item) => Object.hasOwn(resumeSuggestions, item))
    .map((item) => resumeSuggestions[item]));
const lists = computed(() => [
    { title: 'candidate.dashboard.recommendedJobs', action: 'candidate.ui.view-recommendations', items: data.value?.recommendations, to: '/candidate/recommendations', show: data.value?.recommendations_enabled },
    { title: 'candidate.dashboard.savedSearchMatches', action: 'candidate.dashboard.viewSavedSearchMatches', items: data.value?.saved_matches, to: '/candidate/saved-searches', show: true },
    { title: 'navigation.candidate.favorites', action: 'candidate.dashboard.viewFavorites', items: data.value?.favorites, to: '/candidate/favorites', show: true },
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
        <template #actions><RouterLink to="/candidate/jobs" :class="primary">{{ t('navigation.candidate.jobs') }}</RouterLink></template>
    </PageHeader>

    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" :action-label="t('jobs.search.retry')" @action="refresh()" />
    <template v-else-if="data">
        <section class="grid gap-4 lg:layout-candidate-dashboard">
            <div class="ui-surface p-6 text-strong">
                <div class="flex items-start justify-between gap-4">
                    <h2 class="text-card-title">{{ t('candidate.ui.profile-completeness') }}</h2>
                    <span class="text-3xl font-semibold">{{ completionPercent }}</span>
                </div>
                <progress :value="data.completion.percent" max="100" :aria-label="t('candidate.ui.profile-completeness')" class="mt-4 h-3 w-full accent-primary">{{ completionPercent }}</progress>
                <ul v-if="profileSuggestions.length" class="mt-3 list-disc space-y-1 ps-4 text-sm text-secondary">
                    <li v-for="suggestion in profileSuggestions" :key="suggestion">{{ t(suggestion) }}</li>
                </ul>
                <p v-else class="mt-3 text-sm text-secondary">{{ t('candidate.ui.your-profile-is-complete') }}</p>
                <RouterLink class="mt-4 inline-block text-sm font-semibold text-info underline underline-offset-4" to="/candidate/profile">{{ t('candidate.ui.edit-profile') }}</RouterLink>
            </div>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
                <RouterLink v-for="metric in metrics" :key="metric.key" :to="metric.to" class="rounded-xl focus-visible:outline-2 focus-visible:outline-action-hover">
                    <UiStatCard :label="t(metric.label)" :value="data.stats[metric.key]" />
                </RouterLink>
            </div>
        </section>

        <div class="mt-6 grid gap-5 lg:grid-cols-2">
            <section :class="card">
                <div class="flex justify-between gap-3">
                    <h2 class="font-semibold text-strong">{{ t('common.ui.recent-applications') }}</h2>
                    <RouterLink to="/candidate/applications" :class="link" class="text-sm">{{ t('candidate.ui.all-applications') }}</RouterLink>
                </div>
                <p v-if="!data.latest_applications.length" class="mt-4 text-sm text-secondary">{{ t('candidate.dashboard.applicationsEmpty') }}</p>
                <ul v-else class="mt-2 divide-y divide-subtle">
                    <li v-for="application in data.latest_applications" :key="application.id" class="flex flex-wrap justify-between gap-2 py-3 text-sm">
                        <div class="min-w-0 wrap-anywhere">
                            <RouterLink v-if="application.job" :to="{ name: 'job-details', params: { slug: application.job.slug } }" :class="link">{{ application.job.title }}</RouterLink>
                            <span v-else>{{ t('common.ui.vacancy-unavailable') }}</span>
                            <p class="text-secondary">{{ application.job?.company?.name }} · {{ day(application.created_at) }}</p>
                        </div>
                        <span class="shrink-0 text-secondary">{{ statusLabel(application.status) }}</span>
                    </li>
                </ul>
            </section>
            <section :class="card">
                <div class="flex justify-between gap-3">
                    <h2 class="font-semibold text-strong">{{ t('candidate.ui.interview-invitations') }}</h2>
                    <RouterLink to="/candidate/interviews" :class="link" class="text-sm">{{ t('candidate.ui.open-calendar') }}</RouterLink>
                </div>
                <p v-if="!data.interview_invitations.length" class="mt-4 text-sm text-secondary">{{ t('candidate.dashboard.interviewInvitesEmpty') }}</p>
                <ul v-else class="mt-2 divide-y divide-subtle">
                    <li v-for="invitation in data.interview_invitations" :key="invitation.id" class="wrap-anywhere py-3 text-sm">
                        <RouterLink :to="{ path: '/candidate/interviews', query: { interview_id: invitation.id } }" :class="link">{{ invitation.job }}</RouterLink>
                        <p class="text-secondary">{{ invitation.company }} · <time :datetime="invitation.starts_at">{{ moment(invitation.starts_at) }}</time></p>
                    </li>
                </ul>
            </section>
        </div>

        <div class="mt-5 grid gap-5 lg:grid-cols-2">
            <section :class="card">
                <div class="flex flex-wrap justify-between gap-3">
                    <h2 class="font-semibold text-strong">{{ t('offers.heading') }}</h2>
                    <RouterLink :to="{ name: 'candidate.offers' }" :class="link" class="text-sm">{{ t('candidate.offers.all') }}</RouterLink>
                </div>
                <p v-if="!data.latest_offers?.length" class="mt-4 text-sm text-secondary">{{ t('candidate.offers.empty') }}</p>
                <ul v-else class="mt-2 divide-y divide-subtle">
                    <li v-for="offer in data.latest_offers" :key="offer.id" class="flex flex-wrap justify-between gap-2 py-3 text-sm">
                        <div class="min-w-0 wrap-anywhere">
                            <RouterLink :to="{ name: 'candidate.offers', query: { offer_id: offer.id } }" :class="link">{{ offer.title }}</RouterLink>
                            <p class="text-secondary">{{ offer.job }} · {{ offer.company }}</p>
                        </div>
                        <span class="text-secondary">{{ t('offers.status.' + offer.status) }}</span>
                    </li>
                </ul>
            </section>
            <section :class="card">
                <div class="flex flex-wrap justify-between gap-3">
                    <h2 class="font-semibold text-strong">{{ t('navigation.candidate.notifications') }}</h2>
                    <RouterLink to="/candidate/notifications" :class="link" class="text-sm">{{ t('candidate.dashboard.allNotifications') }}</RouterLink>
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
            <h2 class="font-semibold text-strong">{{ t('candidate.ui.invitations-to-apply') }}</h2>
            <JobList :jobs="invitedJobs" :columns="3" :card-states="cardStates" @favorite-change="updateFavorites" />
        </section>

        <div class="mt-5 grid gap-5 lg:grid-cols-2 xl:grid-cols-3">
            <section v-for="list in lists" :key="list.title" :class="card" class="min-w-0">
                <h2 class="text-card-title wrap-anywhere">{{ t(list.title) }}</h2>
                <p v-if="!list.items?.length" class="mt-2 text-sm text-secondary">{{ t('candidate.ui.no-matching-vacancies-yet') }}</p>
                <JobList v-else :jobs="list.items" :card-states="cardStates" :hide-state-feedback="Boolean(invitedJobs.length) || list.title !== firstList"
                    class="mt-3" @favorite-change="updateFavorites" />
                <RouterLink :to="list.to" :class="link" class="mt-4 inline-block text-sm">{{ t(list.action) }}</RouterLink>
            </section>
        </div>

        <section :class="card" class="mt-5">
            <div class="flex flex-wrap justify-between gap-3">
                <h2 class="font-semibold text-strong">{{ t('candidate.dashboard.resume.heading') }}</h2>
                <RouterLink to="/candidate/resumes" :class="link" class="text-sm">{{ t('navigation.candidate.resumes') }}</RouterLink>
            </div>
            <ul class="mt-3 list-disc space-y-1 ps-4 text-sm text-secondary">
                <li v-for="suggestion in resumeGuidance" :key="suggestion">{{ t(suggestion) }}</li>
            </ul>
        </section>
        <CandidateActivityMetrics class="mt-5" :stats="data.stats" />
    </template>
</template>
