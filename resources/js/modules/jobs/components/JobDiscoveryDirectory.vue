<script setup lang="ts">
import { computed } from 'vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import type { JobDiscoveryResponse } from '@/types/openapi.generated';
import LocationDirectory from './LocationDirectory.vue';
import JobDiscoveryBranches from './JobDiscoveryBranches.vue';

const props = defineProps<{
    data: JobDiscoveryResponse['data'];
    entry: string | null;
    localizedUrl?: string;
    continuous: boolean;
    loading: boolean;
    rootTitle: string;
}>();
defineEmits<{ page: [next: number] }>();
const geography = computed(() => props.data.root === 'countries');

const { text: t } = useLanguageStore();
const branchTitle = computed(() => {
    switch (props.data.children_kind) {
        case 'subcategories': return t('jobs.discovery.subcategories');
        case 'professions': return t('jobs.discovery.professions');
        case 'regions': return t('geography.regions');
        case 'cities': return t('geography.cities');
        case 'countries': return t('geography.countries');
        default: return props.rootTitle;
    }
});

const branchNodes = computed(() => {
    const current = props.data;
    if (current.kind === 'categories') return current.children.filter((child) => child.kind !== 'professions');
    const country = current.filters.country_code;
    return country ? current.children.map((child) => ({ ...child, country_code: child.country_code ?? country })) : current.children;
});
const directoryOnly = computed(() => geography.value && branchNodes.value.length > 0
    && branchNodes.value.every((node) => node.jobs_count === null));
const directProfessions = computed(() => props.data.kind === 'categories'
    ? props.data.children.filter((child) => child.kind === 'professions') : []);
</script>

<template>
    <p v-if="directoryOnly && !entry" class="flex min-w-0 items-center gap-2 text-sm text-secondary wrap-anywhere">
        <UiIcon name="info" decorative /> {{ t('jobs.discovery.emptyDirectory') }}
    </p>
    <section v-if="branchNodes.length || directProfessions.length" class="space-y-4" :class="{ 'location-directory': geography }">
        <LocationDirectory v-if="data.kind === 'regions'" :key="entry ?? undefined" :nodes="branchNodes" :localized-url="localizedUrl" />
        <JobDiscoveryBranches v-else :title="branchTitle" :nodes="branchNodes" :localized-url="localizedUrl" :heading="Boolean(entry) || geography" />
        <JobDiscoveryBranches :title="t('jobs.discovery.professions')" :nodes="directProfessions" :localized-url="localizedUrl" heading />
        <div v-if="!continuous && data.last_page > 1" class="space-y-2 text-center">
            <p class="text-sm text-secondary tabular-nums">{{ t('jobs.search.page', undefined, { page: data.page, total: data.last_page }) }}</p>
            <UiPagination :label="`${branchTitle} · ${t('common.ui.pagination')}`" :page="data.page" :last-page="data.last_page"
                :loading="loading" size="md" compact @update:page="$emit('page', $event)" />
        </div>
    </section>
</template>
