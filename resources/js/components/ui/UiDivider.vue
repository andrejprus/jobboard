<script setup>
defineProps({ orientation: { type: String, default: 'horizontal' }, decorative: Boolean });
</script>

<template>
  <span class="ui-divider" :data-orientation="orientation" :role="decorative ? undefined : 'separator'" :aria-orientation="decorative ? undefined : orientation" :aria-hidden="decorative || undefined" />
</template>
