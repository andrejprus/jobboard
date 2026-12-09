<script setup>
import { computed } from 'vue';

const props = defineProps({
    as: { type: String, default: undefined },
    tag: { type: String, default: undefined },
    size: { type: String, default: 'lg' },
    tone: { type: String, default: 'default' },
});
const heading = computed(() => props.as ?? props.tag ?? 'h2');
</script>

<template>
  <component :is="heading" class="ui-heading" :data-size="size" :data-tone="tone"><slot /></component>
</template>
