<script setup>
defineProps(['body', 'sections', 'remote', 'locations']);
</script>

<template>
  {{ body }}
  <template v-for="(section, index) in sections" :key="section.key ?? index">
    <p><strong>{{ section.label }}</strong></p>
    <ul>
      <li v-for="(item, itemIndex) in section.items" :key="itemIndex">{{ item }}</li>
    </ul>
  </template>
  <p v-if="remote && count(locations)">{{ t('seo.jobs.remote_countries') }}: {{ joinText(', ', locations) }}</p>
</template>
