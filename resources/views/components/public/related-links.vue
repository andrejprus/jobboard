<script setup>
defineProps(['jobs', 'links', 'lang']);
</script>

<template>
  <UiSection v-if="count(jobs)" :title="t('seo.jobs.related')">
    <ul class="space-y-2">
      <li v-for="listing in jobs" :key="listing.url">
        <UiContentLink purpose="record" :href="linkTo(listing.url, lang)">{{ listing.title }}</UiContentLink>
        <span v-if="listing.company"> · {{ listing.company }}</span>
      </li>
    </ul>
  </UiSection>
  <ul v-if="count(links)" class="space-y-2">
    <li v-for="link in links" :key="link.path">
      <UiAction v-if="pathOf(link.path) === route('web.public.contact', {})" icon="mail" data-variant="secondary" :href="linkTo(link.path, lang)">
        {{ link.title }}
      </UiAction>
      <UiContentLink v-else purpose="record" :href="linkTo(link.path, lang)">{{ link.title }}</UiContentLink>
    </li>
  </ul>
</template>
