<script setup lang="ts">
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { useJobCardStates } from '@/modules/jobs/composables/useJobCardStates';
import type { JobCardListing } from '@/modules/jobs/types/jobCard';
import JobCard from './JobCard.vue';

const props = defineProps<{
    jobs: JobCardListing[];
    preview?: string;
    quickPreview?: boolean;
    columns?: 2 | 3;
    variant?: 'compact' | 'standard' | 'search';
    loadLogosWhenVisible?: boolean;
    cardStates?: ReturnType<typeof useJobCardStates>;
    hideStateFeedback?: boolean;
}>();
const emit = defineEmits<{ preview: [slug: string]; favoriteChange: [id: number, saved: boolean] }>();
const { text: t } = useLanguageStore();
const { viewer, login, states, pending, busy, stateError, favoriteError, retry, toggleFavorite } =
    props.cardStates ?? useJobCardStates(() => props.jobs.map((job) => job.id));

async function changeFavorite(id: number) {
    const saved = await toggleFavorite(id);
    if (saved !== undefined) emit('favoriteChange', id, saved);
}
</script>

<template>
    <div class="min-w-0 space-y-3">
        <template v-if="!hideStateFeedback">
            <UiLoadingState v-if="pending" layout="inline" :label="t('jobs.card.loadingState')" />
            <div v-if="stateError" class="flex flex-wrap items-center gap-2">
                <p class="text-sm text-danger" role="alert">{{ stateError }}</p>
                <UiButton icon="refresh" variant="secondary" size="sm" @click="retry++">{{ t('jobs.search.retry') }}</UiButton>
            </div>
            <p v-if="favoriteError" class="text-sm text-danger" role="alert">{{ favoriteError }}</p>
        </template>
        <ul class="grid min-w-0" :class="{ 'gap-3': variant === 'search', 'gap-4': variant !== 'search', 'sm:grid-cols-2': columns, 'lg:grid-cols-3': columns === 3 }" role="list">
            <li v-for="job in jobs" :key="job.id" class="min-w-0">
                <JobCard :job="job" :selected="job.slug === preview" :variant="variant" :show-apply="Boolean(login || (viewer && states.has(job.id)))"
                    :load-logos-when-visible="loadLogosWhenVisible"
                    :favorite="viewer ? states.get(job.id)?.is_favorite ?? job.is_favorite ?? false : undefined"
                    :favorite-link="login" :favorite-disabled="Boolean(viewer && (busy !== null || !states.has(job.id)))"
                    :application="states.get(job.id)?.application" @favorite="changeFavorite(job.id)">
                    <template v-if="quickPreview" #actions>
                        <div class="job-preview-trigger">
                            <UiButton variant="secondary" :aria-pressed="job.slug === preview" @click="emit('preview', job.slug)">
                                <UiIcon name="view" size="button" />{{ t('jobs.search.preview') }}<span class="sr-only"> {{ job.title }}</span>
                            </UiButton>
                        </div>
                    </template>
                </JobCard>
            </li>
        </ul>
    </div>
</template>
