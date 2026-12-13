<script setup lang="ts">
import { computed, shallowRef, watch } from 'vue';
import { useRouter } from 'vue-router';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiForm from '@/components/forms/UiForm.vue';
import LocationSearchField from '@/components/geography/LocationSearchField.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';
import UiButton from '@/components/ui/UiButton.vue';
import type { CityScope, Place } from '@/modules/geography/searchPlaces';
import { useLanguageStore } from '@/stores/language';
import type { JobDiscoveryNode } from '@/types/openapi.generated';
import { discoveryLink } from '../utils/discoveryRoutes';

const props = defineProps<{
    title: string;
    node?: JobDiscoveryNode;
    hierarchy: JobDiscoveryNode[];
    locale?: string;
    geography: boolean;
    showJobs: boolean;
    jobsCount?: number | null;
    placeCount?: number;
    jobSearch: Record<string, number | string | undefined>;
}>();
const router = useRouter();
const language = useLanguageStore();
const { text: t } = language;
const regional = computed(() => props.node?.kind === 'regions');
const place = shallowRef<Place | null>(null);
const kinds = { country: 'countries', region: 'regions', city: 'cities' } as const;
const country = computed(() => props.hierarchy.find(({ kind }) => kind === 'countries'));
const scope = computed<CityScope | undefined>(() => {
    const parent = country.value;
    if (!parent?.country_code) return;
    const region = props.hierarchy.find(({ kind }) => kind === 'regions');
    return {
        country: { code: parent.country_code, name: parent.name },
        region: region ? { id: region.id, name: region.name } : undefined,
    };
});
const scopeKey = computed(() => [props.node?.kind, props.node?.id].join('-'));
watch(scopeKey, () => { place.value = null; });

function openPlace() {
    const selected = place.value;
    if (selected) void router.push(discoveryLink('countries', props.locale, { id: selected.id, kind: kinds[selected.kind] }));
}
</script>

<template>
    <div class="discovery-intro" :class="{ 'location-search-panel': geography, 'region-heading': regional }">
        <img v-if="regional" class="region-map" src="/pwa/region-map.svg" alt="" width="640" height="220" />
        <PageHeader class="discovery-heading" :title="title" :description="node?.description ?? ''"
            :eyebrow="node?.kind === 'regions' || node?.kind === 'cities' ? country?.name : undefined">
            <template v-if="country?.country_code || node?.icon" #leading>
                <UiCountryFlag v-if="country?.country_code" :code="country.country_code" />
                <UiIcon v-else-if="node?.icon" :name="node.icon as IconName" size="category" class="text-primary" decorative />
            </template>
            <template v-if="showJobs && !regional" #actions>
                <UiButton icon="jobs" :to="{ name: 'jobs', query: jobSearch }">{{ t('navigation.browseJobs') }}</UiButton>
            </template>
        </PageHeader>
        <div v-if="regional" class="region-facts">
            <span><UiIcon name="location" size="inline" />{{ t('geography.citiesCount', undefined, { count: placeCount ?? 0 }) }}</span>
            <span><UiIcon name="jobs" size="inline" />{{ t('jobs.search.total', undefined, { count: jobsCount ?? 0 }) }}</span>
        </div>
        <div v-if="geography" :class="{ 'region-search': regional }">
            <UiForm :key="scopeKey" class="discovery-location-search w-full min-w-0" @submit="openPlace">
                <LocationSearchField v-model="place" :scope="scope">
                    <template #actions>
                        <UiButton type="submit" icon="forward" :disabled="!place">{{ t('common.ui.open') }}</UiButton>
                    </template>
                </LocationSearchField>
            </UiForm>
            <template v-if="regional">
                <slot />
                <UiButton v-if="showJobs" icon="jobs" :to="{ name: 'jobs', query: jobSearch }">{{ t('navigation.browseJobs') }}</UiButton>
            </template>
        </div>
    </div>
    <slot v-if="!regional" />
</template>
