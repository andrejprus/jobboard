<script setup>
defineProps(['jobs', 'lang']);
</script>

<template>
  <UiSection :title="t('seo.pages.jobs_title')">
    <ul class="external-job-list">
      <li v-for="listing in jobs" :key="listing.slug" class="ui-surface job-result-card p-4 wrap-anywhere">
        <UiContentLink purpose="record" class="font-semibold" :href="linkTo(route('web.jobs.show', { slug: listing.slug }), lang)">
          {{ listing.title }}
        </UiContentLink>
        <p class="external-job-details" v-if="listing.company && listing.company.name">{{ listing.company.name }}{{ listing.city ? ' · ' + listing.city : '' }}</p>
      </li>
    </ul>
  </UiSection>
</template>
