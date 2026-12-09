<script setup>
import { computed } from 'vue';

const props = defineProps({
  job: {
    type: Object,
    required: true
  }
});

// Plain-text teaser: tags stripped, cut at 150 characters, "..." only when something was cut.
const excerpt = computed(() => {
  const text = (props.job.description ?? '').replace(/<[^>]*>?/gm, '').trim();
  return text.length > 150 ? `${text.substring(0, 150)}...` : text;
});
</script>

<template>
  <div class="group bg-surface rounded-lg shadow-sm hover:border-control p-6 border border-subtle">
    <div class="flex justify-between items-start">
      <div>
        <h3 class="text-card-title font-semibold text-strong group-hover:text-primary transition-colors">
            <router-link :to="{ name: 'job-details', params: { slug: job.slug } }">
                {{ job.title }}
            </router-link>
        </h3>
        <p class="text-sm text-muted mt-1">{{ job.company.name }}</p>
      </div>
      <div v-if="job.company.logo" class="shrink-0 ml-4">
        <img :src="job.company.logo" :alt="job.company.name" class="h-12 w-12 rounded-full object-cover bg-canvas" />
      </div>
      <div v-else class="shrink-0 ml-4 h-12 w-12 rounded-full bg-info-surface flex items-center justify-center text-primary font-bold text-lg">
        {{ job.company.name.charAt(0) }}
      </div>
    </div>

    <div class="mt-4 flex flex-wrap gap-2">
      <span class="inline-flex items-center rounded-full bg-surface-muted px-2.5 py-0.5 text-xs font-medium text-strong">
        {{ job.location }}
      </span>
      <span class="inline-flex items-center rounded-full bg-info-surface px-2.5 py-0.5 text-xs font-medium text-info">
        {{ job.type }}
      </span>
      <span class="inline-flex items-center rounded-full bg-success-surface px-2.5 py-0.5 text-xs font-medium text-success">
        {{ job.salary_range || 'Salary not specified' }}
      </span>
    </div>

    <div class="mt-4 text-sm text-secondary line-clamp-2">
        {{ excerpt }}
    </div>

    <div class="mt-6 flex items-center justify-between">
      <span class="text-xs text-muted">{{ job.created_at }}</span>
      <router-link :to="{ name: 'job-details', params: { slug: job.slug } }" class="text-sm font-medium text-primary hover:text-info">
        View Details &rarr;
      </router-link>
    </div>
  </div>
</template>
