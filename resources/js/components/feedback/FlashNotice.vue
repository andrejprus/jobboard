<script setup>
import { defaults } from '../copy';

// The dismissible notice area at the top of a page. The live region is always in the DOM (screen
// readers only announce changes inside regions that already exist), the notices come and go.
//   notices: [{ id, type: 'info' | 'success' | 'warning' | 'error', message }]  (the flash store's items)
defineProps({
    notices: { type: Array, default: () => [] },
    label: { type: String, default: defaults.notificationsRegion },
    dismissLabel: { type: String, default: defaults.dismiss },
});

defineEmits(['dismiss']);

const tone = {
    info: 'bg-info-surface text-info ring-blue-200',
    success: 'bg-success-surface text-success ring-green-200',
    warning: 'bg-warning-surface text-warning ring-amber-200',
    error: 'bg-danger-surface text-danger ring-red-200',
};
</script>

<template>
  <div role="region" :aria-label="label" aria-live="polite" class="space-y-2" data-test="flash-notice">
    <div
      v-for="notice in notices"
      :key="notice.id"
      :role="notice.type === 'error' ? 'alert' : 'status'"
      class="flex items-start justify-between gap-3 rounded-md px-4 py-3 text-sm ring-1 ring-inset"
      :class="tone[notice.type] ?? tone.info"
      :data-type="notice.type"
      data-test="flash-item"
    >
      <p class="min-w-0">{{ notice.message }}</p>
      <button type="button" class="-m-1 shrink-0 rounded p-1 hover:bg-black/5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-current" :aria-label="dismissLabel" data-test="flash-dismiss" @click="$emit('dismiss', notice.id)">
        <span aria-hidden="true">&times;</span>
      </button>
    </div>
  </div>
</template>
