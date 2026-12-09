<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api, { errorMessage } from '@/services/api';
import CandidateSummary from '@/components/ui/CandidateSummary.vue';

const route = useRoute();
const jobId = computed(() => route.params.id);
const criteria = ref(null);
const job = ref(null);
const candidates = ref([]);
const total = ref(0);
const names = { skills: 'Skills', experience: 'Experience', salary: 'Salary', work_format: 'Work format', location: 'Location', education: 'Education', language: 'Language' };
const loading = ref(true);
const error = ref('');

// GET /api/jobs/{id}/matches → { job: { id, title, slug }, candidates: paginator }.
// A job without skills simply has an empty paginator.
const fetchMatches = async () => {
    try {
        const endpoint = route.meta.cabinet === 'employer' ? `/v1/employer/jobs/${jobId.value}/matches` : `/jobs/${jobId.value}/matches`;
        const response = route.query.company_id ? await api.get(endpoint, { params: { company_id: route.query.company_id } }) : await api.get(endpoint);
        criteria.value = response.data.criteria ?? null;
        job.value = response.data.job ?? null;
        candidates.value = response.data.candidates?.data ?? [];
        total.value = response.data.candidates?.total ?? candidates.value.length;
    } catch (e) {
        error.value = errorMessage(e, 'Failed to load matching candidates.');
    } finally {
        loading.value = false;
    }
};

watch([jobId, () => route.query.company_id], fetchMatches, { immediate: true });
</script>

<template>
    <div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
        <h1 class="text-3xl font-bold text-gray-900 mb-2">Candidate Matches for {{ job?.title ?? `Job #${jobId}` }}</h1>
        <p class="mb-6 text-sm text-gray-500">
            Listed skill overlap determines the order. Scores use recorded evidence for each configured criterion and leave missing information for review.
            <router-link v-if="job?.slug" :to="{ name: 'job-details', params: { slug: job.slug } }" class="font-medium text-indigo-600 hover:text-indigo-900">View job</router-link>
        </p>

        <p v-if="criteria?.listed_skills?.length" class="mb-4 text-sm text-gray-600">
            Listed skills: {{ criteria.listed_skills.map((skill) => skill.name).join(', ') }}
        </p>

        <div v-if="loading" class="text-center">Loading matches...</div>

        <div v-else-if="error" class="text-red-600" role="alert">{{ error }}</div>

        <div v-else class="bg-white shadow overflow-hidden sm:rounded-md">
            <p v-if="total > candidates.length" class="px-4 py-3 text-sm text-gray-500 border-b border-gray-200">Showing the top {{ candidates.length }} of {{ total }} candidates.</p>
            <ul role="list" class="divide-y divide-gray-200">
                <li v-for="candidate in candidates" :key="candidate.id" data-test="candidate">
                    <CandidateSummary :candidate="candidate" />
                    <details v-if="candidate.matching?.configured_criteria" class="mx-5 mb-4 rounded-md border border-gray-200 px-3 py-2 text-sm text-gray-700">
                        <summary class="cursor-pointer font-semibold">
                            {{ candidate.matching.percent === null ? 'Insufficient evidence' : `${candidate.matching.percent}% of measured criteria` }}
                            · {{ candidate.matching.measured_criteria }}/{{ candidate.matching.configured_criteria }} measured
                        </summary>
                        <dl class="mt-3 grid gap-2 sm:grid-cols-2">
                            <div v-for="(evidence, key) in candidate.matching.criteria" :key="key">
                                <dt class="font-medium">{{ names[key] }}</dt>
                                <dd>{{ evidence.score === null ? 'Needs review' : `${Math.round(evidence.score * 100)}%` }}</dd>
                                <dd v-if="evidence.matched?.length" class="text-gray-500">{{ evidence.matched.join(', ') }}</dd>
                            </div>
                        </dl>
                    </details>
                </li>
            </ul>
             <div v-if="candidates.length === 0" class="p-4 text-center text-gray-500">
                No matching candidates found. Candidates are matched on the job's required skills.
            </div>
        </div>
    </div>
</template>
