<script setup lang="ts">
import { computed } from 'vue';
import { iconRegistry } from './registry';
import type { IconName } from './registry';

const sizes = { 16: 'inline', 18: 'button', 20: 'navigation', 24: 'primary' } as const;
type IconSize = keyof typeof sizes | typeof sizes[keyof typeof sizes];

const props = withDefaults(defineProps<{
    name: IconName;
    size?: IconSize;
    label?: string;
    strokeWidth?: number;
}>(), { size: 'inline', label: '', strokeWidth: 2 });

const glyph = computed(() => Object.hasOwn(iconRegistry, props.name) ? iconRegistry[props.name] : null);
const size = computed(() => typeof props.size === 'number'
    ? sizes[props.size] ?? 'inline' : props.size);
</script>

<template>
  <component v-if="glyph" :is="glyph" class="ui-icon inline-block shrink-0 align-middle"
    :data-size="size" :stroke-width="strokeWidth" focusable="false"
    :role="label ? 'img' : undefined" :aria-label="label || undefined" :aria-hidden="label ? undefined : 'true'" />
</template>
