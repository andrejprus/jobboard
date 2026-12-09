<script setup>
import { computed, useId } from 'vue';
import { defaults } from '../copy';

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
    valueLabel: { type: String, default: defaults.chart.valueHeader },
    labelLabel: { type: String, default: defaults.chart.labelHeader },
    format: { type: Function, default: (value) => Number(value).toLocaleString('en-US') },
    height: { type: Number, default: 220 },
    barClass: { type: String, default: 'fill-primary-600' },
    showTable: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    loadingText: { type: String, default: defaults.loading },
    emptyText: { type: String, default: defaults.noData },
});

const uid = useId();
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
        text: props.format(value),
        x,
        y: PAD.top + plotHeight.value - barHeight,
        width: SLOT * 0.7,
        height: barHeight,
        center: x + (SLOT * 0.7) / 2,
    };
}));

const baseline = computed(() => PAD.top + plotHeight.value);
</script>

<template>
  <figure class="rounded-lg bg-white p-4 shadow-sm ring-1 ring-gray-900/5" :aria-busy="loading ? 'true' : undefined" data-test="bar-chart">
    <figcaption class="mb-3">
      <span class="block text-sm font-semibold text-gray-900">{{ title }}</span>
      <span v-if="description" class="block text-xs text-gray-500">{{ description }}</span>
    </figcaption>

    <div v-if="loading" class="h-40 animate-pulse rounded bg-gray-100" data-test="chart-loading">
      <span class="sr-only" role="status">{{ loadingText }}</span>
    </div>
    <p v-else-if="data.length === 0" class="py-10 text-center text-sm text-gray-500" data-test="chart-empty">{{ emptyText }}</p>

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
          <desc :id="descId">{{ description || `${data.length} values, highest ${format(maxValue)}` }}</desc>
          <line :x1="PAD.left" :x2="width - PAD.right" :y1="baseline" :y2="baseline" class="stroke-gray-300" stroke-width="1" />
          <g v-for="bar in bars" :key="bar.key" data-test="chart-bar">
            <rect :x="bar.x" :y="bar.y" :width="bar.width" :height="bar.height" rx="3" :class="barClass" />
            <text :x="bar.center" :y="bar.y - 6" text-anchor="middle" class="fill-gray-700" font-size="11" font-weight="600">{{ bar.text }}</text>
            <text :x="bar.center" :y="baseline + 16" text-anchor="middle" class="fill-gray-500" font-size="11">{{ bar.label }}</text>
          </g>
        </svg>
      </div>

      <table :class="showTable ? 'mt-3 w-full text-left text-sm' : 'sr-only'" data-test="chart-table">
        <caption :class="showTable ? 'sr-only' : ''">{{ defaults.chart.tableCaption(title) }}</caption>
        <thead>
          <tr>
            <th scope="col" class="py-1 pr-4 font-semibold text-gray-700">{{ labelLabel }}</th>
            <th scope="col" class="py-1 font-semibold text-gray-700">{{ valueLabel }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="bar in bars" :key="bar.key">
            <th scope="row" class="py-1 pr-4 font-normal text-gray-700">{{ bar.label }}</th>
            <td class="py-1 text-gray-900">{{ bar.text }}</td>
          </tr>
        </tbody>
      </table>
    </template>
  </figure>
</template>
