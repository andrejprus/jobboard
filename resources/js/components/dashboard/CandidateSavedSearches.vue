<script setup lang="ts">
import UiLink from '@/components/ui/UiLink.vue';
import UiButton from '@/components/ui/UiButton.vue';
import type { SavedJobSearch } from '@/types/openapi.generated';
import { savedSearchLocation } from '@/modules/jobs/utils/searchFilters';
import { card, day, link } from '@/composables/candidateWorkspace';
import { useLanguageStore } from '@/stores/language';

defineProps<{ searches: SavedJobSearch[] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <section :class="card" aria-labelledby="dashboard-saved-searches">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="dashboard-saved-searches" class="font-semibold text-strong">{{ t('navigation.candidate.saved-searches') }}</h2>
            <UiButton :to="{ name: 'candidate.saved-searches' }" icon="favorites" variant="secondary" size="sm">{{ t('candidate.dashboard.manageSavedSearches') }}</UiButton>
        </div>
        <p v-if="!searches.length" class="mt-4 text-sm text-secondary">{{ t('candidate.savedSearches.emptyHint') }}</p>
        <ul v-else class="mt-2 divide-y divide-subtle">
            <li v-for="search in searches" :key="search.id" class="flex flex-wrap justify-between gap-2 py-3 text-sm">
                <UiLink purpose="record" :to="savedSearchLocation(search)" :class="link" class="min-w-0 wrap-anywhere">{{ search.title }}</UiLink>
                <time v-if="search.created_at" :datetime="search.created_at" class="text-secondary">{{ day(search.created_at) }}</time>
            </li>
        </ul>
    </section>
</template>
