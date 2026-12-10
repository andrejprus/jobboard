<script setup>
import { RouterLink } from 'vue-router';

defineProps({
    disabled: Boolean,
    danger: Boolean,
    label: { type: String, default: '' },
    to: [String, Object],
});
const emit = defineEmits(['select']);
</script>

<template>
  <component :is="to && !disabled ? RouterLink : 'button'" :type="to && !disabled ? undefined : 'button'"
    :to="to && !disabled ? to : undefined" role="menuitem" class="ui-dropdown-item" :data-variant="danger ? 'danger' : undefined"
    :aria-disabled="disabled || undefined" :disabled="disabled || undefined" tabindex="-1" @click="emit('select')">
    <slot name="leading" /><slot>{{ label }}</slot><slot name="trailing" />
  </component>
</template>
