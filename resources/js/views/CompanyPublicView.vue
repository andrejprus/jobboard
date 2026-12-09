<script setup>
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api, { errorMessage } from '@/services/api';
import JobCard from '@/components/job/JobCard.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import ReportContent from '@/components/ui/ReportContent.vue';

const route = useRoute();
const company = ref(null);
const error = ref('');
const loading = ref(true);
const fields = { mission: 'Mission', history: 'History', culture: 'Culture', work_conditions: 'Working conditions', benefits: 'Benefits', development: 'Professional development', hiring_process: 'Hiring process' };

watch(() => route.params.slug, async (slug) => {
    error.value = '';
    company.value = null;
    loading.value = true;
    try {
        company.value = (await api.get(`/v1/public/companies/${encodeURIComponent(slug)}`)).data.data;
    } catch (failure) {
        error.value = errorMessage(failure, 'Could not load the company.');
    } finally {
        loading.value = false;
    }
}, { immediate: true });
</script>

<template>
  <div class="mx-auto max-w-5xl space-y-6 px-4 py-8">
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="error" state="error" title="Company unavailable" :message="error" />
    <template v-else-if="company">
      <header class="overflow-hidden rounded-xl border border-gray-200 bg-white">
        <img v-if="company.profile?.cover_url" :src="company.profile.cover_url" alt="" class="h-48 w-full object-cover">
        <div class="p-6">
          <img v-if="company.logo" :src="company.logo" alt="" class="mb-3 size-14 rounded-lg object-cover">
          <h1 class="text-3xl font-bold text-gray-900">{{ company.name }}</h1>
          <p v-if="company.verified" class="mt-1 text-sm font-medium text-emerald-800">Verified company</p>
          <p class="mt-2 text-sm text-gray-600">{{ [company.profile?.industry, company.profile?.size].filter(Boolean).join(' · ') }}</p>
          <p v-if="company.description" class="mt-4 whitespace-pre-line text-gray-700">{{ company.description }}</p>
          <a v-if="/^https?:\/\//i.test(company.website)" :href="company.website" rel="noopener noreferrer" target="_blank" class="mt-4 inline-block text-sm font-semibold text-primary-700 underline">Company website</a>
        </div>
      </header>
      <section v-for="(label, key) in fields" v-show="company.profile?.[key]" :key="key" class="rounded-xl border border-gray-200 bg-white p-5">
        <h2 class="font-semibold text-gray-900">{{ label }}</h2>
        <p class="mt-2 whitespace-pre-line text-sm text-gray-700">{{ company.profile?.[key] }}</p>
      </section>
      <section>
        <h2 class="mb-3 text-xl font-semibold text-gray-900">Open vacancies</h2>
        <div v-if="company.jobs?.length" class="grid gap-3 sm:grid-cols-2">
          <JobCard v-for="job in company.jobs" :key="job.id" :job="job" />
        </div>
        <p v-else class="text-sm text-gray-600">No open vacancies.</p>
      </section>
      <ReportContent target-type="company" :target-id="company.id" />
    </template>
  </div>
</template>
