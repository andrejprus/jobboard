<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';

defineProps<{ title: string; description?: string; icon: IconName; standalone?: boolean }>();
</script>

<template>
  <UiCard class="w-full min-w-0 auth-panel" :class="{ 'auth-panel-standalone': standalone }" padding="lg" aria-labelledby="auth-title">
    <div class="auth-panel-content grid">
      <header class="auth-panel-heading grid min-w-0">
        <slot name="before-title" />
        <div class="auth-panel-title flex min-w-0 items-center gap-3">
          <span class="auth-panel-icon"><UiIcon :name="icon" size="primary" /></span>
          <UiHeading id="auth-title" as="h1" size="lg" class="min-w-0 wrap-anywhere">{{ title }}</UiHeading>
        </div>
        <p v-if="description" class="text-muted">{{ description }}</p>
      </header>
      <slot />
    </div>
    <template v-if="$slots.footer" #footer>
      <div class="text-sm text-muted"><slot name="footer" /></div>
    </template>
  </UiCard>
</template>
