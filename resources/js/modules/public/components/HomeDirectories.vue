<script setup lang="ts">
import { computed } from 'vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import type { IconName } from '@/components/icons/registry';
import { useLanguageStore } from '@/stores/language';
import { displayName } from '@/modules/jobs/utils/jobPresentation';
import type { PublicHomeResponse } from '@/types/openapi.generated';
import HomeVacancyLink from './HomeVacancyLink.vue';

type Overview = PublicHomeResponse['data'];
const { categories, cities, professions = [] } = defineProps<{
    categories: Overview['categories'];
    cities: Overview['cities'];
    professions?: Overview['popular_professions'];
}>();
const language = useLanguageStore();
const { text: t } = language;
const groups = computed(() => [
    {
        id: 'home-categories', title: t('home.categories'),
        entries: categories.map(row => ({
            key: row.id, label: row.name, count: row.jobs_count, icon: (row.icon ?? 'category') as IconName,
            query: { category_id: row.id }, category: true,
        })),
    },
    {
        id: 'home-professions', title: t('jobs.discovery.popularProfessions'),
        entries: professions.map(row => ({
            key: row.id, label: row.name, count: row.jobs_count, icon: 'briefcase' as const,
            query: { profession_id: row.id },
        })),
    },
    {
        id: 'home-cities', title: t('home.cities'),
        entries: cities.map(city => ({
            key: city.country + ':' + (city.city_id ?? city.name),
            label: city.name + ', ' + displayName(language.current, 'region', city.country),
            count: city.jobs_count, country: city.country, icon: 'location' as const,
            query: city.city_id
                ? { country_code: city.country, region_id: city.region_id ?? undefined, city_id: city.city_id }
                : { city: city.name, country: city.country },
        })),
    },
].filter(group => group.entries.length));
</script>

<template>
    <div v-if="groups.length" class="home-directories">
        <UiCard v-for="group in groups" :key="group.id" variant="surface" :aria-labelledby="group.id">
            <UiHeading :id="group.id" as="h2">{{ group.title }}</UiHeading>
            <ul class="home-discovery-list" role="list">
                <li v-for="{ key, ...entry } in group.entries" :key="key">
                    <HomeVacancyLink v-bind="entry" />
                </li>
            </ul>
        </UiCard>
    </div>
</template>
