<script setup>
defineProps({ size: { type: String, default: 'md' }, label: { type: String, default: 'Loading' } });
</script>

<template>
  <span class="ui-spinner" :data-size="size" :role="label ? 'status' : undefined" :aria-label="label || undefined" :aria-hidden="label ? undefined : true" />
</template>
