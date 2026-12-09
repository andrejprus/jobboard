<script setup>
defineProps({ as: { type: String, default: 'div' }, size: { type: String, default: 'lg' }, padded: { type: Boolean, default: true } });
</script>

<template>
  <component :is="as" class="ui-container" :data-size="size" :data-padded="padded"><slot /></component>
</template>
