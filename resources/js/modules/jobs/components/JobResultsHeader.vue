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
    <div class="job-results-header ui-surface flex min-w-0 flex-wrap items-center justify-between gap-x-6 gap-y-2 px-4 py-3">
        <div class="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1">
            <UiHeading as="h2" size="sm" id="job-search-results" tabindex="-1">{{ language.text('jobs.search.results') }}</UiHeading>
            <p class="job-results-count text-sm text-secondary tabular-nums" role="status" aria-atomic="true">
                {{ total === null ? '' : language.text('jobs.search.total', undefined, { count: total }) }}
            </p>
        </div>
        <JobSortSelect v-model="sort" :salary-comparable="salaryComparable" :salary-controls="salaryControls"
            class="flex min-w-0 flex-1 basis-full flex-wrap items-center sm:flex-initial sm:basis-72
                [&>.form-select-layout]:min-w-0 [&>.form-select-layout]:flex-1 [&>.form-description]:order-last [&>.form-description]:basis-full" />
    </div>
</template>
