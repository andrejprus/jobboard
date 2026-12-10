<script setup>
import { useLanguageStore } from '@/stores/language';
import { useComponentCopy } from '../copy';
import UiIcon from '../icons/UiIcon.vue';

// The dismissible notice area at the top of a page. The live region is always in the DOM (screen
// readers only announce changes inside regions that already exist), the notices come and go.
//   notices: [{ id, type, message, translate }] (the flash store's items)
defineProps({
    notices: { type: Array, default: () => [] },
    label: { type: String, default: undefined },
    dismissLabel: { type: String, default: undefined },
});

defineEmits(['dismiss']);

const tone = {
    info: 'bg-info-surface text-info ring-info-line',
    success: 'bg-success-surface text-success ring-success-line',
    warning: 'bg-warning-surface text-warning ring-warning-line',
    error: 'bg-danger-surface text-danger ring-danger-line',
};
const defaults = useComponentCopy();
const { text } = useLanguageStore();
</script>

<template>
  <div role="region" :aria-label="label ?? defaults.notificationsRegion" aria-live="polite" class="space-y-2" data-test="flash-notice">
    <div
      v-for="notice in notices"
      :key="notice.id"
      :role="notice.type === 'error' ? 'alert' : 'status'"
      class="flex items-start justify-between gap-3 rounded-md px-4 py-3 text-sm ring-1 ring-inset"
      :class="tone[notice.type] ?? tone.info"
      :data-type="notice.type"
      data-test="flash-item"
    >
      <p class="min-w-0">{{ notice.translate ? text(notice.message) : notice.message }}</p>
      <button type="button" class="-m-1 shrink-0 rounded p-1 hover:bg-surface-muted focus-visible:outline focus-visible:outline-2 focus-visible:outline-current" :aria-label="dismissLabel ?? defaults.dismiss" data-test="flash-dismiss" @click="$emit('dismiss', notice.id)">
        <UiIcon name="close" />
      </button>
    </div>
  </div>
</template>
