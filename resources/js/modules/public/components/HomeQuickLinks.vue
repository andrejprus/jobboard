<script setup lang="ts">
import { computed } from 'vue';
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import { usePlatformUi } from '@/composables/usePlatformUi';
import { useLanguageStore } from '@/stores/language';
import type { PublicHomeResponse } from '@/types/openapi.generated';
import HomeVacancyLink from './HomeVacancyLink.vue';

const { counts, loading } = defineProps<{ counts?: PublicHomeResponse['data']['quick_counts']; loading: boolean }>();
const platform = usePlatformUi();
const { text: t } = useLanguageStore();
const shortcuts = [
    { key: 'today', label: 'jobs.search.published_within.1', icon: 'lucide:clock', query: { published_within: '1' } },
    { key: 'week', label: 'jobs.search.published_within.7', icon: 'calendar', query: { published_within: '7' } },
    { key: 'salary', label: 'jobs.search.hasSalary', icon: 'lucide:banknote', query: { has_salary: '1' } },
    { key: 'remote', label: 'jobs.card.remote', icon: 'lucide:laptop', query: { work_mode: 'remote' } },
] as const;
const visible = computed(() => shortcuts.filter(({ key }) =>
    (key !== 'salary' || platform.settings.ui_search_salary) && (loading || counts?.[key])));
</script>

<template>
    <ul v-if="visible.length" class="home-quick-links" role="list" :aria-label="t('home.search.filters')" :aria-busy="loading">
        <li v-for="item in visible" :key="item.key">
            <UiSkeleton v-if="loading" />
            <HomeVacancyLink v-else-if="counts" :shortcut="item.key" :label="t(item.label)" :count="counts[item.key]"
                :icon="item.icon" :query="item.query" />
        </li>
    </ul>
</template>
