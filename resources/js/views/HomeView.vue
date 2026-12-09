<script setup>
import { onMounted, computed } from 'vue';
import { useJobStore } from '@/stores/job';
import { useLanguageStore } from '@/stores/language';
import JobCard from '@/components/job/JobCard.vue';
import heroBg from '@/assets/hero_background.png';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';

const jobStore = useJobStore();
const { text: t } = useLanguageStore();
const featuredJobs = computed(() => jobStore.jobs.slice(0, 8));

// featured jobs are the newest ones: always page 1, whatever page the job list was left on
onMounted(() => jobStore.fetchJobs({ page: 1 }));

</script>

<template>
  <div>
    <section class="border-b border-subtle bg-surface">
      <div class="mx-auto grid max-w-7xl items-center gap-8 px-4 py-10 sm:px-6 lg:grid-cols-[1fr_.85fr] lg:gap-12 lg:px-8 lg:py-16">
        <div class="min-w-0">
          <UiHeading as="h1" size="xl">{{ t('home.title') }}</UiHeading>
          <p class="mt-4 max-w-xl text-body text-secondary">{{ t('home.description') }}</p>
          <div class="mt-6 flex flex-wrap items-center gap-3">
            <UiButton to="/jobs" size="lg"><template #leading><UiIcon name="search" size="button" /></template>{{ t('navigation.browseJobs') }}</UiButton>
            <UiButton to="/register" size="lg" variant="secondary">{{ t('home.getStarted') }}</UiButton>
          </div>
        </div>
        <img :src="heroBg" alt="" class="aspect-[16/9] w-full rounded-xl object-cover" />
      </div>
    </section>

    <!-- Featured Jobs Section -->
    <div class="bg-canvas py-10 sm:py-16">
        <div class="mx-auto max-w-7xl px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center">
                <h2 class="text-section-heading font-semibold text-strong">{{ t('home.featuredJobs') }}</h2>
                <p class="mt-2 text-lg leading-8 text-secondary">{{ t('home.featuredDescription') }}</p>
            </div>
            <div class="mx-auto mt-8 grid max-w-2xl grid-cols-1 gap-4 lg:mx-0 lg:max-w-none lg:grid-cols-3 sm:grid-cols-2">
                <JobCard v-for="job in featuredJobs" :key="job.id" :job="job" />
            </div>
             <div class="mt-10 text-center">
                <router-link to="/jobs" class="text-sm font-semibold leading-6 text-primary hover:text-primary">{{ t('home.allJobs') }} <UiIcon name="forward" /></router-link>
            </div>
        </div>
    </div>

  </div>
</template>
