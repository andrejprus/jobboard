<script setup lang="ts">
import type { VNode } from 'vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import type { JobSection, JobSectionKey } from './sectionPresentation';

defineProps<{ sections: readonly JobSection[] }>();
defineSlots<{ [key in JobSectionKey]: () => VNode[] }>();
</script>

<template>
    <template v-for="{ key, id, label } in sections" :key="key">
        <slot v-if="key === 'company'" name="company" />
        <UiRegion v-else as="section" class="job-detail-section" :aria-labelledby="id" :data-test="id">
            <UiHeading as="h2" :id="id" tabindex="-1">{{ label }}</UiHeading>
            <slot :name="key" />
        </UiRegion>
    </template>
</template>
