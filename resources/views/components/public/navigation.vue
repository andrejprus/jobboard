<script setup>
defineProps(['lang']);
</script>

<template>
  <nav class="flex flex-wrap gap-2">
    <template
      v-for="item in [
        { route: 'web.public.jobs', icon: 'briefcase', label: 'seo.pages.jobs_title' },
        { route: 'web.public.companies', icon: 'building', label: 'seo.pages.companies_title' },
        { route: 'web.discovery.taxonomy', icon: 'category', label: 'seo.discovery.categories' },
        { route: 'web.discovery.geography', icon: 'map-pin', label: 'seo.discovery.locations' }
      ]"
      :key="item.route"
    >
      <UiAction v-if="currentPath() !== route(item.route, {})" :icon="item.icon" data-variant="secondary" :href="linkTo(route(item.route, {}), lang)">
        {{ t(item.label) }}
      </UiAction>
    </template>
  </nav>
</template>
