<script setup lang="ts">
import UiLink from '@/components/ui/UiLink.vue';
import UiButton from '@/components/ui/UiButton.vue';
import type { CandidateApplication } from '@/types/openapi.generated';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { candidateApplicationStatus, card, day, link, statusLabel } from '@/composables/candidateWorkspace';
import { useLanguageStore } from '@/stores/language';

defineProps<{ applications: CandidateApplication[] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <section :class="card" aria-labelledby="dashboard-recent-applications">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="dashboard-recent-applications" class="font-semibold text-strong">{{ t('common.ui.recent-applications') }}</h2>
            <UiButton :to="{ name: 'candidate.applications' }" icon="resume" variant="secondary" size="sm">{{ t('candidate.ui.all-applications') }}</UiButton>
        </div>
        <p v-if="!applications.length" class="mt-4 text-sm text-secondary">{{ t('candidate.dashboard.applicationsEmpty') }}</p>
        <ul v-else class="mt-2 divide-y divide-subtle">
            <li v-for="application in applications" :key="application.id" class="flex flex-wrap items-start justify-between gap-2 py-3 text-sm">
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
            </li>
        </ul>
    </section>
</template>
