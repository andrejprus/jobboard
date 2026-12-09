<script setup>
import { computed } from 'vue';
import { RouterLink } from 'vue-router';

const props = defineProps({
    to: { type: [String, Object], default: undefined },
    href: { type: String, default: undefined },
    variant: { type: String, default: 'default' },
    disabled: Boolean,
    readonly: Boolean,
    external: Boolean,
});
const disabledLink = computed(() => props.disabled || props.readonly);
const type = computed(() => disabledLink.value ? 'span' : props.to ? RouterLink : 'a');
const attributes = computed(() => {
    if (disabledLink.value) return { role: 'link', 'aria-disabled': true };
    if (props.to) return { to: props.to };
    return { href: props.href, target: props.external ? '_blank' : undefined, rel: props.external ? 'noopener noreferrer' : undefined };
});
</script>

<template>
  <component :is="type" class="ui-link" :data-variant="variant" v-bind="attributes"><slot /></component>
</template>
