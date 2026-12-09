<script setup>
import BarChart from '@/components/charts/BarChart.vue';
defineOptions({ inheritAttrs: false });
</script>

<template>
  <BarChart v-bind="$attrs" class="ui-chart" />
</template>
