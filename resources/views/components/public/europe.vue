<script setup>
defineProps(['groups', 'labels', 'lang']);
</script>

<template>
  <section v-for="(countries, group) in groups" :key="group" class="europe-section">
    <h2 class="text-section-heading">{{ labels[group] }}</h2>
    <div class="europe-grid">
      <article v-for="country in countries" :key="country.code" class="europe-country">
        <header class="europe-identity">
          <img v-if="country.flag" :src="country.flag" alt="" width="32" height="24" class="ui-country-flag" />
          <h3 class="font-semibold">{{ labels[country.label] }}</h3>
        </header>
        <p v-if="country.provider" class="text-sm text-secondary">{{ country.provider }}</p>
        <p>{{ labels[country.description] }}</p>
        <div class="europe-actions">
          <UiAction
            v-if="!count(country.sites)"
            icon="briefcase"
            :href="route('web.public.jobs', { country_code: country.code, ...lang })"
            :aria-label="labels['jobs.europe.browse'] + ' · ' + labels[country.label]"
          >
            {{ labels['jobs.europe.browse'] }}
          </UiAction>
          <UiAction v-for="site in country.sites" :key="site.url" icon="external-link" data-variant="secondary" :href="site.url">
            {{ site.name }}
          </UiAction>
        </div>
      </article>
    </div>
  </section>
</template>
