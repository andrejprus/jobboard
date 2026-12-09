<script setup>
defineProps({
    as: { type: String, default: 'div' },
    direction: { type: String, default: 'column' },
    gap: { type: [Number, String], default: 4 },
    align: { type: String, default: 'stretch' },
    justify: { type: String, default: 'flex-start' },
    wrap: Boolean,
});
</script>

<template>
  <component :is="as" class="ui-stack" :style="{ '--ui-stack-direction': direction, '--ui-stack-gap': Number(gap) * 4 + 'px', '--ui-stack-align': align, '--ui-stack-justify': justify, '--ui-stack-wrap': wrap ? 'wrap' : 'nowrap' }"><slot /></component>
</template>
