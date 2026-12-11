<script setup>
import UiHeading from '@/components/ui/UiHeading.vue';
// Shared heading and actions for a page or an embedded section.
defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    eyebrow: { type: String, default: '' },
    as: { type: String, default: 'h1' },
});
</script>

<template>
  <header class="mb-4 flex flex-wrap items-start justify-between gap-3" data-test="page-header">
    <div class="ui-section-flow max-w-full grow wrap-anywhere">
      <div class="grid gap-1">
        <p v-if="eyebrow" class="text-xs font-semibold uppercase tracking-wide text-muted">{{ eyebrow }}</p>
        <UiHeading :as="as" :size="as === 'h1' ? 'lg' : 'md'" :class="{ 'flex items-center gap-3': $slots.leading }">
          <slot name="leading" />
          <span v-if="$slots.leading" class="min-w-0">{{ title }}</span>
          <template v-else>{{ title }}</template>
        </UiHeading>
      </div>
      <p v-if="description" class="text-sm text-secondary">{{ description }}</p>
    </div>
    <div v-if="$slots.actions" class="flex min-w-0 max-w-full flex-wrap items-center gap-2" data-test="page-actions">
      <slot name="actions" />
    </div>
  </header>
</template>
