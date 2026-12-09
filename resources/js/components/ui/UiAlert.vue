<script setup>
import UiButton from './UiButton.vue';

defineProps({
    variant: { type: String, default: 'info' },
    title: { type: String, default: '' },
    message: { type: String, default: '' },
    dismissible: Boolean,
    dismissLabel: { type: String, default: 'Dismiss' },
    announce: Boolean,
});
defineEmits(['dismiss']);
</script>

<template>
  <div class="ui-alert" :data-tone="variant" :role="announce ? (variant === 'danger' ? 'alert' : 'status') : undefined">
    <slot name="icon" />
    <div class="ui-alert-content">
      <p v-if="title" class="ui-alert-title">{{ title }}</p>
      <slot>{{ message }}</slot>
      <slot name="actions" />
    </div>
    <UiButton v-if="dismissible" variant="ghost" size="sm" @click="$emit('dismiss')">{{ dismissLabel }}</UiButton>
  </div>
</template>
