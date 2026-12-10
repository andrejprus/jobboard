<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ code?: string | null }>();
const flags = import.meta.glob<string>('/node_modules/flag-icons/flags/4x3/*.svg', {
    eager: true,
    query: '?url&no-inline',
    import: 'default',
});

const source = computed(() => flags[`/node_modules/flag-icons/flags/4x3/${props.code?.trim().toLowerCase()}.svg`]);
</script>

<template>
    <img v-if="source" :src="source" alt="" aria-hidden="true" width="20" height="15" class="ui-country-flag">
    <slot v-else />
</template>
