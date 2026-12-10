<script setup>
defineProps({
    variant: { type: String, default: 'neutral' },
    size: { type: String, default: 'md' },
    dot: Boolean,
});
</script>

<template>
  <span class="ui-badge" :data-tone="variant" :data-size="size">
    <span v-if="dot" class="ui-badge-dot" aria-hidden="true" />
    <slot />
  </span>
</template>
