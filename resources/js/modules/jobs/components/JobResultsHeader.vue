<script setup lang="ts">
import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';
import JobSortSelect from './JobSortSelect.vue';
import type { SearchSort } from '../utils/searchFilters';

const props = defineProps<{ total: number | null; salaryComparable: boolean; salaryControls?: boolean }>();
const sort = defineModel<SearchSort>({ required: true });
const language = useLanguageStore();
const count = computed(() => props.total === null ? '' : new Intl.NumberFormat(language.current).format(props.total));
</script>

<template>
    <div class="job-results-header">
        <div>
            <h2 id="job-search-results" tabindex="-1" class="text-section-title font-semibold">{{ language.text('jobs.search.results') }}</h2>
            <p class="job-results-count text-sm text-secondary" role="status" aria-atomic="true">{{ total === null ? '' : language.text('jobs.search.total', undefined, { count }) }}</p>
        </div>
        <JobSortSelect v-model="sort" :salary-comparable="salaryComparable" :salary-controls="salaryControls" />
    </div>
</template>
