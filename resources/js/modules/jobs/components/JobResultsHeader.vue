<script setup lang="ts">
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import JobSortSelect from './JobSortSelect.vue';
import type { SearchSort } from '../utils/searchFilters';

withDefaults(defineProps<{ total: number | null; salaryComparable: boolean; salaryControls?: boolean }>(), {
    salaryControls: true,
});
const sort = defineModel<SearchSort>({ required: true });
const language = useLanguageStore();
</script>

<template>
    <div class="job-results-header ui-surface grid min-w-0 items-center gap-x-4 gap-y-2 py-3">
        <div class="job-results-summary flex min-w-0 items-center gap-2">
            <UiHeading as="h2" size="sm" id="job-search-results" tabindex="-1" class="flex min-w-0 items-center gap-2">
                <UiIcon name="jobs" size="navigation" class="text-primary" />{{ language.text('jobs.search.results') }}
            </UiHeading>
            <p class="job-results-count flex shrink-0 items-center tabular-nums" role="status" aria-atomic="true">
                <template v-if="total !== null">
                    <span class="sr-only">{{ language.text('jobs.search.total', undefined, { count: total }) }}</span>
                    <UiBadge variant="info" size="lg" aria-hidden="true">{{ formatNumber(total) }}</UiBadge>
                </template>
            </p>
        </div>
        <JobSortSelect v-model="sort" :salary-comparable="salaryComparable" :salary-controls="salaryControls"
            auto-salary-context class="job-results-sort items-center" />
    </div>
</template>
