<script setup>
import { ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api, { errorMessage } from '@/services/api';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiIcon from '@/components/icons/UiIcon.vue';

const route = useRoute();
const router = useRouter();
const data = ref([]);
const lastPage = ref(1);
const loading = ref(true);
const error = ref('');

watch(() => Number(route.query.page) || 1, async (page, _, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    loading.value = true;
    error.value = '';
    try {
        const response = await api.get('/v1/public/companies', { params: { page }, signal: controller.signal });
        data.value = response.data.data;
        lastPage.value = response.data.meta.last_page;
    } catch (failure) {
        if (!controller.signal.aborted) error.value = errorMessage(failure);
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}, { immediate: true });

function changePage(delta) {
    router.push({ query: { page: (Number(route.query.page) || 1) + delta } });
}
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
    <PageHeader title="Companies" description="Browse employers and their open vacancies." />
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" />
    <StateBlock v-else-if="!data.length" title="No companies yet" />
    <template v-else>
      <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <li v-for="company in data" :key="company.id" class="min-w-0 rounded-lg border border-subtle bg-surface p-5">
          <div class="flex items-start gap-3">
            <UiIcon name="companies" size="primary" class="text-info" />
            <div class="min-w-0">
              <h2 class="wrap-anywhere text-card-title font-semibold">
                <RouterLink :to="{ name: 'company-details', params: { slug: company.slug } }" class="text-info hover:underline">{{ company.name }}</RouterLink>
              </h2>
              <p class="mt-1 text-caption text-muted">{{ company.jobs_count || 0 }} open vacancies</p>
            </div>
          </div>
          <p v-if="company.verified" class="mt-3 flex items-center gap-2 text-caption text-success"><UiIcon name="verification" /> Verified company</p>
        </li>
      </ul>
      <div v-if="lastPage > 1" class="mt-6 flex justify-between gap-4 text-caption">
        <button class="workspace-action rounded-md border border-control bg-surface px-4" :disabled="(Number(route.query.page) || 1) <= 1" @click="changePage(-1)">Previous</button>
        <button class="workspace-action rounded-md border border-control bg-surface px-4" :disabled="(Number(route.query.page) || 1) >= lastPage" @click="changePage(1)">Next</button>
      </div>
    </template>
  </div>
</template>
