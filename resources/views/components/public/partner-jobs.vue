<script setup>
defineProps(['partners', 'labels', 'lang']);
</script>

<template>
  <UiSection :title="labels['jobs.partners.heading']">
    <div class="flex flex-wrap gap-2">
      <UiAction
        v-for="(label, country) in { LV: 'jobs.partners.lv', SE: 'jobs.partners.se' }"
        :key="country"
        icon="map-pin"
        data-variant="secondary"
        :href="linkTo(route('web.public.jobs', { country_code: country }), lang)"
      >
        {{ labels[label] }}
      </UiAction>
    </div>
    <article v-for="item in partners" :key="item.url" class="uzt-vacancy">
      <h3 :lang="item.country === 'LV' ? 'lv' : 'sv'">{{ item.title }}</h3>
      <p>{{ joinText(' · ', [item.employer, item.location, item.category]) }}</p>
      <p v-if="item.pay_min !== null || item.pay_max !== null">{{ payRange(item.pay_min, item.pay_max) }} EUR</p>
      <p>{{ labels['jobs.uzt.until'] }} <time :datetime="item.expires_on">{{ item.expires_on }}</time></p>
      <UiAction icon="external-link" :href="item.url">{{ labels['jobs.partners.open'] }}</UiAction>
      <UiContentLink purpose="reference" :href="item.source_url">{{ labels[item.country === 'LV' ? 'jobs.partners.sourceLv' : 'jobs.partners.sourceSe'] }}</UiContentLink>
      <UiContentLink purpose="reference" href="https://creativecommons.org/publicdomain/zero/1.0/">CC0</UiContentLink>
    </article>
  </UiSection>
</template>
