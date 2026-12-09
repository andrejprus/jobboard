<script setup>
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import UiSpinner from './UiSpinner.vue';

const props = defineProps({
    variant: { type: String, default: 'primary' },
    size: { type: String, default: 'md' },
    type: { type: String, default: 'button' },
    disabled: Boolean,
    readonly: Boolean,
    loading: Boolean,
    loadingLabel: { type: String, default: 'Loading' },
    to: { type: [String, Object], default: undefined },
    href: { type: String, default: undefined },
});
const emit = defineEmits(['click']);
const inactive = computed(() => props.disabled || props.readonly || props.loading);
const element = computed(() => inactive.value ? 'button' : props.to ? RouterLink : props.href ? 'a' : 'button');
const attributes = computed(() => {
    if (element.value === RouterLink) return { to: props.to };
    if (element.value === 'a') return { href: props.href };
    return { type: inactive.value ? 'button' : props.type, disabled: inactive.value };
});
</script>

<template>
  <component :is="element" v-bind="attributes" class="ui-button" :data-variant="variant" :data-size="size"
    :aria-busy="loading || undefined" @click="!inactive && emit('click', $event)">
    <UiSpinner v-if="loading" size="sm" :label="loadingLabel" />
    <slot v-else name="leading" />
    <slot />
    <slot v-if="!loading" name="trailing" />
  </component>
</template>
