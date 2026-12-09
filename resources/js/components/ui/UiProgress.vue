<script setup>
import { computed } from 'vue';

const props = defineProps({
    value: { type: Number, default: null },
    max: { type: Number, default: 100 },
    label: { type: String, default: 'Progress' },
    showValue: Boolean,
    variant: { type: String, default: 'primary' },
    size: { type: String, default: 'md' },
});
const maximum = computed(() => Math.max(1, props.max));
const progress = computed(() => props.value === null ? undefined : Math.min(Math.max(0, props.value), maximum.value));
</script>

<template>
  <div class="ui-progress" :data-size="size" :data-variant="variant">
    <div v-if="$slots.label || showValue" class="ui-progress-label">
      <slot name="label"><span>{{ label }}</span></slot>
      <span v-if="showValue && progress !== undefined">{{ Math.round(progress * 100 / maximum) }}%</span>
    </div>
    <progress :value="progress" :max="maximum" :aria-label="label" />
  </div>
</template>
