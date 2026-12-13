<script setup lang="ts">
import { computed } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { displayName } from '@/modules/jobs/utils/jobPresentation';
import type { PublicHomeResponse } from '@/types/openapi.generated';

type Overview = PublicHomeResponse['data'];
const props = defineProps<{ categories: Overview['categories']; cities: Overview['cities'] }>();
const hasCategories = computed(() => Boolean(props.categories.length));
const hasCities = computed(() => Boolean(props.cities.length));
const language = useLanguageStore();
const { text: t } = language;
const number = (value: number) => formatNumber(value, undefined, language.current);
const vacancies = (value: number) => t('home.jobsCount', undefined, { value1: number(value) });
const countryName = (country: string) => displayName(language.current, 'region', country);
</script>

<template>
    <div v-if="hasCategories || hasCities" class="grid items-start gap-6 border-y border-subtle py-6 lg:gap-10"
        :class="{ 'lg:grid-cols-2': hasCategories && hasCities }">
        <section v-if="hasCategories" class="ui-section-flow" aria-labelledby="home-categories">
            <UiHeading id="home-categories" as="h2">{{ t('home.categories') }}</UiHeading>
            <ul role="list" class="divide-y divide-subtle">
                <li v-for="category in categories" :key="category.id" class="py-1">
                    <UiButton :to="{ name: 'jobs', query: { category_id: category.id } }"
                        variant="ghost" class="w-full text-start">
                        <template #leading><UiIcon :name="(category.icon ?? 'category') as IconName" size="category" class="shrink-0 text-info" /></template>
                        <span class="min-w-0 flex-1 wrap-anywhere font-semibold text-strong">{{ category.name }}</span>
                        <span class="text-end text-caption text-secondary">{{ vacancies(category.jobs_count) }}</span>
                    </UiButton>
                </li>
            </ul>
        </section>

        <section v-if="hasCities" class="ui-section-flow" aria-labelledby="home-cities">
            <UiHeading id="home-cities" as="h2">{{ t('home.cities') }}</UiHeading>
            <ul role="list" class="divide-y divide-subtle">
                <li v-for="city in cities" :key="JSON.stringify([city.country, city.city_id ?? city.name])" class="py-1">
                    <UiButton :to="{ name: 'jobs', query: city.city_id
                        ? { country_code: city.country, region_id: city.region_id ?? undefined, city_id: city.city_id }
                        : { city: city.name, country: city.country } }"
                        variant="ghost" icon="location" class="w-full text-start">
                        <UiCountryFlag :code="city.country" class="shrink-0" />
                        <span class="min-w-0 flex-1 wrap-anywhere font-semibold text-strong">
                            {{ city.name }}<span class="font-normal text-muted">, {{ countryName(city.country) }}</span>
                        </span>
                        <span class="text-end text-caption text-secondary">{{ vacancies(city.jobs_count) }}</span>
                    </UiButton>
                </li>
            </ul>
        </section>
    </div>
</template>
