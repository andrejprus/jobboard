<script setup>
defineProps(['postedAt', 'validThrough']);
</script>

<template>
  <dl class="flex flex-wrap gap-x-6 gap-y-2">
    <template v-for="(date, label) in { 'seo.jobs.posted': postedAt, 'seo.jobs.deadline': validThrough }" :key="label">
      <div v-if="filled(date)">
        <dt>
          <LucideIcon name="calendar" size="16" class="me-1 inline-block align-middle" />
          {{ t(label) }}
        </dt>
        <dd><time :datetime="date">{{ longDate(date) }}</time></dd>
      </div>
    </template>
  </dl>
</template>
