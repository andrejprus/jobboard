<script setup lang="ts">
import { computed } from 'vue';
import { iconRegistry } from './registry';
import type { IconName } from './registry';

const sizes = { inline: 16, button: 18, navigation: 20, primary: 24 } as const;
type SizeRole = keyof typeof sizes;
type IconSize = SizeRole | typeof sizes[SizeRole];
const sizeRoles = Object.keys(sizes) as SizeRole[];

defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{
    name: IconName;
    size?: IconSize;
    label?: string;
}>(), { size: 'inline', label: '' });

const glyph = computed(() => Object.hasOwn(iconRegistry, props.name) ? iconRegistry[props.name] : null);
const role = computed(() => sizeRoles.find((role) => role === props.size || sizes[role] === props.size) ?? 'inline');
</script>

<template>
  <component v-if="glyph" :is="glyph" v-bind="$attrs" class="ui-icon inline-block shrink-0 align-middle"
    :data-size="role" :size="sizes[role]" color="currentColor" :stroke-width="2" focusable="false"
    :role="label ? 'img' : undefined" :aria-label="label || undefined" :aria-hidden="label ? undefined : 'true'" />
</template>
