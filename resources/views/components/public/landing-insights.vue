<script setup>
defineProps(['insights', 'lang']);
</script>

<template>
  <p>{{ choice('seo.landings.active_count', insights.activeCount) }}</p>
  <template
    v-for="(heading, group) in {
      companies: 'seo.landings.related_companies',
      categories: 'seo.landings.related_categories',
      professions: 'seo.landings.related_professions',
      locations: 'seo.landings.related_locations'
    }"
    :key="group"
  >
    <UiSection v-if="count(insights.related[group] ?? [])" :title="t(heading)">
      <ul class="flex flex-wrap gap-x-4 gap-y-2">
        <li v-for="link in insights.related[group]" :key="link.path">
          <UiContentLink
            v-if="group === 'companies'"
            purpose="record"
            :href="contains(link.path, '?') ? query(link.path, lang) : linkTo(link.path, lang)"
          >
            {{ link.title }}
          </UiContentLink>
          <UiAction
            v-else
            :icon="group === 'locations' ? 'map-pin' : 'category'"
            data-variant="secondary"
            :href="contains(link.path, '?') ? query(link.path, lang) : linkTo(link.path, lang)"
          >
            {{ link.title }}
          </UiAction>
        </li>
      </ul>
    </UiSection>
  </template>
  <section v-if="count(insights.salaries)" class="space-y-2">
    <h2 class="text-section-heading">{{ t('seo.landings.salary_summary') }}</h2>
    <ul class="space-y-2">
      <li v-for="(salary, index) in insights.salaries" :key="index">
        <strong>{{ salary.label }}</strong>
        <span> · {{ choice('seo.landings.salary_sample', salary.count) }}</span>
      </li>
    </ul>
  </section>
</template>
