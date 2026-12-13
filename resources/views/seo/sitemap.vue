<script setup>
defineProps(['entries']);
</script>

<template>
  <urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url v-for="entry in entries" :key="entry.url">
      <loc>{{ entry.url }}</loc>
      <lastmod v-if="entry.lastmod !== null">{{ entry.lastmod }}</lastmod>
    </url>
  </urlset>
</template>
