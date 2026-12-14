<script setup>
defineProps(['page']);
</script>

<template>
  <LayoutsPage :breadcrumbs="page.breadcrumbs" id="workspace-page-content" class="ui-container" data-size="page" data-padded="true">
    <h1>{{ page.title }}</h1>
    <p v-if="page.description">{{ page.description }}</p>
    <dl v-if="count(page.counts)">
      <template v-for="(total, name) in page.counts" :key="name">
        <dt>{{ name }}</dt><dd>{{ total }}</dd>
      </template>
    </dl>
    <nav :aria-label="page.menu">
      <UiAction v-for="link in page.links" :key="link.url" icon="chevron-right" :href="link.url"
        :aria-current="link.current ? 'page' : null" data-variant="secondary">{{ link.title }}</UiAction>
    </nav>
  </LayoutsPage>
</template>
