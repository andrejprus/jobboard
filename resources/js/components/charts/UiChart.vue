<script setup>
import { computed, useId } from 'vue';
import { useComponentCopy } from '../copy';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';

// A plain SVG bar chart (no chart library) that is also a data table for everyone who cannot see
// the picture: the <svg> is an image with a title and description, and a real <table> with the
// same numbers follows it (visually hidden unless `showTable`).
//   data: [{ label: 'Mon', value: 12 }, ...]
//   title: names the chart for assistive technology and the table caption
//   valueLabel: what the numbers are ("Registrations"), the table's value column header
const props = defineProps({
    data: { type: Array, default: () => [] },
    title: { type: String, required: true },
    description: { type: String, default: '' },
    valueLabel: { type: String, default: undefined },
    labelLabel: { type: String, default: undefined },
    format: { type: Function, default: undefined },
    height: { type: Number, default: 220 },
    barClass: { type: String, default: 'fill-primary' },
    showTable: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    loadingText: { type: String, default: undefined },
    emptyText: { type: String, default: undefined },
});

const uid = useId();
const language = useLanguageStore();
const format = (value) => props.format ? props.format(value) : formatNumber(value, undefined, language.current);
const titleId = `${uid}-title`;
const descId = `${uid}-desc`;

const PAD = { top: 22, right: 8, bottom: 30, left: 8 };
const SLOT = 56; // width of one bar slot

const width = computed(() => Math.max(props.data.length * SLOT + PAD.left + PAD.right, 240));
const plotHeight = computed(() => props.height - PAD.top - PAD.bottom);
const maxValue = computed(() => Math.max(1, ...props.data.map((d) => Number(d.value) || 0)));

const bars = computed(() => props.data.map((d, i) => {
    const value = Number(d.value) || 0;
    const barHeight = Math.round((value / maxValue.value) * plotHeight.value);
    const x = PAD.left + i * SLOT + SLOT * 0.15;
    return {
        key: `${i}-${d.label}`,
        label: d.label,
        text: format(value),
        x,
        y: PAD.top + plotHeight.value - barHeight,
        width: SLOT * 0.7,
        height: barHeight,
        center: x + (SLOT * 0.7) / 2,
    };
}));

const baseline = computed(() => PAD.top + plotHeight.value);
const defaults = useComponentCopy();
</script>

<template>
  <figure class="ui-chart rounded-lg bg-surface p-4 shadow-sm ring-1 ring-subtle" :aria-busy="loading || undefined" data-test="bar-chart">
    <figcaption class="mb-3">
      <span class="block text-sm font-semibold text-strong">{{ title }}</span>
      <slot name="description">
        <span v-if="description" class="block text-xs text-muted">{{ description }}</span>
      </slot>
    </figcaption>

    <slot v-if="loading" name="loading">
      <div class="h-40 animate-pulse rounded bg-surface-muted" data-test="chart-loading">
        <span class="sr-only" role="status">{{ loadingText ?? defaults.loading }}</span>
      </div>
    </slot>
    <slot v-else-if="data.length === 0" name="empty">
      <p class="py-10 text-center text-sm text-muted" data-test="chart-empty">{{ emptyText ?? defaults.noData }}</p>
    </slot>

    <template v-else>
      <div class="overflow-x-auto">
        <svg
          role="img"
          focusable="false"
          :viewBox="`0 0 ${width} ${height}`"
          :width="width"
          :height="height"
          class="h-auto max-w-full"
          :aria-labelledby="titleId"
          :aria-describedby="descId"
          data-test="chart-svg"
        >
          <title :id="titleId">{{ title }}</title>
          <desc :id="descId">{{ description || language.text('components.chart.summary', undefined, { count: data.length, highest: format(maxValue) }) }}</desc>
          <line :x1="PAD.left" :x2="width - PAD.right" :y1="baseline" :y2="baseline" class="stroke-control" stroke-width="1" />
          <g v-for="bar in bars" :key="bar.key" data-test="chart-bar">
            <rect :x="bar.x" :y="bar.y" :width="bar.width" :height="bar.height" rx="3" :class="barClass" />
            <text :x="bar.center" :y="bar.y - 6" text-anchor="middle" class="fill-secondary text-xs font-semibold">{{ bar.text }}</text>
            <text :x="bar.center" :y="baseline + 16" text-anchor="middle" class="fill-muted text-xs">{{ bar.label }}</text>
          </g>
        </svg>
      </div>

      <table :class="showTable ? 'mt-3 w-full text-left text-sm' : 'sr-only'" data-test="chart-table">
        <caption :class="showTable ? 'sr-only' : ''">{{ defaults.chart.tableCaption(title) }}</caption>
        <thead>
          <tr>
            <th scope="col" class="py-1 pr-4 font-semibold text-secondary">{{ labelLabel ?? defaults.chart.labelHeader }}</th>
            <th scope="col" class="py-1 font-semibold text-secondary">{{ valueLabel ?? defaults.chart.valueHeader }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="bar in bars" :key="bar.key">
            <th scope="row" class="py-1 pr-4 font-normal text-secondary">{{ bar.label }}</th>
            <td class="py-1 text-strong">{{ bar.text }}</td>
          </tr>
        </tbody>
      </table>
    </template>
  </figure>
</template>
