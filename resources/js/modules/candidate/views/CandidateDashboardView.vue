<script setup>
import { computed } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StatCard from '@/components/ui/StatCard.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import candidateApi from '../api';
import { activityMetrics, card, day, link, moment, primary, statusLabel, useCandidateResource } from '../career';

const props = defineProps({ statistics: { type: Boolean, default: false } });
const auth = useAuthStore();
const { text: t } = useLanguageStore();
const { data, busy, error, refresh } = useCandidateResource(() => candidateApi.dashboard());
const metrics = [
    { key: 'applications', label: 'Applications', to: '/candidate/applications' },
    { key: 'in_review', label: 'In review', to: '/candidate/applications' },
    { key: 'interviews', label: 'Upcoming interviews', to: '/candidate/interviews' },
    { key: 'unread_messages', label: 'Unread messages', to: '/candidate/messages' },
    { key: 'favorites', label: 'Saved jobs', to: '/candidate/favorites' },
    { key: 'recommendations', label: 'Recommendations', to: '/candidate/recommendations' },
];
const suggestions = {
    headline: 'Add a professional headline',
    summary: 'Write a short introduction',
    location: 'Fill in your city and country',
    profession: 'Add your profession',
    skills: 'List your professional skills',
    experience: 'Add your latest role',
    education: 'Add education or a certificate',
    languages: 'List the languages you work in',
    preferences: 'Add your desired positions',
    resume: 'Upload or build a resume',
};
const lists = computed(() => [
    { title: 'Recommended jobs', items: data.value?.recommendations, to: '/candidate/recommendations', show: data.value?.recommendations_enabled },
    { title: 'New jobs from your searches', items: data.value?.saved_matches, to: '/candidate/saved-searches', show: true },
    { title: 'Saved jobs', items: data.value?.favorites, to: '/candidate/favorites', show: true },
].filter((list) => list.show));
</script>

