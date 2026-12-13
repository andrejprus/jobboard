<script setup>
defineProps(['partners', 'labels']);
</script>

<template>
  <UiSection :title="labels[partners[0].country === 'LV' ? 'jobs.partners.sourceLv' : 'jobs.partners.sourceSe']">
    <PublicExternalJob
      v-for="item in partners"
      :key="item.url"
      :item="item"
      :labels="labels"
      :language="item.country === 'LV' ? 'lv' : 'sv'"
    />
  </UiSection>
</template>
