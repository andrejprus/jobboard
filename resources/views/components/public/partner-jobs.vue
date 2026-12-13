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
    <PublicExternalJob
      v-for="item in partners"
      :key="item.url"
      :item="item"
      :labels="labels"
      :language="item.country === 'LV' ? 'lv' : 'sv'"
    />
  </UiSection>
</template>
