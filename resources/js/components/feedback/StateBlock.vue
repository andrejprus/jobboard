<script setup>
import { computed } from 'vue';
import { defaults } from '../copy';

// The loading / empty / error block of a page or panel.
//   state: 'loading' (polite live region), 'empty', 'error' (alert, with an optional retry button)
// `title` and `message` default to neutral English; pass the audience's own wording.
// The default slot replaces the message, the `action` slot replaces the retry button.
const props = defineProps({
    state: { type: String, default: 'empty', validator: (value) => ['loading', 'empty', 'error'].includes(value) },
    title: { type: String, default: '' },
    message: { type: String, default: '' },
    actionLabel: { type: String, default: '' },
});

defineEmits(['action']);

const heading = computed(() => props.title || { loading: defaults.loading, empty: defaults.emptyTitle, error: defaults.errorTitle }[props.state]);
</script>

<template>
  <div
    class="rounded-lg border border-dashed border-control bg-surface px-6 py-10 text-center"
    :class="{ 'border-red-200 bg-danger-surface': state === 'error' }"
    :role="state === 'error' ? 'alert' : state === 'loading' ? 'status' : undefined"
    :aria-live="state === 'loading' ? 'polite' : undefined"
    :aria-busy="state === 'loading' ? 'true' : undefined"
    :data-state="state"
    data-test="state-block"
  >
    <div v-if="state === 'loading'" class="mx-auto mb-3 h-6 w-6 animate-spin rounded-full border-2 border-control border-t-primary-600" aria-hidden="true" />
    <p class="text-sm font-semibold" :class="state === 'error' ? 'text-danger' : 'text-strong'" data-test="state-title">{{ heading }}</p>
    <div v-if="$slots.default || message" class="mx-auto mt-1 max-w-md text-sm" :class="state === 'error' ? 'text-danger' : 'text-secondary'" data-test="state-message">
      <slot>{{ message }}</slot>
    </div>
    <div v-if="$slots.action || actionLabel" class="mt-4">
      <slot name="action">
        <button type="button" class="rounded-md bg-surface px-3 py-1.5 text-sm font-semibold text-strong shadow-sm ring-1 ring-inset ring-control hover:bg-canvas" data-test="state-action" @click="$emit('action')">{{ actionLabel }}</button>
      </slot>
    </div>
  </div>
</template>
