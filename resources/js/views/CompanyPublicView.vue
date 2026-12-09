<script setup>
import { ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api, { errorMessage } from '@/services/api';
import JobCard from '@/components/job/JobCard.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import ReportContent from '@/components/ui/ReportContent.vue';
import RichTextContent from '@/components/ui/RichTextContent.vue';
import UiPagination from '@/components/ui/UiPagination.vue';
import { useLanguageStore } from '@/stores/language';

const route = useRoute();
const router = useRouter();
const language = useLanguageStore();
const label = (key) => language.text(`company.public.${key}`);
const company = ref(null);
const pagination = ref({});
const error = ref('');
const loading = ref(true);
const retry = ref(0);
const fields = ['mission', 'history', 'culture', 'work_conditions', 'benefits', 'development', 'hiring_process'];

watch([() => route.params.slug, () => route.query.page, retry], async ([slug, page], [previousSlug], onCleanup) => {
    const request = new AbortController();
    onCleanup(() => request.abort());
    error.value = '';
    if (slug !== previousSlug) {
        company.value = null;
        pagination.value = {};
    }
    loading.value = true;
    try {
        const { data } = await api.get(`/v1/public/companies/${encodeURIComponent(slug)}`, {
            params: { page }, signal: request.signal,
        });
        if (request.signal.aborted) return;
        company.value = data.data;
        pagination.value = data.meta?.jobs ?? {};
    } catch (failure) {
        if (!request.signal.aborted) error.value = errorMessage(failure, label('loadError'));
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
}, { immediate: true });

function go(page) {
    router.push({ query: { ...route.query, page: page === 1 ? undefined : String(page) } });
}
</script>

<template>
  <div class="mx-auto max-w-5xl space-y-6 px-4 py-8">
    <StateBlock v-if="loading && !company" state="loading" :title="label('loading')" />
    <StateBlock v-else-if="error && !company" state="error" :title="label('unavailable')" :message="error"
      :action-label="language.text('jobs.search.retry')" @action="retry++" />
    <template v-else-if="company">
      <header class="overflow-hidden rounded-xl border border-subtle bg-surface">
        <img v-if="company.profile?.cover_url" :src="company.profile.cover_url" alt="" class="h-48 w-full object-cover">
        <div class="p-6">
          <img v-if="company.logo" :src="company.logo" alt="" class="mb-3 size-14 rounded-lg object-cover">
          <h1 class="text-3xl font-bold text-strong">{{ company.name }}</h1>
          <p v-if="company.verified" class="mt-1 text-sm font-medium text-success">{{ label('verified') }}</p>
          <p class="mt-2 text-sm text-secondary">{{ [company.profile?.industry, company.profile?.size].filter(Boolean).join(' · ') }}</p>
          <RichTextContent v-if="company.description" :value="company.description_document ?? company.description" class="mt-4 text-secondary" />
          <a v-if="/^https?:\/\//i.test(company.website)" :href="company.website" rel="noopener noreferrer" target="_blank" class="mt-4 inline-block text-sm font-semibold text-info underline">{{ label('website') }}</a>
        </div>
      </header>
      <section v-for="key in fields" v-show="company.profile?.[key]" :key="key" class="rounded-xl border border-subtle bg-surface p-5">
        <h2 class="font-semibold text-strong">{{ label(`field.${key}`) }}</h2>
        <RichTextContent :value="company.profile?.[`${key}_document`] ?? company.profile?.[key]" class="mt-2 text-sm text-secondary" />
      </section>
      <section class="space-y-3" :aria-busy="loading || undefined">
        <h2 class="text-xl font-semibold text-strong">{{ label('jobs') }}</h2>
        <StateBlock v-if="loading" state="loading" :title="language.text('jobs.search.loading')" />
        <StateBlock v-else-if="error" state="error" :title="label('loadError')" :message="error"
          :action-label="language.text('jobs.search.retry')" @action="retry++" />
        <div v-else-if="company.jobs?.length" class="grid gap-3 sm:grid-cols-2">
          <JobCard v-for="job in company.jobs" :key="job.id" :job="job" />
        </div>
        <p v-else class="text-sm text-secondary">{{ label('empty') }}</p>
        <UiPagination :page="pagination.current_page" :last-page="pagination.last_page" :disabled="loading"
          :label="label('pagination')" :previous-label="language.text('jobs.search.previous')" :next-label="language.text('jobs.search.next')"
          :page-label="(page) => label('page') + ' ' + page" size="md" @change="go" />
      </section>
      <ReportContent target-type="company" :target-id="company.id" />
    </template>
  </div>
</template>
