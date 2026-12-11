<script setup lang="ts">
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import JobSortSelect from './JobSortSelect.vue';
import type { SearchSort } from '../utils/searchFilters';

defineProps<{ total: number | null; salaryComparable: boolean; salaryControls?: boolean }>();
const sort = defineModel<SearchSort>({ required: true });
const language = useLanguageStore();
</script>

<template>
    <div class="job-results-header">
        <div>
            <UiHeading as="h2" id="job-search-results" tabindex="-1" class="text-section-title font-semibold">{{ language.text('jobs.search.results') }}</UiHeading>
            <p class="job-results-count text-sm text-secondary" role="status" aria-atomic="true">{{ total === null ? '' : language.text('jobs.search.total', undefined, { count: total }) }}</p>
        </div>
        <JobSortSelect v-model="sort" :salary-comparable="salaryComparable" :salary-controls="salaryControls" />
    </div>
</template>
