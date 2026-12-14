<script setup>
import { useId } from 'vue';
import UiIcon from '../icons/UiIcon.vue';

// A titled block of a settings page: heading, short explanation, the controls (default slot)
// and a footer slot for the save button.
defineProps({
    icon: String,
    title: { type: String, required: true },
    description: { type: String, default: '' },
});

const headingId = useId();
</script>

<template>
  <section :aria-labelledby="headingId" class="ui-settings-section" data-test="settings-section">
    <div class="ui-settings-heading">
      <h2 :id="headingId" class="ui-editor-heading"><UiIcon v-if="icon" :name="icon" decorative />{{ title }}</h2>
      <p v-if="description" class="wrap-anywhere text-sm text-secondary">{{ description }}</p>
    </div>
    <div class="ui-settings-body space-y-4"><slot /></div>
    <div v-if="$slots.footer" class="ui-editor-actions" data-test="settings-footer">
      <slot name="footer" />
    </div>
  </section>
</template>
