<script setup>
import { pagePath } from '../../../router/pagePath.ts';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiStatCard from '@/components/charts/UiStatCard.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { useLanguageStore } from '@/stores/language';

defineProps({ data: Object, scoped: Function });
const language = useLanguageStore();
const { text: t } = language;

const vacancies = [
    { key: 'active', label: 'employer.dashboard.activeJobs', icon: 'jobs' },
    { key: 'draft', label: 'employer.dashboard.drafts', icon: 'documents' },
    { key: 'paused', label: 'employer.dashboard.pausedJobs', icon: 'pause' },
    { key: 'closed', label: 'employer.dashboard.closedJobs', icon: 'archive' },
];

const stages = [
    { key: 'new_applications', label: 'employer.dashboard.newApplications', to: pagePath('employer.candidates'), icon: 'documents' },
    { key: 'reviewing', label: 'candidate.status.reviewed', to: pagePath('employer.pipeline'), icon: 'view' },
    { key: 'shortlisted', label: 'candidate.status.shortlisted', to: pagePath('employer.pipeline'), icon: 'favorites' },
    { key: 'interviews', label: 'candidate.dashboard.upcomingInterviews', to: pagePath('employer.interviews'), icon: 'interview' },
    { key: 'offers', label: 'employer.dashboard.offersIssued', to: pagePath('employer.offers'), icon: 'send' },
    { key: 'hired', label: 'employer.ui.hired', to: pagePath('employer.pipeline'), icon: 'success' },
];
</script>

<template>
    <section v-if="data.vacancies" aria-labelledby="vacancy-overview">
      <UiHeading as="h2" id="vacancy-overview" class="mb-3 text-section-title font-semibold text-strong">{{ t('navigation.employer.jobs') }}</UiHeading>
      <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <UiLink v-for="item in vacancies" :key="item.key" :to="scoped(pagePath('employer.jobs'), { lifecycle: item.key })" purpose="record" variant="plain" class="rounded-xl">
          <UiStatCard :label="t(item.label)" :value="data.vacancies[item.key]" :icon="item.icon" class="h-full" />
        </UiLink>
      </div>
    </section>

    <section v-if="data.hiring" aria-labelledby="hiring-funnel" class="rounded-xl border border-info-line bg-info-surface p-4 sm:p-5">
      <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <UiHeading as="h2" id="hiring-funnel" class="text-section-title font-semibold text-strong">{{ t('employer.ui.recruitment-funnel') }}</UiHeading>
        <UiButton :to="scoped(pagePath('employer.pipeline'))" size="sm" variant="ghost">
          {{ t('employer.ui.open-pipeline') }}<UiIcon name="forward" />
        </UiButton>
      </div>
      <div class="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">
        <template v-for="item in stages" :key="item.key">
          <UiLink v-if="data.hiring[item.key] !== null" :to="scoped(item.to)" purpose="record" variant="plain" class="rounded-xl">
            <UiStatCard :label="t(item.label)" :value="data.hiring[item.key]" :icon="item.icon" class="h-full" />
          </UiLink>
        </template>
      </div>
    </section>
</template>
