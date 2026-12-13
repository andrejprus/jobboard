<script setup lang="ts">
import UiLink from '@/components/ui/UiLink.vue';
import CandidateDashboardFeed from './CandidateDashboardFeed.vue';
import type { CandidateApplication } from '@/types/openapi.generated';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { candidateApplicationStatus, day, link, statusLabel } from '@/composables/candidateWorkspace';
import { useLanguageStore } from '@/stores/language';

defineProps<{ applications: CandidateApplication[] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <CandidateDashboardFeed :title="t('common.ui.recent-applications')" route="candidate.applications" icon="resume"
        :action="t('candidate.ui.all-applications')" :empty="t('candidate.dashboard.applicationsEmpty')" :items="applications"
        v-slot="{ item: application }" heading-id="dashboard-recent-applications" variant="secondary" item-class="flex flex-wrap items-start justify-between gap-2 py-3 text-sm">
        <div class="min-w-0 wrap-anywhere">
            <UiLink purpose="record" :to="{ name: 'candidate.applications', query: { application_id: application.id } }" :class="link">
                {{ application.job?.title ?? t('common.ui.vacancy-unavailable') }}
            </UiLink>
            <p class="flex flex-wrap gap-x-3 text-secondary">
                <span v-if="application.job?.company?.name">{{ application.job.company.name }}</span>
                <time v-if="application.created_at" :datetime="application.created_at">{{ day(application.created_at) }}</time>
            </p>
        </div>
        <UiStatusBadge :status="candidateApplicationStatus(application)" :label="statusLabel(candidateApplicationStatus(application))" />
    </CandidateDashboardFeed>
</template>
