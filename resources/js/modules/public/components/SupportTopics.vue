<script setup lang="ts">
import { useLanguageStore } from '@/stores/language';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import type { IconName } from '@/components/icons/registry';

defineProps<{ topics: readonly { to: string; labelKey: string; icon: IconName; detail: string }[] }>();
const { text: t } = useLanguageStore();
</script>

<template>
  <ul class="divide-y divide-subtle border-y border-subtle" role="list">
    <li v-for="item in topics" :key="item.to" class="ui-section-flow py-4">
      <UiHeading as="h2" size="sm">
        <UiButton :to="item.to" :icon="item.icon" variant="secondary">{{ t(item.labelKey) }}</UiButton>
      </UiHeading>
      <p class="text-secondary wrap-anywhere">{{ t(item.detail) }}</p>
    </li>
  </ul>
</template>