<template>
    <PageHeader v-if="props.statistics" :title="t('dashboard.candidate.statistics')" :description="t('dashboard.candidate.statisticsDescription')" />
    <PageHeader v-else :title="auth.user?.name ? t('dashboard.candidate.welcome', undefined, { name: auth.user.name }) : t('navigation.workspace.candidate')"
      :description="t('dashboard.candidate.description')">
        <template #actions><RouterLink to="/candidate/jobs" :class="primary">{{ t('navigation.candidate.jobs') }}</RouterLink></template>
    </PageHeader>

    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="refresh()" />
    <template v-else-if="data">
        <section v-if="props.statistics" class="grid gap-4 sm:grid-cols-3">
            <StatCard v-for="metric in activityMetrics" :key="metric.key" :label="metric.label" :value="data.stats[metric.key]" :hint="metric.hint" />
        </section>

        <template v-else>
            <section class="grid gap-4 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,2fr)]">
                <div class="rounded-xl border border-subtle bg-surface p-6 text-strong">
                    <div class="flex items-start justify-between gap-4">
                        <h2 class="text-lg font-semibold">Profile completeness</h2>
                        <span class="text-3xl font-semibold">{{ data.completion.percent }}%</span>
                    </div>
                    <progress :value="data.completion.percent" max="100" aria-label="Profile completeness" class="mt-4 h-3 w-full accent-teal-400">{{ data.completion.percent }}%</progress>
                    <p class="mt-3 text-sm text-muted">{{ suggestions[data.completion.missing[0]] ?? 'Your profile is complete.' }}</p>
                    <RouterLink class="mt-4 inline-block text-sm font-semibold text-info underline underline-offset-4" to="/candidate/profile">Edit profile</RouterLink>
                </div>
                <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
                    <RouterLink v-for="metric in metrics" :key="metric.key" :to="metric.to" class="rounded-xl focus-visible:outline-2 focus-visible:outline-primary-700">
                        <StatCard :label="metric.label" :value="data.stats[metric.key]" />
                    </RouterLink>
                </div>
            </section>

            <div class="mt-6 grid gap-5 lg:grid-cols-2">
                <section :class="card">
                    <div class="flex justify-between gap-3">
                        <h2 class="font-semibold text-strong">Recent applications</h2>
                        <RouterLink to="/candidate/applications" :class="link" class="text-sm">All applications</RouterLink>
                    </div>
                    <p v-if="!data.latest_applications.length" class="mt-4 text-sm text-secondary">Your applications will appear here after you apply.</p>
                    <ul v-else class="mt-2 divide-y divide-slate-200">
                        <li v-for="application in data.latest_applications" :key="application.id" class="flex justify-between gap-4 py-3 text-sm">
                            <div>
                                <RouterLink v-if="application.job" :to="{ name: 'job-details', params: { slug: application.job.slug } }" :class="link">{{ application.job.title }}</RouterLink>
                                <span v-else>Vacancy unavailable</span>
                                <p class="text-secondary">{{ application.job?.company?.name }} · {{ day(application.created_at) }}</p>
                            </div>
                            <span class="shrink-0 text-secondary">{{ statusLabel(application.status) }}</span>
                        </li>
                    </ul>
                </section>
                <section :class="card">
                    <div class="flex justify-between gap-3">
                        <h2 class="font-semibold text-strong">Interview invitations</h2>
                        <RouterLink to="/candidate/interviews" :class="link" class="text-sm">Open calendar</RouterLink>
                    </div>
                    <p v-if="!data.interview_invitations.length" class="mt-4 text-sm text-secondary">No invitations awaiting a response.</p>
                    <ul v-else class="mt-2 divide-y divide-slate-200">
                        <li v-for="invitation in data.interview_invitations" :key="invitation.id" class="py-3 text-sm">
                            <RouterLink :to="{ path: '/candidate/interviews', query: { interview_id: invitation.id } }" :class="link">{{ invitation.job }}</RouterLink>
                            <p class="text-secondary">{{ invitation.company }} · <time :datetime="invitation.starts_at">{{ moment(invitation.starts_at) }}</time></p>
                        </li>
                    </ul>
                </section>
            </div>

            <section v-if="data.application_invitations?.length" :class="card" class="mt-5">
                <h2 class="font-semibold text-strong">Invitations to apply</h2>
                <ul class="mt-2 grid gap-3 md:grid-cols-3">
                    <li v-for="invitation in data.application_invitations" :key="invitation.id" class="text-sm">
                        <RouterLink :to="{ name: 'job-details', params: { slug: invitation.slug } }" :class="link">{{ invitation.title }}</RouterLink>
                        <p class="text-secondary">{{ invitation.company }}</p>
                    </li>
                </ul>
            </section>

            <div class="mt-5 grid gap-5 md:grid-cols-3">
                <section v-for="list in lists" :key="list.title" :class="card">
                    <h2 class="font-semibold text-strong">{{ list.title }}</h2>
                    <p v-if="!list.items?.length" class="mt-2 text-sm text-secondary">No matching vacancies yet.</p>
                    <ul v-else class="mt-2 divide-y divide-slate-200">
                        <li v-for="job in list.items" :key="job.id" class="py-2 text-sm">
                            <RouterLink :to="{ name: 'job-details', params: { slug: job.slug } }" :class="link">{{ job.title }}</RouterLink>
                            <div class="text-secondary">{{ job.company.name }}</div>
                        </li>
                    </ul>
                    <RouterLink :to="list.to" :class="link" class="mt-4 inline-block text-sm">View {{ list.title.toLowerCase() }}</RouterLink>
                </section>
            </div>

            <section class="mt-5 grid gap-3 sm:grid-cols-3" aria-label="Career statistics">
                <StatCard v-for="metric in activityMetrics" :key="metric.key" :label="metric.label" :value="data.stats[metric.key]" :hint="metric.hint" />
            </section>
        </template>
    </template>
</template>
