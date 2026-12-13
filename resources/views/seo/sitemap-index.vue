<script setup>
defineProps(['urls']);
</script>

<template>
  <sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <sitemap v-for="url in urls" :key="url"><loc>{{ url }}</loc></sitemap>
  </sitemapindex>
</template>
