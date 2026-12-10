<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';

defineProps<{ title: string; description?: string; icon: IconName; wide?: boolean }>();
</script>

<template>
  <UiCard class="mx-auto w-full" :class="wide ? 'max-w-2xl' : 'max-w-md'" padding="lg" aria-labelledby="auth-title">
    <div class="grid gap-5">
      <header class="grid gap-2">
        <slot name="before-title" />
        <UiIcon :name="icon" size="navigation" class="text-primary" />
        <UiHeading id="auth-title" as="h1" size="lg">{{ title }}</UiHeading>
        <p v-if="description" class="text-sm text-muted">{{ description }}</p>
      </header>
      <slot />
    </div>
    <template v-if="$slots.footer" #footer>
      <div class="text-sm text-muted"><slot name="footer" /></div>
    </template>
  </UiCard>
</template>
