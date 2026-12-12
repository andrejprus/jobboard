<script setup lang="ts">
import { computed, shallowRef, watch } from 'vue';
import type { Component } from 'vue';
import { fillableIcons, iconRegistry, immediateIcons, type IconName } from './registry';
import { iconSizeRole, iconSizes, type IconSize } from './sizes';

type Tone = 'currentColor' | 'primary' | 'success' | 'warning' | 'danger' | 'info';
type Selection = { glyph: Component; solid: boolean };

defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{
    name: IconName;
    size?: IconSize;
    stroke?: number;
    variant?: 'outline' | 'filled';
    color?: Tone;
    title?: string;
    label?: string;
    decorative?: boolean;
    loading?: boolean;
    disabled?: boolean;
}>(), { size: 'inline', stroke: 2, color: 'currentColor', decorative: undefined });

const role = computed(() => iconSizeRole(props.size));
const stroke = computed(() => Number.isFinite(props.stroke) ? Math.min(3, Math.max(1, props.stroke)) : 2);
const accessibleName = computed(() => props.decorative ? undefined : props.label?.trim() || props.title?.trim());
const tones: readonly Tone[] = ['primary', 'success', 'warning', 'danger', 'info'];
const color = computed(() => tones.includes(props.color) ? `var(--ui-color-${props.color})` : 'currentColor');
const silhouettes: ReadonlySet<Component> = new Set(Object.values(fillableIcons));
const local = computed<Selection | null>(() => {
    if (props.loading) return { glyph: iconRegistry.loading, solid: false };
    if (Object.hasOwn(iconRegistry, props.name)) {
        return { glyph: iconRegistry[props.name as keyof typeof iconRegistry], solid: false };
    }
    if (Object.hasOwn(immediateIcons, props.name)) {
        return { glyph: immediateIcons[props.name as keyof typeof immediateIcons], solid: false };
    }
    if (typeof props.name === 'string' && props.name.startsWith('lucide:') && props.name.endsWith('-filled')) {
        const key = props.name.slice(7, -7);
        if (Object.hasOwn(fillableIcons, key)) {
            return { glyph: fillableIcons[key as keyof typeof fillableIcons], solid: true };
        }
    }
    return null;
});

const requested = computed(() => {
    if (local.value || typeof props.name !== 'string' || props.name.length > 100) return null;
    return /^(?:(?:lucide|tabler):)?[a-z0-9]+(?:-[a-z0-9]+)*$/u.test(props.name) ? props.name : null;
});
const deferred = shallowRef<Selection | null>(null);
watch(requested, async (code, _, onCleanup) => {
    deferred.value = null;
    if (!code) return;
    let current = true;
    onCleanup(() => { current = false; });
    try {
        if (code.includes(':')) {
            const { loadIcon } = await import('virtual:lucide-icon-loader');
            const selection = await loadIcon(code);
            if (current) deferred.value = selection;
        } else {
            const { extraIcons } = await import('./extraRegistry');
            if (current && Object.hasOwn(extraIcons, code)) {
                deferred.value = { glyph: extraIcons[code as keyof typeof extraIcons], solid: false };
            }
        }
    } catch {
        if (current) deferred.value = { glyph: iconRegistry.help, solid: false };
    }
}, { immediate: true });

const selected = computed(() => local.value ?? deferred.value);
const fill = computed(() => {
    const solid = props.variant ? props.variant === 'filled' : selected.value?.solid;
    return solid && selected.value && silhouettes.has(selected.value.glyph) ? color.value : 'none';
});
</script>

<template>
  <component v-if="selected" :is="selected.glyph" v-bind="$attrs" class="ui-icon inline-block shrink-0 align-middle"
    :class="{ 'motion-safe:animate-spin': loading, 'opacity-50': disabled }" :data-size="role"
    :size="iconSizes[role]" :width="iconSizes[role]" :height="iconSizes[role]" :color="color" :stroke-width="stroke"
    :fill="fill" focusable="false" :role="accessibleName ? 'img' : undefined" :aria-label="accessibleName"
    :aria-hidden="accessibleName ? undefined : 'true'" :aria-busy="loading || undefined"
    :aria-disabled="disabled || undefined">
    <title v-if="title && !decorative">{{ title }}</title>
  </component>
  <span v-else-if="requested" v-bind="$attrs" class="ui-icon inline-block shrink-0 align-middle"
    :data-size="role" aria-hidden="true" />
</template>
