<script setup>
import { onMounted, ref } from 'vue';
import { useJobStore } from '@/stores/job';
import { useLanguageStore } from '@/stores/language';
import UiButton from '@/components/ui/UiButton.vue';
import JobCard from '@/components/job/JobCard.vue';
import JobFilters from '@/components/job/JobFilters.vue';

const jobStore = useJobStore();
const language = useLanguageStore();
const filters = ref({
    search: '',
    category_id: '',
    type: ''
});

const goToPage = (page) => jobStore.fetchJobs({ ...filters.value, page });

// always start on page 1 (the store may still hold the page of an earlier visit)
onMounted(() => goToPage(1));

const handleFilterUpdate = (newFilters) => {
    filters.value = { ...newFilters };
    // a new filter starts again at page 1
    goToPage(1);
};
</script>

<template>
  <div class="bg-canvas min-h-screen py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      
      <!-- Header -->
      <div class="mb-8">
        <h1 class="text-3xl font-bold text-strong mb-4">{{ language.text('jobs.search.title') }}</h1>
        
        <JobFilters :initialFilters="filters" @update:filters="handleFilterUpdate" />
      </div>

      <!-- Job List -->
      <div v-if="jobStore.loading" class="text-center py-12">
        <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-primary-600 mx-auto"></div>
        <p class="mt-4 text-muted">{{ language.text('jobs.search.loading') }}</p>
      </div>

      <div v-else-if="jobStore.error" class="space-y-4 py-12 text-center">
        <p role="alert" class="text-danger">{{ jobStore.error }}</p>
        <UiButton variant="secondary" @click="goToPage(jobStore.pagination.currentPage)">
          {{ language.text('jobs.search.retry', 'Try again') }}
        </UiButton>
      </div>

      <div v-else class="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
        <JobCard 
            v-for="job in jobStore.jobs" 
            :key="job.id" 
            :job="job" 
        />
      </div>

      <!-- No Results -->
      <div v-if="!jobStore.loading && !jobStore.error && jobStore.jobs.length === 0" class="text-center py-12 bg-surface rounded-lg shadow-sm">
        <p class="text-muted text-lg">{{ language.text('jobs.search.empty') }}</p>
      </div>

      <!-- Pagination -->
      <div v-if="!jobStore.loading && jobStore.pagination.lastPage > 1" class="mt-8 flex justify-center gap-2">
         <button 
            :disabled="jobStore.pagination.currentPage === 1"
            @click="goToPage(jobStore.pagination.currentPage - 1)"
            class="px-4 py-2 border rounded-md disabled:opacity-50 hover:bg-canvas"
         >
            {{ language.text('jobs.search.previous') }}
         </button>
         <span class="px-4 py-2 text-secondary align-middle inline-flex items-center">
            {{ language.text('jobs.search.page', undefined, { page: jobStore.pagination.currentPage, total: jobStore.pagination.lastPage }) }}
         </span>
         <button 
            :disabled="jobStore.pagination.currentPage === jobStore.pagination.lastPage"
             @click="goToPage(jobStore.pagination.currentPage + 1)"
            class="px-4 py-2 border rounded-md disabled:opacity-50 hover:bg-canvas"
         >
            {{ language.text('jobs.search.next') }}
         </button>
      </div>

    </div>
  </div>
</template>
