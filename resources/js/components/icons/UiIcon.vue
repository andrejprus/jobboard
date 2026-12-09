<script setup lang="ts">
import { computed } from 'vue';
import { iconRegistry } from './registry';
import type { IconName } from './registry';

const props = withDefaults(defineProps<{
    name: IconName;
    size?: 'inline' | 'button' | 'navigation' | 'primary' | number;
    label?: string;
    strokeWidth?: number;
}>(), { size: 'inline', label: '', strokeWidth: 2 });

const glyph = computed(() => Object.hasOwn(iconRegistry, props.name) ? iconRegistry[props.name] : null);
const size = computed(() => typeof props.size === 'number' ? `${props.size}px` : `var(--ui-icon-${props.size})`);
</script>

<template>
  <component v-if="glyph" :is="glyph" class="inline-block shrink-0 align-middle"
    :style="{ inlineSize: size, blockSize: size }" :stroke-width="strokeWidth" focusable="false"
    :role="label ? 'img' : undefined" :aria-label="label || undefined" :aria-hidden="label ? undefined : 'true'" />
</template>
