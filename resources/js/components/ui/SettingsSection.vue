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
  <section :aria-labelledby="headingId" class="rounded-lg bg-white shadow-sm ring-1 ring-gray-900/5" data-test="settings-section">
    <div class="border-b border-gray-200 px-5 py-4">
      <h2 :id="headingId" class="text-base font-semibold text-gray-900">{{ title }}</h2>
      <p v-if="description" class="mt-1 text-sm text-gray-600">{{ description }}</p>
    </div>
    <div class="space-y-4 px-5 py-4"><slot /></div>
    <div v-if="$slots.footer" class="flex items-center justify-end gap-3 rounded-b-lg bg-gray-50 px-5 py-3" data-test="settings-footer">
      <slot name="footer" />
    </div>
  </section>
</template>
