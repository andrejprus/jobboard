<script setup lang="ts">
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import { useId } from 'vue';
import UiImage from '@/components/data-display/UiImage.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiLink from '@/components/ui/UiLink.vue';
import type { IconName } from '@/components/icons/registry';
import { useLanguageStore } from '@/stores/language';
import type { JobDiscoveryNode, JobDiscoveryResponse } from '@/types/openapi.generated';
import { discoveryGroup, discoveryLink } from '../utils/discoveryRoutes';

defineProps<{
    title: string;
    nodes: JobDiscoveryNode[];
    localizedUrl?: string;
    heading?: boolean;
    searchFilters?: JobDiscoveryResponse['data']['filters'];
}>();

const language = useLanguageStore();
const { text: t } = language;
const titleId = useId();
</script>

<template>
    <section v-if="nodes.length" class="ui-section-flow" :aria-labelledby="heading ? titleId : undefined" :aria-label="heading ? undefined : title">
        <UiHeading v-if="heading" :id="titleId" as="h2">{{ title }}</UiHeading>
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" role="list">
            <li v-for="node in nodes" :key="node.kind + '-' + node.id" class="min-w-0">
                <UiLink purpose="record" variant="plain" :to="searchFilters
                    ? { name: 'jobs', query: { lang: localizedUrl, ...searchFilters, ...(node.kind === 'cities'
                        ? { country_code: node.country_code, region_id: node.region_id ?? undefined, city_id: node.id }
                        : { category_id: node.id }) } }
                    : discoveryLink(discoveryGroup[node.kind], localizedUrl, node)"
                    class="ui-surface flex h-full flex-col gap-3 rounded-lg p-4 hover:border-control">
                    <UiImage v-if="node.image" :src="node.image.url" alt="" :width="node.image.width" :height="node.image.height"
                        aspect-ratio="16/9" class="w-full" />
                    <span class="flex w-full items-start gap-3">
                        <UiCountryFlag v-if="node.country_code" :code="node.country_code" class="shrink-0" />
                        <UiIcon v-else :name="(node.icon ?? (discoveryGroup[node.kind] === 'countries' ? 'location' : 'jobs')) as IconName"
                            :size="node.icon ? 'category' : 'inline'" class="shrink-0 text-primary" />
                        <span class="min-w-0 flex-1 wrap-anywhere">
                            <span class="block font-semibold text-strong">{{ node.name }}</span>
                            <span v-if="node.jobs_count !== null" class="block text-caption text-secondary">
                                {{ t('jobs.search.total', undefined, { count: node.jobs_count }) }}
                            </span>
                            <span v-if="node.description" class="mt-1 block text-sm text-secondary">{{ node.description }}</span>
                        </span>
                        <UiIcon name="forward" class="shrink-0 text-secondary" />
                    </span>
                </UiLink>
            </li>
        </ul>
    </section>
</template>
