<script setup lang="ts">
import { computed } from 'vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';

const props = defineProps<{ name: string; statusKey: string }>();
const styles: Readonly<Record<string, { tone: string; icon: IconName }>> = {
    submitted: { tone: 'info', icon: 'documents' },
    reviewing: { tone: 'info', icon: 'view' },
    shortlisted: { tone: 'success', icon: 'favorites' },
    interview: { tone: 'info', icon: 'interview' },
    offer: { tone: 'warning', icon: 'send' },
    offer_accepted: { tone: 'success', icon: 'confirm' },
    hired: { tone: 'success', icon: 'success' },
    rejected: { tone: 'danger', icon: 'error' },
    closed: { tone: 'neutral', icon: 'archive' },
    withdrawn: { tone: 'neutral', icon: 'back' },
};
const appearance = computed(() => styles[props.statusKey] ?? { tone: 'neutral', icon: 'ats' as const });
</script>

<template>
  <UiBadge :variant="appearance.tone" :data-stage="statusKey" class="max-w-full wrap-anywhere">
    <UiIcon :name="appearance.icon" size="inline" />{{ name }}
  </UiBadge>
</template>
