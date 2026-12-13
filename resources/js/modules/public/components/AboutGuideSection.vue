<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import type { IconName } from '@/components/icons/registry';

defineProps<{ headingId: string; icon: IconName; title: string; description: string }>();
</script>

<template>
    <section :aria-labelledby="headingId">
        <UiHeading as="h2" :id="headingId"><UiIcon :name="icon" size="primary" />{{ title }}</UiHeading>
        <p>{{ description }}</p>
        <slot />
    </section>
</template>
