<script setup lang="ts">
import { toPageUrl } from '@/router/pageAddress';
import { Primitive } from 'reka-ui';
import { computed } from 'vue';
import { RouterLink, type RouteLocationRaw } from 'vue-router';

const props = withDefaults(defineProps<{
    to?: RouteLocationRaw;
    href?: string;
    variant?: string;
    disabled?: boolean;
    readonly?: boolean;
    external?: boolean;
    purpose?: 'text' | 'record' | 'reference';
}>(), { variant: 'default' });
const disabledLink = computed(() => props.disabled || props.readonly);
const type = computed(() => disabledLink.value ? 'span' : props.to ? RouterLink : 'a');
const attributes = computed(() => {
    if (disabledLink.value) return { role: 'link', 'aria-disabled': true };
    if (props.to) return { to: props.to };
    if (props.external) return { href: props.href, target: '_blank', rel: 'noopener noreferrer' };
    return { href: props.href && toPageUrl(props.href) };
});
</script>

<template>
  <Primitive :as="type" class="ui-link" :data-variant="variant" v-bind="attributes"><slot /></Primitive>
</template>
