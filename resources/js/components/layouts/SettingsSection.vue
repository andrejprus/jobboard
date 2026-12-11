<script setup>
import { useId } from 'vue';

// A titled block of a settings page: heading, short explanation, the controls (default slot)
// and a footer slot for the save button.
defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
});

const headingId = useId();
</script>

<template>
  <section :aria-labelledby="headingId" class="rounded-lg bg-surface shadow-sm ring-1 ring-subtle" data-test="settings-section">
    <div class="ui-section-flow border-b border-subtle px-5 py-4">
      <h2 :id="headingId" class="text-card-title text-strong">{{ title }}</h2>
      <p v-if="description" class="wrap-anywhere text-sm text-secondary">{{ description }}</p>
    </div>
    <div class="space-y-4 px-5 py-4"><slot /></div>
    <div v-if="$slots.footer" class="flex items-center justify-end gap-3 rounded-b-lg bg-canvas px-5 py-3" data-test="settings-footer">
      <slot name="footer" />
    </div>
  </section>
</template>
