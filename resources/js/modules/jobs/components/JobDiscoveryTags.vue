<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';

defineProps<{
    headingId: string;
    title: string;
    kind: 'professions' | 'skills';
    links: { id: number; label: string; to: RouteLocationRaw }[];
}>();
</script>

<template>
    <section v-if="links.length" :aria-labelledby="headingId" class="ui-section-flow">
        <UiHeading :id="headingId" as="h2">{{ title }}</UiHeading>
        <ul class="flex flex-wrap gap-2" role="list">
            <li v-for="link in links" :key="link.id" :class="{ 'min-w-0': kind === 'professions' }">
                <UiButton :icon="kind === 'professions' ? 'jobs' : 'skills'" variant="secondary" size="sm" :to="link.to">
                    {{ link.label }}
                </UiButton>
            </li>
        </ul>
    </section>
</template>
