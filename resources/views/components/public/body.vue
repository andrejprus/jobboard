<script setup>
defineProps(['content']);
</script>

<template>
  <p v-if="content.closed">{{ t('seo.pages.job_closed') }}</p>
  <p v-if="content.salary"><strong>{{ t('seo.jobs.salary') }}</strong> {{ content.salary }}</p>
  <div v-if="count(content.locations ?? [])" class="ui-section-flow">
    <h2 v-if="content.remote" class="text-section-heading">{{ t('seo.jobs.remote_countries') }}</h2>
    <ul class="space-y-2">
      <li v-for="(location, index) in content.locations" :key="index">{{ location }}</li>
    </ul>
  </div>
  <div v-if="content.bodyHtml" class="rich-text min-w-0" :lang="content.language" v-html="content.bodyHtml" />
  <div v-else-if="content.body" class="min-w-0 whitespace-pre-line wrap-anywhere" :lang="content.language">{{ content.body }}</div>
  <PublicCompany v-if="content.employer" :employer="content.employer" />
  <UiSection v-for="(group, index) in content.faqGroups ?? []" :key="index" :title="group.title">
    <template v-for="(row, questionIndex) in group.questions" :key="questionIndex">
      <h3 class="font-semibold wrap-anywhere">{{ row.question }}</h3>
      <p class="whitespace-pre-line wrap-anywhere">{{ row.answer }}</p>
    </template>
  </UiSection>
  <UiSection v-for="(section, index) in content.sections ?? []" :key="section.key ?? index" :title="section.label">
    <ul class="list-disc space-y-1 ps-5">
      <li v-for="(item, itemIndex) in section.items" :key="itemIndex" class="whitespace-pre-line wrap-anywhere">{{ item }}</li>
    </ul>
  </UiSection>
</template>
