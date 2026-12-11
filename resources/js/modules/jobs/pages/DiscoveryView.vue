<script setup lang="ts">
import { listDiscoveryJobs } from '@/modules/jobs/api/candidateJobs';
import type { CandidateDiscoveryMode } from '@/modules/jobs/api/candidateJobs';
import { useLanguageStore } from '@/stores/language';
import { watch } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import JobList from '@/components/jobs/JobList.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useCandidateResource } from '@/composables/candidateWorkspace';

const props = defineProps<{ mode: CandidateDiscoveryMode }>();
const copy = {
    recommendations: { title: 'navigation.candidate.recommendations', empty: 'candidate.discovery.recommendationsHint' },
    favorites: { title: 'navigation.candidate.favorites', empty: 'candidate.discovery.favoritesHint' },
    'saved-matches': { title: 'candidate.dashboard.savedSearchMatches', empty: 'candidate.discovery.savedMatchesHint' },
} satisfies Record<CandidateDiscoveryMode, { title: string; empty: string }>;
const { data, meta, busy, error, errorState, refresh } = useCandidateResource((page) =>
    listDiscoveryJobs(props.mode, { params: { page } }),
);
watch(() => props.mode, () => refresh());

function updateFavorites(_id: number, saved: boolean) {
    if (props.mode !== 'favorites' || saved) return;
    const page = meta.value.current_page ?? 1;
    return refresh(data.value?.length === 1 ? Math.max(1, page - 1) : page);
}

const { text: uiText } = useLanguageStore();
</script>

<template>
    <PageHeader :title="uiText(copy[mode].title)">
        <template v-if="mode === 'saved-matches'" #actions>
            <UiButton icon="search" variant="secondary" :to="{ name: 'candidate.saved-searches' }">{{ uiText('navigation.candidate.saved-searches') }}</UiButton>
        </template>
    </PageHeader>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" :title="uiText('candidate.ui.no-jobs-to-show')"
        :message="uiText(copy[mode].empty)" />
    <JobList v-else :jobs="data" :columns="3" @favorite-change="updateFavorites" />
    <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" size="md" compact @update:page="refresh" />
</template>
