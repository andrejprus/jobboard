<script setup>
defineProps(['entries', 'labels']);
</script>

<template>
  <UiSection :title="labels['jobs.uzt.heading']">
    <PublicExternalJob v-for="entry in entries" :key="entry.url" :item="entry" :labels="labels" language="lt" />
  </UiSection>
</template>
