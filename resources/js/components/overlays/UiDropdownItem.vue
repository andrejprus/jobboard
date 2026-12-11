<script setup>
import NavigationLink from '../navigation/NavigationLink.vue';

defineProps({
    disabled: Boolean,
    danger: Boolean,
    label: { type: String, default: '' },
    to: [String, Object],
    checked: { type: Boolean, default: undefined },
});
const emit = defineEmits(['select']);
</script>

<template>
  <component :is="to && !disabled ? NavigationLink : 'button'" :type="to && !disabled ? undefined : 'button'"
    :to="to && !disabled ? to : undefined" :role="checked === undefined ? 'menuitem' : 'menuitemradio'"
    :aria-checked="checked" class="ui-dropdown-item" :data-variant="danger ? 'danger' : undefined"
    :aria-disabled="disabled || undefined" :disabled="disabled || undefined" tabindex="-1" @click="emit('select')">
    <slot name="leading" /><slot>{{ label }}</slot><slot name="trailing" />
  </component>
</template>
