<script setup lang="ts">
import { useId } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';
import UiAccordion from './UiAccordion.vue';
import UiCard from './UiCard.vue';
import UiHeading from './UiHeading.vue';

defineProps<{
    title: string;
    icon: IconName;
    items: { id: string; label: string; content: string }[];
}>();
const expanded = defineModel<string[]>({ default: () => [] });
const headingId = useId();
</script>

<template>
  <UiCard variant="surface" class="faq-group" :aria-labelledby="headingId">
    <UiHeading as="h2" :id="headingId" class="faq-group-title">
      <span class="faq-group-icon"><UiIcon :name="icon" size="navigation" /></span>
      <span class="min-w-0 flex-1 wrap-anywhere">{{ title }}</span>
      <span class="faq-count" aria-hidden="true">{{ items.length }}</span>
    </UiHeading>
    <UiAccordion v-model="expanded" :items="items" multiple questions />
    <slot />
  </UiCard>
</template>
