<script setup lang="ts">
import { useLanguageStore } from '@/stores/language';
import type { JobDiscoveryNode } from '@/types/openapi.generated';
import { discoveryGroup } from '../utils/discoveryRoutes';

defineProps<{ node: Pick<JobDiscoveryNode, 'name' | 'jobs_count' | 'kind'> }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <span class="discovery-branch-copy">
        <span class="location-name">{{ node.name }}</span>
        <span v-if="node.jobs_count != null || discoveryGroup[node.kind] === 'countries'"
            class="discovery-branch-count" :data-active="(node.jobs_count ?? 0) > 0">
            {{ t('jobs.search.total', undefined, { count: node.jobs_count ?? 0 }) }}
        </span>
    </span>
</template>
