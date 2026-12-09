<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import JobCard from '@/components/job/JobCard.vue';
import JobFilters from '@/components/job/JobFilters.vue';
import CandidatePagination from '../components/CandidatePagination.vue';
import candidateApi from '../api';
import { button, card, input, primary, useCandidateResource, useMutation } from '../career';

const props = defineProps({ mode: { type: String, default: 'jobs' } });
const route = useRoute();
const keys = ['search', 'category_id', 'type', 'location'];
const routeFilters = () => Object.fromEntries(keys.map((key) => [key, typeof route.query[key] === 'string' ? route.query[key] : '']));
const filters = ref(routeFilters());
const title = ref('');
const headings = {
    jobs: ['Find jobs', 'Search current vacancies and save the ones you want to revisit.'],
    favorites: ['Favorite jobs', 'Vacancies you saved for later.'],
    recommendations: ['Recommendations', 'Open vacancies related to your skills or job preferences.'],
};
const description = computed(() => headings[props.mode]);
const { data, meta, busy, error, refresh } = useCandidateResource((page) =>
    candidateApi.get(`/${props.mode}`, { params: { ...(props.mode === 'jobs' ? filters.value : {}), page } }),
);
const { issue, notice, saving, mutate } = useMutation();

watch(() => route.query, () => {
    filters.value = routeFilters();
    refresh();
});
watch(() => props.mode, () => refresh());

function apply(next) {
    filters.value = { ...filters.value, ...next };
    refresh();
}

async function saveSearch() {
    const saved = await mutate(() => candidateApi.post('/saved-searches', { title: title.value, ...filters.value }), 'Search saved.');
    if (saved) title.value = '';
}

async function favorite(job) {
    await mutate(async () => {
        const response = job.is_favorite ? await candidateApi.delete(`/favorites/${job.id}`) : await candidateApi.put(`/favorites/${job.id}`);
        job.is_favorite = response.data.is_favorite;
        if (props.mode === 'favorites') await refresh(meta.value.current_page);
    });
}
</script>

<template>
    <PageHeader :title="description[0]" :description="description[1]" />
    <template v-if="mode === 'jobs'">
        <JobFilters :key="route.fullPath" :initial-filters="filters" @update:filters="apply" />
        <form :class="card" class="mb-5 flex flex-wrap items-end gap-3" @submit.prevent="apply({})">
            <label class="min-w-45 flex-1 text-sm font-medium text-slate-800">Location
                <input v-model="filters.location" :class="input" type="search" maxlength="150" placeholder="City or remote">
            </label>
            <button :class="button" type="submit">Search location</button>
        </form>
        <form :class="card" class="mb-5 flex flex-wrap items-end gap-3" @submit.prevent="saveSearch">
            <label class="min-w-45 flex-1 text-sm font-medium text-slate-800">Name this search
                <input v-model="title" :class="input" required maxlength="100" placeholder="Backend roles in Vilnius">
            </label>
            <button :class="primary" :disabled="saving">Save search</button>
        </form>
    </template>

    <p v-if="issue" role="alert" class="mb-3 text-sm text-red-700">{{ issue }}</p>
    <p v-if="notice" role="status" class="mb-3 text-sm text-emerald-700">{{ notice }}</p>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" title="No jobs to show"
        :message="mode === 'recommendations' ? 'Add skills or job preferences, and check that recommendations are enabled in Privacy.' : (mode === 'favorites' ? 'Save vacancies as you browse to find them here.' : 'Try a different search or clear some filters.')" />
    <ul v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <li v-for="job in data" :key="job.id" class="flex flex-col justify-between rounded-lg bg-white shadow-sm">
            <JobCard :job="job" />
            <button type="button" :class="button" class="m-4 self-start" :disabled="saving" :aria-pressed="job.is_favorite" @click="favorite(job)">
                {{ job.is_favorite ? 'Remove from favorites' : 'Save to favorites' }}<span class="sr-only"> {{ job.title }}</span>
            </button>
        </li>
    </ul>
    <CandidatePagination :meta="meta" :busy="busy" @page="refresh" />
</template>
