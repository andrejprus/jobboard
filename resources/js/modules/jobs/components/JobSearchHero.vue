<script setup lang="ts">
import { computed } from 'vue';
import type { SemanticIconName } from '@/components/icons/registry';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { usePlatformUi } from '@/composables/usePlatformUi';
import { useLanguageStore } from '@/stores/language';
import { fieldLabels, type FlagFilter, type SearchSelection } from '../utils/searchFilters';
import JobSearchBar from './JobSearchBar.vue';

defineProps<{
    validationRoute: string;
    filters: SearchSelection;
    errors?: string[];
    pending: boolean;
    savedTitle?: string;
}>();
defineEmits<{
    draft: [keyword: string];
    search: [keyword: string];
    toggle: [flag: FlagFilter];
}>();

const { text: t } = useLanguageStore();
const platform = usePlatformUi();
const shortcuts = [
    { field: 'only_new', icon: 'time' },
    { field: 'has_salary', icon: 'salary' },
    { field: 'no_experience', icon: 'register' },
    { field: 'internship', icon: 'education' },
    { field: 'verified_company', icon: 'verification' },
] as const satisfies readonly { field: FlagFilter; icon: SemanticIconName }[];
const visibleShortcuts = computed(() => shortcuts.filter(({ field }) => field !== 'has_salary' || platform.settings.ui_search_salary));
</script>

<template>
    <header class="job-search-hero">
        <div class="job-search-heading">
            <span class="job-search-mark" aria-hidden="true"><UiIcon name="jobs" size="primary" /></span>
            <div class="min-w-0 space-y-1">
                <UiHeading as="h1" size="lg">{{ t('jobs.search.title') }}</UiHeading>
                <p v-if="savedTitle" class="text-sm text-secondary wrap-anywhere">
                    <UiLink purpose="text" :to="{ name: 'candidate.saved-searches' }">{{ t('navigation.candidate.saved-searches') }}</UiLink> · {{ savedTitle }}
                </p>
            </div>
        </div>
        <slot name="action" />
        <JobSearchBar :validation-route="validationRoute" :keyword="filters.q ?? ''" :errors="errors" :pending="pending"
            @draft="$emit('draft', $event)" @search="$emit('search', $event)" />
        <div role="group" :aria-label="t('home.search.filters')" class="job-search-quick">
            <UiButton v-for="{ field, icon } in visibleShortcuts" :key="field" :icon="icon" size="sm" variant="secondary"
                :aria-pressed="Boolean(filters[field])" @click="$emit('toggle', field)">
                {{ t(fieldLabels[field]) }}
            </UiButton>
        </div>
        <div v-if="$slots.feedback" class="job-search-feedback space-y-2"><slot name="feedback" /></div>
    </header>
</template>
