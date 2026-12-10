<script setup>
import { listDiscoveryJobs } from '@/modules/jobs/api';
import { useLanguageStore } from '@/stores/language';
import { watch } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import JobList from '@/components/jobs/JobList.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { useCandidateResource } from '../../../composables/candidateWorkspace';

const props = defineProps({ mode: { type: String, required: true } });
const { data, meta, busy, error, refresh } = useCandidateResource((page) =>
    listDiscoveryJobs(props.mode, { params: { page } }),
);
watch(() => props.mode, () => refresh());

function updateFavorites(_id, saved) {
    if (props.mode !== 'favorites' || saved) return;
    const page = meta.value.current_page ?? 1;
    return refresh(data.value.length === 1 ? Math.max(1, page - 1) : page);
}

const { text: uiText } = useLanguageStore();
</script>

<template>
    <PageHeader :title="uiText(mode === 'favorites' ? 'navigation.candidate.favorites' : 'navigation.candidate.recommendations')" />
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" :title="uiText('candidate.ui.no-jobs-to-show')"
        :message="mode === 'recommendations' ? uiText('candidate.discovery.recommendationsHint') : uiText('candidate.discovery.favoritesHint')" />
    <JobList v-else :jobs="data" :columns="3" @favorite-change="updateFavorites" />
    <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" size="md" compact @update:page="refresh" />
</template>
