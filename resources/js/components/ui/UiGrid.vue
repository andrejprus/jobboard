<script setup>
defineProps({
    as: { type: String, default: 'div' },
    columns: { type: Number, default: 3 },
    gap: { type: Number, default: 4 },
    minWidth: { type: String, default: '12rem' },
});
</script>

<template>
  <component :is="as" class="ui-grid" :data-columns="Math.min(6, Math.max(1, Math.trunc(columns)))" :data-gap="gap" :data-min-width="minWidth"><slot /></component>
</template>
