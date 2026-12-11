<script setup>
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import UiIcon from '../icons/UiIcon.vue';
import UiSpinner from '../feedback/UiSpinner.vue';

const props = defineProps({
    variant: { type: String, default: 'primary' },
    size: { type: String, default: 'md' },
    type: { type: String, default: 'button' },
    disabled: Boolean,
    readonly: Boolean,
    loading: Boolean,
    loadingLabel: String,
    icon: String,
    unstyled: Boolean,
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
  <component :is="element" v-bind="attributes" :class="unstyled ? undefined : 'ui-button'" :data-variant="unstyled ? undefined : variant" :data-size="unstyled ? undefined : size"
    :aria-busy="loading || undefined" @click="!inactive && emit('click', $event)">
    <UiSpinner v-if="loading" size="sm" :label="loadingLabel" />
    <slot v-else name="leading"><UiIcon v-if="icon" :name="icon" :size="size === 'sm' ? 'inline' : 'button'" /></slot>
    <slot />
    <slot v-if="!loading" name="trailing" />
  </component>
</template>
