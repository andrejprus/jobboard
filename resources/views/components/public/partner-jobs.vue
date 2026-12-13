<script setup>
defineProps(['partners', 'labels']);
</script>

<template>
  <UiSection :title="labels['jobs.search.results']">
    <PublicExternalJob
      v-for="item in partners"
      :key="item.url"
      :item="item"
      :labels="labels"
      :language="item.country === 'LV' ? 'lv' : 'sv'"
    />
  </UiSection>
</template>
