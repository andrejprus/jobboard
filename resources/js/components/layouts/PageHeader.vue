<script setup>
import UiHeading from '@/components/ui/UiHeading.vue';
// The heading block every page of every audience starts with: one <h1>, optional eyebrow
// (section name) and description, and an `actions` slot for the page's primary buttons.
defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    eyebrow: { type: String, default: '' },
});
</script>

<template>
  <header class="mb-6 flex flex-wrap items-start justify-between gap-4" data-test="page-header">
    <div class="min-w-0 max-w-full wrap-anywhere">
      <p v-if="eyebrow" class="text-xs font-semibold uppercase tracking-wide text-muted">{{ eyebrow }}</p>
      <UiHeading as="h1" size="lg">{{ title }}</UiHeading>
      <p v-if="description" class="mt-1 max-w-3xl text-sm text-secondary">{{ description }}</p>
    </div>
    <div v-if="$slots.actions" class="flex min-w-0 max-w-full flex-wrap items-center gap-2" data-test="page-actions">
      <slot name="actions" />
    </div>
  </header>
</template>
