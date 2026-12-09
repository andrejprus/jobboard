<script setup>
defineProps({
    width: { type: String, default: '100%' },
    height: { type: String, default: '1em' },
    shape: { type: String, default: 'line' },
});
</script>

<template>
  <span class="ui-skeleton" :data-shape="shape" :style="{ width, height }" aria-hidden="true" />
</template>
