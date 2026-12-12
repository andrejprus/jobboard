<script setup>
import { watch } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { deleteSavedSearch, listSavedSearches } from '@/modules/jobs/api/candidateJobs';
import { savedSearchLocation } from '@/modules/jobs/utils/searchFilters';
import { useLanguageStore } from '@/stores/language';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { button, card, day, link, useCandidateResource, useMutation } from '../../../composables/candidateWorkspace';

const { data, meta, busy, error, errorState, refresh } = useCandidateResource((page) => listSavedSearches({ params: { page } }));
const { saving, issue, notice, mutate } = useMutation();

async function remove(id) {
    await mutate(async () => {
        await deleteSavedSearch(id);
        await refresh(data.value.length === 1 ? Math.max(1, meta.value.current_page - 1) : meta.value.current_page);
    }, uiText('employer.workspace.searchRemoved'));
}

const language = useLanguageStore();
const { text: uiText } = language;
watch(() => language.current, () => refresh(meta.value.current_page ?? 1));
</script>

<template>
    <PageHeader :title="uiText('navigation.candidate.saved-searches')" :description="uiText('candidate.discovery.emptyHint')">
        <template #actions>
            <UiButton icon="forward" variant="secondary" :to="{ name: 'candidate.saved-matches' }" :class="button">{{ uiText('candidate.dashboard.viewSavedSearchMatches') }}</UiButton>
            <UiButton icon="jobs" variant="secondary" :to="{ name: 'candidate.jobs' }" :class="button">{{ uiText('navigation.candidate.jobs') }}</UiButton>
        </template>
    </PageHeader>
    <p v-if="issue" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</p>
    <p v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</p>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" :title="uiText('candidate.ui.no-saved-searches')" :message="uiText('candidate.savedSearches.emptyHint')" />
    <ul v-else class="space-y-3">
        <li v-for="search in data" :key="search.id" :class="card" class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <UiLink purpose="record" :to="savedSearchLocation(search)" :class="link" class="wrap-anywhere">{{ search.title }}</UiLink>
                <p class="mt-1 text-sm text-secondary">{{ [search.filters.q ?? search.filters.search, search.filters.location, ...(search.filter_labels ?? []).map(({ label }) => label), day(search.created_at)].filter(Boolean).join(' · ') }}</p>
            </div>
            <UiButton variant="secondary" type="button" :class="button" :disabled="saving" @click="remove(search.id)"><UiIcon name="delete" size="inline" /> {{ uiText('common.ui.remove') }}<span class="sr-only"> {{ search.title }}</span></UiButton>
        </li>
    </ul>
    <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" size="md" compact @update:page="refresh" />
</template>
