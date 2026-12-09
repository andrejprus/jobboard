<script setup>
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import CandidatePagination from '../components/CandidatePagination.vue';
import candidateApi from '../api';
import { button, card, day, link, useCandidateResource, useMutation } from '../career';

const { data, meta, busy, error, refresh } = useCandidateResource((page) => candidateApi.get('/saved-searches', { params: { page } }));
const { saving, issue, notice, mutate } = useMutation();

async function remove(id) {
    await mutate(async () => {
        await candidateApi.delete(`/saved-searches/${id}`);
        await refresh(data.value.length === 1 ? Math.max(1, meta.value.current_page - 1) : meta.value.current_page);
    }, 'Search removed.');
}
</script>

<template>
    <PageHeader title="Saved searches" description="Re-run a search or check your dashboard for new matches.">
        <template #actions><RouterLink to="/candidate/jobs" :class="button">Find jobs</RouterLink></template>
    </PageHeader>
    <p v-if="issue" role="alert" class="mb-3 text-sm text-red-700">{{ issue }}</p>
    <p v-if="notice" role="status" class="mb-3 text-sm text-emerald-700">{{ notice }}</p>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" title="No saved searches" message="Save filters from Find jobs to run them again later." />
    <ul v-else class="space-y-3">
        <li v-for="search in data" :key="search.id" :class="card" class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <RouterLink :to="{ name: 'candidate.jobs', query: search.filters }" :class="link">{{ search.title }}</RouterLink>
                <p class="mt-1 text-sm text-slate-600">{{ [search.filters.search, search.filters.location, day(search.created_at)].filter(Boolean).join(' · ') }}</p>
            </div>
            <button type="button" :class="button" :disabled="saving" @click="remove(search.id)">Remove<span class="sr-only"> {{ search.title }}</span></button>
        </li>
    </ul>
    <CandidatePagination :meta="meta" :busy="busy" @page="refresh" />
</template>
