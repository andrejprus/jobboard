<script setup>
defineProps({
    disabled: Boolean,
    danger: Boolean,
    label: { type: String, default: '' },
});
const emit = defineEmits(['select']);
</script>

<template>
  <button type="button" role="menuitem" class="ui-dropdown-item" :data-variant="danger ? 'danger' : undefined"
    :aria-disabled="disabled || undefined" :disabled="disabled" tabindex="-1" @click="emit('select')">
    <slot name="leading" /><slot>{{ label }}</slot><slot name="trailing" />
  </button>
</template>
