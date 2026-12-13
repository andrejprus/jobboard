<script setup lang="ts" generic="T extends { id: string | number }">
import type { IconName } from '@/components/icons/registry';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import { card } from '@/composables/candidateWorkspace';

defineProps<{
    title: string;
    route: string;
    action: string;
    icon: IconName;
    items?: readonly T[];
    empty: string;
    itemClass?: string;
    headingId?: string;
    variant?: 'secondary' | 'ghost';
}>();
</script>

<template>
    <section :class="card" :aria-labelledby="headingId">
        <UiRegion layout="toolbar">
            <UiHeading as="h2" :id="headingId" class="font-semibold text-strong">{{ title }}</UiHeading>
            <UiButton :to="{ name: route }" :icon="icon" :variant="variant ?? 'ghost'" size="sm">{{ action }}</UiButton>
        </UiRegion>
        <p v-if="!items?.length" class="mt-4 text-sm text-secondary">{{ empty }}</p>
        <UiRecordList v-else :items="items" class="mt-2 divide-y divide-subtle"
            :item-class="itemClass ?? 'flex flex-wrap justify-between gap-2 py-3 text-sm'" v-slot="{ item }">
            <slot :item="item" />
        </UiRecordList>
    </section>
</template>
