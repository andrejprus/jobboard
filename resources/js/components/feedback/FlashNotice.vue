<script setup>
import { useLanguageStore } from '@/stores/language';
import { useComponentCopy } from '../copy';
import UiIcon from '../icons/UiIcon.vue';
import UiIconButton from '../ui/UiIconButton.vue';
import UiAlert from './UiAlert.vue';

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
    success: 'success',
    warning: 'warning',
    error: 'danger',
};
const defaults = useComponentCopy();
const { text } = useLanguageStore();
</script>

<template>
  <div role="region" :aria-label="label ?? defaults.notificationsRegion" aria-live="polite" class="space-y-2" data-test="flash-notice">
    <UiAlert
      v-for="notice in notices"
      :key="notice.id"
      :variant="tone[notice.type] ?? 'info'"
      :data-type="notice.type"
      announce
      data-test="flash-item"
    >
      <p>{{ notice.translate ? text(notice.message) : notice.message }}</p>
      <template #dismiss>
        <UiIconButton variant="ghost" size="sm" class="ui-alert-dismiss" :label="dismissLabel ?? defaults.dismiss"
          data-test="flash-dismiss" @click="$emit('dismiss', notice.id)">
          <UiIcon name="close" />
        </UiIconButton>
      </template>
    </UiAlert>
  </div>
</template>
