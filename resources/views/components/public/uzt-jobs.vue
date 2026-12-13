<script setup>
defineProps(['entries', 'labels']);
</script>

<template>
  <UiSection :title="labels['jobs.uzt.heading']">
    <article v-for="entry in entries" :key="entry.url" class="ui-section-flow wrap-anywhere">
      <h3 lang="lt">{{ entry.title }}</h3>
      <p lang="lt">{{ entry.employer }} · {{ entry.municipality }}</p>
      <p>{{ labels['jobs.uzt.' + (entry.pay_basis ?? 'unknown')] }} {{ entry.pay }} {{ entry.currency }}</p>
      <p lang="lt">{{ entry.summary }}</p>
      <p>{{ labels['jobs.uzt.until'] }} <time :datetime="entry.expires_on">{{ entry.expires_on }}</time></p>
      <UiAction icon="external-link" :href="entry.url">{{ labels['jobs.uzt.apply'] }}</UiAction>
      <p class="text-sm">
        <UiContentLink purpose="reference" :href="entry.source_url">{{ labels['jobs.uzt.source'] }}</UiContentLink>
        <UiContentLink purpose="reference" :href="entry.license_url">{{ labels['jobs.uzt.license'] }}</UiContentLink>
        {{ labels['jobs.uzt.edited'] }}
      </p>
    </article>
  </UiSection>
</template>
