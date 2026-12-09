<script setup>
defineProps({
    as: { type: String, default: 'div' },
    columns: { type: Number, default: 3 },
    gap: { type: Number, default: 4 },
    minWidth: { type: String, default: '12rem' },
});
</script>

<template>
  <component :is="as" class="ui-grid" :style="{ '--ui-grid-columns': Math.max(1, columns), '--ui-grid-gap': Math.max(0, gap) * 4 + 'px', '--ui-grid-min-width': minWidth }"><slot /></component>
</template>
