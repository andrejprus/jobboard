<script setup lang="ts">
import { computed, shallowRef, watch } from 'vue';
import type { Component } from 'vue';
import { filledIcons, iconRegistry, immediateTablerIcons } from './registry';
import type { IconName } from './registry';
import { iconSizeRole, iconSizes } from './sizes';
import type { IconSize } from './sizes';

type Tone = 'currentColor' | 'primary' | 'success' | 'warning' | 'danger' | 'info';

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
const accessibleName = computed(() => props.decorative ? undefined : props.label || props.title);
const tones: readonly Tone[] = ['primary', 'success', 'warning', 'danger', 'info'];
const color = computed(() => tones.includes(props.color) ? `var(--ui-color-${props.color})` : 'currentColor');
const localGlyph = computed(() => {
    if (props.loading) return iconRegistry.loading;
    if (Object.hasOwn(immediateTablerIcons, props.name)) return immediateTablerIcons[props.name as keyof typeof immediateTablerIcons];
    if (!Object.hasOwn(iconRegistry, props.name)) return null;
    const name = props.name as keyof typeof iconRegistry;
    return (props.variant === 'filled' ? filledIcons[name] : null) ?? iconRegistry[name];
});
const lazyGlyph = shallowRef<Component | null>(null);
const lazyCode = computed(() => {
    if (props.loading || (props.variant !== 'filled' && Object.hasOwn(immediateTablerIcons, props.name))) return null;
    if (Object.hasOwn(iconRegistry, props.name)) {
        const semantic = props.name as keyof typeof iconRegistry;
        return props.variant === 'filled' && !filledIcons[semantic] ? semantic : null;
    }
    if (/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(props.name)) return props.name;
    if (!/^tabler:[a-z0-9]+(?:-[a-z0-9]+)*$/.test(props.name)) return null;
    const outline = props.name.replace(/-filled$/, '');
    return props.variant === 'outline' ? outline
        : props.variant === 'filled' ? `${outline}-filled` : props.name;
});

watch(lazyCode, (code, _, onCleanup) => {
    lazyGlyph.value = null;
    if (!code) return;
    const fallback = props.variant === 'filled' && code !== props.name ? props.name : null;
    let current = true;
    onCleanup(() => { current = false; });
    const filled = props.variant === 'filled';
    const load = async () => {
        if (code.startsWith('tabler:')) {
            const { loadIcon } = await import('virtual:tabler-icon-loader');
            return await loadIcon(code) ?? (fallback ? await loadIcon(fallback) : null);
        }
        if (filled) {
            const { loadFilled } = await import('virtual:tabler-icon-loader');
            const alternate = await loadFilled(code);
            if (alternate) return alternate;
        }
        const { extraIcons } = await import('./extraRegistry');
        return Object.hasOwn(extraIcons, code) ? extraIcons[code as keyof typeof extraIcons] : null;
    };
    void load().then((icon) => {
        if (current) lazyGlyph.value = icon;
    }).catch(() => {
        if (current) lazyGlyph.value = null;
    });
}, { immediate: true });

const glyph = computed(() => (lazyCode.value && lazyGlyph.value) || localGlyph.value);
</script>

<template>
  <component v-if="glyph" :is="glyph" v-bind="$attrs" class="ui-icon inline-block shrink-0 align-middle"
    :class="{ 'motion-safe:animate-spin': loading }"
    :data-size="role" :size="iconSizes[role]" :color="color" :stroke-width="stroke" focusable="false"
    :title="title" :role="accessibleName ? 'img' : undefined" :aria-label="accessibleName"
    :aria-hidden="accessibleName ? undefined : 'true'" :aria-busy="loading || undefined"
    :aria-disabled="disabled || undefined" />
  <span v-else-if="lazyCode" v-bind="$attrs" class="ui-icon inline-block shrink-0 align-middle"
    :data-size="role" aria-hidden="true" />
</template>
