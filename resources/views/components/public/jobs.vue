<script setup>
defineProps(['jobs', 'lang']);
</script>

<template>
  <UiSection :title="t('seo.pages.jobs_title')">
    <ul class="space-y-2">
      <li v-for="listing in jobs" :key="listing.slug">
        <UiContentLink purpose="record" class="font-semibold" :href="linkTo(route('web.jobs.show', { slug: listing.slug }), lang)">
          {{ listing.title }}
        </UiContentLink>
        <p v-if="listing.company && listing.company.name">{{ listing.company.name }}{{ listing.city ? ' · ' + listing.city : '' }}</p>
      </li>
    </ul>
  </UiSection>
</template>
