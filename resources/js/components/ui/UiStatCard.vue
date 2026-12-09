<script setup>
import StatCard from './StatCard.vue';

defineOptions({ inheritAttrs: false });
</script>

<template>
  <StatCard v-bind="$attrs" class="ui-stat-card" />
</template>
