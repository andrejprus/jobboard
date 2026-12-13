<script setup lang="ts">
import UiLink from '@/components/ui/UiLink.vue';
import CandidateDashboardFeed from './CandidateDashboardFeed.vue';
import type { SavedJobSearch } from '@/types/openapi.generated';
import { savedSearchLocation } from '@/modules/jobs/utils/searchFilters';
import { day, link } from '@/composables/candidateWorkspace';
import { useLanguageStore } from '@/stores/language';

defineProps<{ searches: SavedJobSearch[] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <CandidateDashboardFeed :title="t('navigation.candidate.saved-searches')" route="candidate.saved-searches" icon="favorites"
        :action="t('candidate.dashboard.manageSavedSearches')" :empty="t('candidate.savedSearches.emptyHint')" :items="searches"
        v-slot="{ item: search }" heading-id="dashboard-saved-searches" variant="secondary">
        <UiLink purpose="record" :to="savedSearchLocation(search)" :class="link" class="min-w-0 wrap-anywhere">{{ search.title }}</UiLink>
        <time v-if="search.created_at" :datetime="search.created_at" class="text-secondary">{{ day(search.created_at) }}</time>
    </CandidateDashboardFeed>
</template>
