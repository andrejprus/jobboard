<script setup>
defineProps(['home', 'labels', 'lang']);
</script>

<template>
  <ul v-if="count(home.quick)" class="home-quick-links" role="list" :aria-label="labels['home.search.filters']">
    <template
      v-for="item in [
        { key: 'today', label: 'jobs.search.published_within.1', icon: 'lucide:clock', filters: { published_within: 1 } },
        { key: 'week', label: 'jobs.search.published_within.7', icon: 'calendar', filters: { published_within: 7 } },
        { key: 'salary', label: 'jobs.search.hasSalary', icon: 'lucide:banknote', filters: { has_salary: 1 } },
        { key: 'remote', label: 'jobs.card.remote', icon: 'lucide:laptop', filters: { work_mode: 'remote' } }
      ]"
      :key="item.key"
    >
      <PublicHomeLink
        v-if="home.quick[item.key]" :quick="item.key"
        :href="route('web.public.jobs', { ...item.filters, ...lang })" :icon="item.icon"
        :name="labels[item.label]" :total="home.quick[item.key]" :count-label="labels['home.jobsCount']"
      />
    </template>
  </ul>
</template>
