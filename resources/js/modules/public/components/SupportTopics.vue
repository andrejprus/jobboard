<script setup lang="ts">
import { useLanguageStore } from '@/stores/language';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';
import type { PageName } from '@/router/pagePath';

export type SupportTopic = { route: PageName; labelKey: string; icon: IconName; detail: string };
defineProps<{ topics: readonly SupportTopic[]; compact?: boolean }>();
const { text: t } = useLanguageStore();
</script>

<template>
  <ul class="support-topics" :class="{ 'support-topics-compact': compact }" role="list">
    <li v-for="item in topics" :key="item.route" class="support-topic">
      <UiHeading :as="compact ? 'h3' : 'h2'" size="sm">
        <UiButton :to="{ name: item.route }" :icon="item.icon" variant="ghost" :aria-describedby="`support-detail-${item.route}`">
          <span>{{ t(item.labelKey) }}</span>
          <template #trailing><UiIcon name="lucide:arrow-right" size="button" /></template>
        </UiButton>
      </UiHeading>
      <p :id="`support-detail-${item.route}`">{{ t(item.detail) }}</p>
    </li>
  </ul>
</template>
