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
  <component :is="as" class="ui-stack" :data-direction="direction" :data-gap="gap" :data-align="align" :data-justify="justify" :data-wrap="wrap"><slot /></component>
</template>
