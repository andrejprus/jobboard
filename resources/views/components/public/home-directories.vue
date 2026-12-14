<script setup>
defineProps(['home', 'labels', 'lang']);
</script>

<template>
  <div v-if="count(home.categories) || count(home.professions) || count(home.cities)" class="home-directories">
    <template
      v-for="group in [
        { id: 'home-categories', title: labels['home.categories'], rows: home.categories, field: 'category_id' },
        { id: 'home-professions', title: labels['jobs.discovery.popularProfessions'], rows: home.professions, field: 'profession_id', icon: 'briefcase' },
        { id: 'home-cities', title: labels['home.cities'], rows: home.cities, icon: 'location' }
      ]"
      :key="group.id"
    >
      <section v-if="count(group.rows)" class="ui-surface" :aria-labelledby="group.id">
        <h2 :id="group.id" class="text-section-heading">{{ group.title }}</h2>
        <ul class="home-discovery-list" role="list">
          <PublicHomeLink
            v-for="row in group.rows" :key="row.id ?? row.name"
            :href="route('web.public.jobs', { ...(group.field ? { [group.field]: row.id } : row.filters), ...lang })"
            :icon="group.icon ?? categoryIcon(row.icon)" :name="row.name" :flag="row.flag"
            :total="row.jobs_count" :count-label="labels['home.jobsCount']"
          />
        </ul>
      </section>
    </template>
  </div>
</template>
