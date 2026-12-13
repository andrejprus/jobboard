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

const props = defineProps<{
    title: string;
    nodes: JobDiscoveryNode[];
    localizedUrl?: string;
    heading?: boolean;
    searchFilters?: JobDiscoveryResponse['data']['filters'];
}>();

const { text: t } = useLanguageStore();
const titleId = useId();

function branchLink(node: JobDiscoveryNode) {
    const { searchFilters, localizedUrl } = props;
    if (!searchFilters) return discoveryLink(discoveryGroup[node.kind], localizedUrl, node);

    const filter = node.kind === 'cities'
        ? { country_code: node.country_code, region_id: node.region_id ?? undefined, city_id: node.id }
        : { category_id: node.id };
    return { name: 'jobs', query: { lang: localizedUrl, ...searchFilters, ...filter } };
}

function branchIcon(node: JobDiscoveryNode): IconName {
    return node.icon as IconName || (discoveryGroup[node.kind] === 'countries' ? 'location' : 'jobs');
}
</script>

<template>
    <section v-if="nodes.length" class="ui-section-flow" :aria-labelledby="heading ? titleId : undefined" :aria-label="heading ? undefined : title">
        <UiHeading v-if="heading" :id="titleId" as="h2">{{ title }}</UiHeading>
        <ul v-if="nodes.length > 100 && nodes[0].kind === 'cities'" class="location-index grid sm:grid-cols-2 lg:grid-cols-3" role="list">
            <li v-for="node in nodes" :key="node.id">
                <UiLink purpose="record" class="discovery-branch" :to="branchLink(node)">{{ node.name }}</UiLink>
                <span v-if="node.jobs_count" class="ms-2 text-sm text-secondary">{{ t('jobs.search.total', undefined, { count: node.jobs_count }) }}</span>
                <p v-if="node.description" class="text-sm text-secondary">{{ node.description }}</p>
            </li>
        </ul>
        <ul v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" role="list">
            <li v-for="node in nodes" :key="node.kind + '-' + node.id" class="min-w-0">
                <UiLink purpose="record" variant="plain" :to="branchLink(node)"
                    class="discovery-branch ui-surface flex h-full flex-col justify-center gap-3 rounded-lg p-4 hover:border-control">
                    <UiImage v-if="node.image" :src="node.image.url" alt="" :width="node.image.width" :height="node.image.height"
                        aspect-ratio="16/9" class="w-full" />
                    <span class="discovery-branch-row">
                        <UiCountryFlag :code="node.country_code">
                            <UiIcon :name="branchIcon(node)" :size="discoveryGroup[node.kind] === 'countries' ? 'navigation' : 'category'"
                                class="text-primary" decorative />
                        </UiCountryFlag>
                        <span class="discovery-branch-copy">
                            <span class="font-semibold text-strong">{{ node.name }}</span>
                            <span v-if="node.jobs_count !== null" class="discovery-branch-count text-caption text-secondary tabular-nums">
                                {{ t('jobs.search.total', undefined, { count: node.jobs_count }) }}
                            </span>
                        </span>
                        <UiIcon name="forward" class="text-secondary rtl:rotate-180" decorative />
                    </span>
                    <span v-if="node.description" class="block text-sm text-secondary wrap-anywhere">{{ node.description }}</span>
                </UiLink>
            </li>
        </ul>
    </section>
</template>
