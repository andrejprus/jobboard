<script setup lang="ts">
import { useId } from 'vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { formatNumber } from '@/localization/format';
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
    <section v-if="nodes.length" class="space-y-3" :aria-labelledby="heading ? titleId : undefined" :aria-label="heading ? undefined : title">
        <UiHeading v-if="heading" :id="titleId" as="h2">{{ title }}</UiHeading>
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" role="list">
            <li v-for="node in nodes" :key="node.id" class="min-w-0">
                <RouterLink :to="searchFilters
                    ? { name: 'jobs', query: { ...searchFilters, category_id: node.id } }
                    : discoveryLink(discoveryGroup[node.kind], localizedUrl, node)"
                    class="ui-surface flex h-full items-start gap-3 rounded-lg p-4 hover:border-control">
                    <UiIcon :name="discoveryGroup[node.kind] === 'countries' ? 'location' : 'jobs'" class="mt-1 shrink-0 text-primary" />
                    <span class="min-w-0 flex-1 wrap-anywhere">
                        <span class="block font-semibold text-strong">{{ node.name }}</span>
                        <span v-if="node.jobs_count !== null" class="block text-caption text-secondary">
                            {{ t('jobs.search.total', undefined, { count: formatNumber(node.jobs_count, {}, language.current) }) }}
                        </span>
                        <span v-if="node.description" class="mt-1 block text-sm text-secondary">{{ node.description }}</span>
                    </span>
                    <UiIcon name="forward" class="mt-1 shrink-0 text-secondary" />
                </RouterLink>
            </li>
        </ul>
    </section>
</template>
