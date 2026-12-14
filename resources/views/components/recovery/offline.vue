<script setup>
defineProps(['title', 'snapshot', 'generatedAt', 'jobs']);
</script>

<template>
  <RecoveryBreadcrumbs :locale="appLocale()" :title="title" :icon="snapshot ? 'jobs' : 'lucide:globe'" />
  <div class="recovery-panel">
    <h1 class="recovery-title">{{ title }}</h1>
    <template v-if="snapshot">
      <p>{{ t('pwa.snapshot_hint') }} <time :datetime="isoTime(generatedAt)" data-pwa-snapshot-time>{{ localTime(generatedAt) }}</time></p>
      <ul v-if="count(jobs)">
        <li v-for="job in jobs" :key="job.slug">
          <UiContentLink purpose="record" :href="route('web.jobs.show', { slug: job.slug })">{{ job.title }}</UiContentLink>
          <p v-if="job.company || job.location">{{ joinText(' · ', [job.company, job.location]) }}</p>
        </li>
      </ul>
      <p v-else>{{ t('pwa.snapshot_empty') }}</p>
    </template>
    <p v-else class="recovery-message">{{ t('pwa.offline_hint') }}</p>
    <div class="recovery-actions">
      <UiAction variant="recovery" icon="refresh" class="recovery-primary" data-pwa-retry hidden>{{ t('pwa.retry') }}</UiAction>
      <UiAction variant="recovery" icon="briefcase" :href="route(snapshot ? 'web.public.jobs' : 'web.pwa.jobs')">{{ t(snapshot ? 'pwa.open_jobs' : 'pwa.open_snapshot') }}</UiAction>
    </div>
  </div>
</template>
