<script setup>
import '../../../scss/components/_progress.scss';
import { ProgressRoot } from 'reka-ui';
import { computed } from 'vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({
    value: { type: Number, default: null },
    max: { type: Number, default: 100 },
    label: String,
    showValue: Boolean,
    variant: { type: String, default: 'primary' },
    size: { type: String, default: 'md' },
});
const language = useLanguageStore();
const accessibleLabel = computed(() => props.label ?? language.text('components.progress.label'));
const maximum = computed(() => Number.isFinite(props.max) ? Math.max(1, props.max) : 100);
const progress = computed(() => Number.isFinite(props.value) ? Math.min(Math.max(0, props.value), maximum.value) : undefined);
const percentage = computed(() => progress.value === undefined
    ? null
    : formatNumber(progress.value / maximum.value, { style: 'percent' }, language.current));
</script>

<template>
  <div class="ui-progress" :data-size="size" :data-variant="variant">
    <div v-if="$slots.label || showValue" class="ui-progress-label">
      <slot name="label"><span>{{ accessibleLabel }}</span></slot>
      <span v-if="showValue && percentage !== null">{{ percentage }}</span>
    </div>
    <ProgressRoot as-child :model-value="progress" :max="maximum" :get-value-label="() => accessibleLabel" :get-value-text="() => percentage ?? undefined">
      <progress :value="progress" :max="maximum" />
    </ProgressRoot>
  </div>
</template>
