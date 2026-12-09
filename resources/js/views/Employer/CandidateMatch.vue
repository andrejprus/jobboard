<script setup>
import { ref, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import api, { errorMessage } from '@/services/api';

const route = useRoute();
const jobId = route.params.id;
const job = ref(null);
const candidates = ref([]);
const total = ref(0);
const loading = ref(true);
const error = ref('');

// GET /api/jobs/{id}/matches → { job: { id, title, slug }, candidates: paginator }.
// A job without skills simply has an empty paginator.
const fetchMatches = async () => {
    try {
        const response = await api.get(`/jobs/${jobId}/matches`);
        job.value = response.data.job ?? null;
        candidates.value = response.data.candidates?.data ?? [];
        total.value = response.data.candidates?.total ?? candidates.value.length;
    } catch (e) {
        error.value = errorMessage(e, 'Failed to load matching candidates.');
    } finally {
        loading.value = false;
    }
};

onMounted(fetchMatches);
</script>

<template>
    <div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
        <h1 class="text-3xl font-bold text-gray-900 mb-2">Candidate Matches for {{ job?.title ?? `Job #${jobId}` }}</h1>
        <p class="mb-6 text-sm text-gray-500">
            Seekers ranked by how many of the job's skills they have.
            <router-link v-if="job?.slug" :to="{ name: 'job-details', params: { slug: job.slug } }" class="font-medium text-indigo-600 hover:text-indigo-900">View job</router-link>
        </p>

        <div v-if="loading" class="text-center">Loading matches...</div>

        <div v-else-if="error" class="text-red-600" role="alert">{{ error }}</div>

        <div v-else class="bg-white shadow overflow-hidden sm:rounded-md">
            <p v-if="total > candidates.length" class="px-4 py-3 text-sm text-gray-500 border-b border-gray-200">Showing the top {{ candidates.length }} of {{ total }} candidates.</p>
            <ul role="list" class="divide-y divide-gray-200">
                <li v-for="candidate in candidates" :key="candidate.id" data-test="candidate">
                    <div class="px-4 py-4 sm:px-6">
                        <div class="flex items-center justify-between">
                            <p class="text-sm font-medium text-indigo-600 truncate">{{ candidate.name }}</p>
                             <div class="ml-2 shrink-0 flex">
                                <span v-if="candidate.skills_count !== undefined" class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-green-100 text-green-800">
                                    {{ candidate.skills_count }} Matched Skills
                                </span>
                            </div>
                        </div>
                        <div class="mt-2 sm:flex sm:justify-between">
                            <div class="sm:flex">
                                <p class="flex items-center text-sm text-gray-500">
                                    {{ candidate.email }}
                                </p>
                            </div>
                        </div>
                         <div class="mt-2 flex flex-wrap gap-2">
                             <span v-for="skill in candidate.skills" :key="skill.id" class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-800">
                                {{ skill.name }}
                            </span>
                        </div>
                    </div>
                </li>
            </ul>
             <div v-if="candidates.length === 0" class="p-4 text-center text-gray-500">
                No matching candidates found. Candidates are matched on the job's required skills.
            </div>
        </div>
    </div>
</template>
