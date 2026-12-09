<script setup>
import { computed, useId } from 'vue';
import { defaults } from '../copy';

// One headline number: a label, a value, an optional hint and an optional trend.
//   value: number (formatted with thousands separators) or a ready string ("4.2 days"); null/undefined shows a dash
//   trend: { value: '+12%', direction: 'up' | 'down' | 'flat', label?: 'vs last week' }
//   loading: a placeholder instead of the value, announced to screen readers
const props = defineProps({
    label: { type: String, required: true },
    value: { type: [Number, String], default: null },
    hint: { type: String, default: '' },
    trend: { type: Object, default: null },
    loading: { type: Boolean, default: false },
    loadingText: { type: String, default: defaults.loading },
    trendWords: { type: Object, default: () => defaults.trend },
});

const labelId = useId();

const shown = computed(() => {
    if (props.value === null || props.value === undefined || props.value === '') return '—';
    return typeof props.value === 'number' ? props.value.toLocaleString('en-US') : props.value;
});

const trendClass = computed(() => ({
    up: 'text-green-700',
    down: 'text-red-700',
    flat: 'text-gray-600',
}[props.trend?.direction] ?? 'text-gray-600'));

const trendArrow = computed(() => ({ up: '↑', down: '↓', flat: '→' }[props.trend?.direction] ?? ''));
</script>

<template>
  <div role="group" :aria-labelledby="labelId" :aria-busy="loading ? 'true' : undefined" class="rounded-lg bg-white p-4 shadow-sm ring-1 ring-gray-900/5" data-test="stat-card">
    <p :id="labelId" class="text-sm font-medium text-gray-600">{{ label }}</p>
    <div v-if="loading" class="mt-2 h-8 w-24 animate-pulse rounded bg-gray-200" data-test="stat-loading">
      <span class="sr-only" role="status">{{ loadingText }}</span>
    </div>
    <p v-else class="mt-1 text-3xl font-semibold tracking-tight text-gray-900" data-test="stat-value">{{ shown }}</p>
    <p v-if="!loading && trend" class="mt-1 text-sm font-medium" :class="trendClass" data-test="stat-trend">
      <span aria-hidden="true">{{ trendArrow }}</span>
      <span class="sr-only">{{ trendWords[trend.direction] ?? '' }}</span>
      {{ trend.value }}
      <span v-if="trend.label" class="font-normal text-gray-500">{{ trend.label }}</span>
    </p>
    <p v-if="hint" class="mt-1 text-xs text-gray-500" data-test="stat-hint">{{ hint }}</p>
  </div>
</template>
