<script setup>
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api, { errorMessage } from '@/services/api';
import CandidateSummary from '@/components/ui/CandidateSummary.vue';
import SkillPicker from '@/components/SkillPicker.vue';

const route = useRoute();
const candidates = ref([]);
const page = ref(1);
const lastPage = ref(1);
const total = ref(0);
const filters = ref({ profession: '', country: '', city: '', experience: '', qualification: '', education: '', certificate: '', language: '', work_format: '', available_by: '' });
const filterLabels = { profession: 'Profession', country: 'Country', city: 'City', experience: 'Minimum years of experience', qualification: 'Qualification', education: 'Education level', certificate: 'Certificate', language: 'Language', work_format: 'Work format', available_by: 'Available by' };
const loading = ref(false);
const error = ref('');
const searchQuery = ref('');
const selectedSkills = ref([]);

const search = async (targetPage = 1) => {
    loading.value = true;
    error.value = '';
    try {
        const params = Object.fromEntries(Object.entries(filters.value).filter(([, value]) => value !== ''));
        if (route.query.company_id) params.company_id = route.query.company_id;
        if (targetPage > 1) params.page = targetPage;
        if (searchQuery.value.trim()) params.search = searchQuery.value.trim();
        if (selectedSkills.value.length) params.skills = selectedSkills.value.map((s) => s.id);

        const endpoint = route.meta.cabinet === 'employer' ? '/v1/employer/candidate-search' : '/candidates';
        const response = await api.get(endpoint, { params });
        candidates.value = response.data.data ?? [];
        page.value = response.data.current_page ?? 1;
        lastPage.value = response.data.last_page ?? 1;
        total.value = response.data.total ?? candidates.value.length;
    } catch (e) {
        candidates.value = [];
        error.value = errorMessage(e, 'Failed to search candidates.');
    } finally {
        loading.value = false;
    }
};

watch(() => route.query.company_id, () => search(), { immediate: true });
</script>

<template>
    <div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
        <h1 class="text-3xl font-bold text-gray-900 mb-6">Candidate Search</h1>

        <div class="bg-white shadow sm:rounded-lg p-6 mb-6">
            <div class="grid grid-cols-1 gap-y-6 gap-x-4 sm:grid-cols-6">
                <div class="sm:col-span-3">
                    <label for="keywords" class="block text-sm font-medium text-gray-700">Keywords (Boolean Search)</label>
                    <div class="mt-1">
                        <input id="keywords" type="text" v-model="searchQuery" @keyup.enter="search()"
                            class="shadow-sm focus:ring-indigo-500 focus:border-indigo-500 block w-full sm:text-sm border-gray-300 rounded-md"
                            placeholder="e.g. PHP AND Laravel">
                    </div>
                </div>

                <div class="sm:col-span-3">
                    <SkillPicker v-model="selectedSkills" label="Skills (Smart Search)" input-id="candidate-skills" />
                </div>
            </div>
            <details class="mt-5">
                <summary class="cursor-pointer text-sm font-semibold text-gray-800">Advanced filters</summary>
                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                    <label v-for="(label, name) in filterLabels" :key="name" class="grid gap-1 text-sm font-medium text-gray-700">
                        {{ label }}
                        <input v-model="filters[name]" :type="{ experience: 'number', available_by: 'date' }[name] ?? 'text'" class="rounded-md border-gray-300 text-sm">
                    </label>
                </div>
            </details>
            <div class="mt-4">
                <button type="button" @click="search()" class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                    Search Candidates
                </button>
            </div>
        </div>

        <div v-if="loading" class="text-center">Loading...</div>

        <div v-else-if="error" class="text-red-600" role="alert">{{ error }}</div>

        <div v-else class="bg-white shadow overflow-hidden sm:rounded-md">
            <ul role="list" class="divide-y divide-gray-200">
                <li v-for="candidate in candidates" :key="candidate.id" data-test="candidate">
                    <CandidateSummary :candidate="candidate" />
                </li>
            </ul>
            <div v-if="lastPage > 1" class="flex items-center justify-between gap-3 border-t border-gray-200 p-4 text-sm">
                <span>Page {{ page }} of {{ lastPage }} · {{ total }} candidates</span>
                <span class="flex gap-2">
                    <button class="rounded-md border px-3 py-1 disabled:opacity-40" :disabled="page <= 1" @click="search(page - 1)">Previous</button>
                    <button class="rounded-md border px-3 py-1 disabled:opacity-40" :disabled="page >= lastPage" @click="search(page + 1)">Next</button>
                </span>
            </div>
            <div v-if="candidates.length === 0" class="p-4 text-center text-gray-500">
                No candidates found.
            </div>
        </div>
    </div>
</template>
