<script setup>
import { computed } from 'vue';

const props = defineProps({
    as: { type: String, default: undefined },
    tag: { type: String, default: undefined },
    size: { type: String, default: undefined },
    tone: { type: String, default: 'default' },
});
const heading = computed(() => props.as ?? props.tag ?? 'h2');
const defaultSizes = { h1: 'lg', h2: 'md', h3: 'sm', h4: 'sm', h5: 'sm', h6: 'sm' };
const size = computed(() => props.size ?? defaultSizes[heading.value] ?? 'md');
</script>

<template>
  <component :is="heading" class="ui-heading" :data-size="size" :data-tone="tone"><slot /></component>
</template>
