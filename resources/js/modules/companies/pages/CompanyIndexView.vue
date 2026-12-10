<script setup>
import { listPublicCompanies } from '@/modules/companies/api';
import { useLanguageStore } from '@/stores/language';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { errorMessage } from '@/localization/apiErrors';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';

const route = useRoute();
const router = useRouter();
const data = ref([]);
const lastPage = ref(1);
const loading = ref(true);
const error = ref('');
const retry = ref(0);
const page = computed(() => {
    const raw = route.query.page;
    const number = typeof raw === 'string' ? Number(raw) : 1;
    return Number.isSafeInteger(number) && number > 0 ? number : 1;
});

watch([page, retry], async ([number, refresh], _, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    loading.value = true;
    error.value = '';
    try {
        const response = await listPublicCompanies({ params: { page: number }, signal: controller.signal, fresh: refresh > 0 });
        if (!controller.signal.aborted) {
            data.value = response.data.data;
            lastPage.value = response.data.meta.last_page;
        }
    } catch (failure) {
        if (!controller.signal.aborted) error.value = errorMessage(failure);
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}, { immediate: true });

function changePage(number) {
    router.push({ query: { ...route.query, page: number } });
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
    <PageHeader :title="uiText('navigation.public.companies')" :description="uiText('company.directory.intro')" />
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" :action-label="uiText('common.retry')" @action="retry++" />
    <StateBlock v-else-if="page > lastPage" :action-label="uiText('jobs.search.previous')" @action="changePage(lastPage)" />
    <StateBlock v-else-if="!data.length" :title="uiText('company.ui.no-companies-yet')" />
    <template v-else>
      <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <li v-for="company in data" :key="company.id" class="min-w-0 rounded-lg border border-subtle bg-surface p-5">
          <div class="flex items-start gap-3">
            <UiIcon name="companies" size="primary" class="text-info" />
            <div class="min-w-0">
              <UiHeading as="h2" size="sm">
                <RouterLink :to="{ name: 'company-details', params: { slug: company.slug } }" class="text-info hover:underline">{{ company.name }}</RouterLink>
              </UiHeading>
              <p class="mt-1 text-caption text-muted">{{ uiText('company.ui.value1-open-vacancies', undefined, { value1: (company.jobs_count || 0) }) }}</p>
            </div>
          </div>
          <p v-if="company.verified" class="mt-3 flex items-center gap-2 text-caption text-success"><UiIcon name="verification" /> {{ uiText('company.public.verified') }}</p>
        </li>
      </ul>
      <UiPagination class="mt-6" :page="page" :last-page="lastPage" size="md" compact @update:page="changePage" />
    </template>
  </div>
</template>
