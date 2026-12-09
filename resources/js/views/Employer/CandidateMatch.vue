<script setup>
import { computed, onScopeDispose, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api, { errorMessage } from '@/services/api';
import CandidateSummary from '@/components/ui/CandidateSummary.vue';
import UiErrorState from '@/components/ui/UiErrorState.vue';
import UiPagination from '@/components/ui/UiPagination.vue';
import { useLanguageStore } from '@/stores/language';

const route = useRoute();
const language = useLanguageStore();
const jobId = computed(() => route.params.id);
const criteria = ref(null);
const job = ref(null);
const candidates = ref([]);
const total = ref(0);
const currentPage = ref(1);
const lastPage = ref(1);
const names = { skills: 'Skills', experience: 'Experience', salary: 'Salary', work_format: 'Work format', location: 'Location', education: 'Education', language: 'Language' };
const loading = ref(true);
const error = ref('');
let lookup;

const fetchMatches = async (page = 1) => {
    lookup?.abort();
    const request = new AbortController();
    lookup = request;
    loading.value = true;
    error.value = '';
    try {
        const endpoint = route.meta.cabinet === 'employer' ? `/v1/employer/jobs/${jobId.value}/matches` : `/jobs/${jobId.value}/matches`;
        const params = {};
        if (route.query.company_id) params.company_id = route.query.company_id;
        if (page > 1) params.page = page;
        const response = await api.get(endpoint, { params, signal: request.signal });
        if (request.signal.aborted) return;
        criteria.value = response.data.criteria ?? null;
        job.value = response.data.job ?? null;
        candidates.value = response.data.candidates?.data ?? [];
        total.value = response.data.candidates?.total ?? candidates.value.length;
        currentPage.value = response.data.candidates?.current_page ?? 1;
        lastPage.value = response.data.candidates?.last_page ?? 1;
    } catch (e) {
        if (!request.signal.aborted) error.value = errorMessage(e, 'Failed to load matching candidates.');
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
};

watch([jobId, () => route.query.company_id], () => {
    job.value = null;
    criteria.value = null;
    currentPage.value = 1;
    fetchMatches();
}, { immediate: true });
onScopeDispose(() => lookup?.abort());
</script>

<template>
    <div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
        <h1 class="text-3xl font-bold text-strong mb-2">Candidate Matches for {{ job?.title ?? `Job #${jobId}` }}</h1>
        <p class="mb-6 text-sm text-muted">
            Listed skill overlap determines the order. Scores use recorded evidence for each configured criterion and leave missing information for review.
            <router-link v-if="job?.slug" :to="{ name: 'job-details', params: { slug: job.slug } }" class="font-medium text-primary hover:text-info">View job</router-link>
        </p>

        <p v-if="criteria?.listed_skills?.length" class="mb-4 text-sm text-secondary">
            Listed skills: {{ criteria.listed_skills.map((skill) => skill.name).join(', ') }}
        </p>

        <div v-if="loading && !job" class="text-center" role="status">Loading matches...</div>

        <UiErrorState v-else-if="error" :message="error" :action-label="language.text('jobs.search.retry')" @retry="fetchMatches(currentPage)" />

        <div v-else class="bg-surface shadow overflow-hidden sm:rounded-md" :aria-busy="loading || undefined">
            <p v-if="lastPage === 1 && total > candidates.length" class="px-4 py-3 text-sm text-muted border-b border-subtle">Showing the top {{ candidates.length }} of {{ total }} candidates.</p>
            <ul role="list" class="divide-y divide-gray-200">
                <li v-for="candidate in candidates" :key="candidate.id" data-test="candidate">
                    <CandidateSummary :candidate="candidate" />
                    <details v-if="candidate.matching?.configured_criteria" class="mx-5 mb-4 rounded-md border border-subtle px-3 py-2 text-sm text-secondary">
                        <summary class="cursor-pointer font-semibold">
                            {{ candidate.matching.percent === null ? 'Insufficient evidence' : `${candidate.matching.percent}% of measured criteria` }}
                            · {{ candidate.matching.measured_criteria }}/{{ candidate.matching.configured_criteria }} measured
                        </summary>
                        <dl class="mt-3 grid gap-2 sm:grid-cols-2">
                            <div v-for="(evidence, key) in candidate.matching.criteria" :key="key">
                                <dt class="font-medium">{{ names[key] }}</dt>
                                <dd>{{ evidence.score === null ? 'Needs review' : `${Math.round(evidence.score * 100)}%` }}</dd>
                                <dd v-if="evidence.matched?.length" class="text-muted">{{ evidence.matched.join(', ') }}</dd>
                            </div>
                        </dl>
                    </details>
                </li>
            </ul>
             <div v-if="candidates.length === 0" class="p-4 text-center text-muted">
                No matching candidates found. Candidates are matched on the job's required skills.
            </div>
            <UiPagination class="p-4" :page="currentPage" :last-page="lastPage" :disabled="loading"
                :label="language.text('navigation.employer.candidate-search')"
                :previous-label="language.text('jobs.search.previous')" :next-label="language.text('jobs.search.next')"
                :page-label="(page) => language.text('jobs.search.page', undefined, { page, total: lastPage })"
                @change="fetchMatches" />
        </div>
    </div>
</template>
