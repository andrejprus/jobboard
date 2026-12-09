<script setup>
import { ref, useId } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';

defineProps({
    text: { type: String, default: '' },
    label: { type: String, default: 'More information' },
    placement: { type: String, default: 'top' },
    disabled: Boolean,
});
const id = useId();
const hovered = ref(false);
const focused = ref(false);
const escaped = ref(false);

function reveal() {
    escaped.value = false;
}
</script>

<template>
  <span class="ui-float-root" @mouseenter="reveal(); hovered = true" @mouseleave="hovered = false"
    @focusin="reveal(); focused = true" @focusout="focused = false" @keydown.esc="escaped = true">
    <slot :described-by="id" :attrs="{ 'aria-describedby': disabled ? undefined : id }">
      <button type="button" class="ui-tooltip-anchor" :aria-label="label" :aria-describedby="disabled ? undefined : id" :disabled="disabled">
        <UiIcon name="info" size="button" />
      </button>
    </slot>
    <span v-show="!disabled && !escaped && (hovered || focused)" :id="id" class="ui-tooltip" role="tooltip" :data-placement="placement">
      <slot name="content">{{ text }}</slot>
    </span>
  </span>
</template>
