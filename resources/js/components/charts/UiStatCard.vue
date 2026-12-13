<script setup>
import { computed, useId } from 'vue';
import { useComponentCopy } from '../copy';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '../icons/UiIcon.vue';

// One headline number: a label, a value, an optional hint and an optional trend.
//   value: number (formatted with thousands separators) or a ready string ("4.2 days"); null/undefined shows a dash
//   trend: { value: '+12%', direction: 'up' | 'down' | 'flat', label?: 'vs last week' }
//   loading: a placeholder instead of the value, announced to screen readers
const props = defineProps({
    label: { type: String, required: true },
    icon: { type: String, default: '' },
    value: { type: [Number, String], default: null },
    hint: { type: String, default: '' },
    trend: { type: Object, default: null },
    loading: { type: Boolean, default: false },
    loadingText: { type: String, default: undefined },
    trendWords: { type: Object, default: undefined },
});

const labelId = useId();
const language = useLanguageStore();

const shown = computed(() => {
    if (props.value === null || props.value === undefined || props.value === '') return '—';
    return typeof props.value === 'number' ? formatNumber(props.value, undefined, language.current) : props.value;
});

const trendClass = computed(() => ({
    up: 'text-success',
    down: 'text-danger',
    flat: 'text-secondary',
}[props.trend?.direction] ?? 'text-secondary'));

const trendIcon = computed(() => ({ up: 'trend-up', down: 'trend-down', flat: 'forward' }[props.trend?.direction]));
const defaults = useComponentCopy();
</script>

<template>
  <div role="group" :aria-labelledby="labelId" :aria-busy="loading || undefined" class="ui-stat-card rounded-lg bg-surface p-4 shadow-sm ring-1 ring-subtle" data-test="stat-card">
    <p :id="labelId" class="flex items-center gap-2 text-sm font-medium text-secondary">
      <UiIcon v-if="icon" :name="icon" size="inline" class="shrink-0" />
      <span class="min-w-0 wrap-anywhere"><slot name="label">{{ label }}</slot></span>
    </p>
    <slot v-if="loading" name="loading">
      <div class="mt-2 h-8 w-24 animate-pulse rounded bg-subtle" data-test="stat-loading">
        <span class="sr-only" role="status">{{ loadingText ?? defaults.loading }}</span>
      </div>
    </slot>
    <p v-else class="mt-1 wrap-anywhere text-3xl font-semibold tracking-tight text-strong" data-test="stat-value"><slot name="value" :value="value" :formatted="shown">{{ shown }}</slot></p>
    <p v-if="!loading && trend" class="mt-1 flex items-center gap-1 text-sm font-medium" :class="trendClass" data-test="stat-trend">
      <UiIcon v-if="trendIcon" :name="trendIcon" />
      <span class="sr-only">{{ (trendWords ?? defaults.trend)[trend.direction] ?? '' }}</span>
      <span class="min-w-0 wrap-anywhere">
        <slot name="trend" :trend="trend">
          {{ trend.value }}
          <span v-if="trend.label" class="font-normal text-muted">{{ trend.label }}</span>
        </slot>
      </span>
    </p>
    <p v-if="hint || $slots.hint" class="mt-1 text-xs text-muted" data-test="stat-hint"><slot name="hint">{{ hint }}</slot></p>
  </div>
</template>
