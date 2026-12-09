<script setup>
import { ref, onMounted } from 'vue';
import api, { errorMessage } from '@/services/api';
import SkillPicker from '@/components/SkillPicker.vue';

const candidates = ref([]);
const loading = ref(false);
const error = ref('');
const searchQuery = ref('');
const selectedSkills = ref([]);

const search = async () => {
    loading.value = true;
    error.value = '';
    try {
        const params = {};
        if (searchQuery.value.trim()) params.search = searchQuery.value.trim();
        if (selectedSkills.value.length) params.skills = selectedSkills.value.map((s) => s.id);

        const response = await api.get('/candidates', { params });
        candidates.value = response.data.data ?? [];
    } catch (e) {
        candidates.value = [];
        error.value = errorMessage(e, 'Failed to search candidates.');
    } finally {
        loading.value = false;
    }
};

onMounted(search);
</script>

<template>
    <div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
        <h1 class="text-3xl font-bold text-gray-900 mb-6">Candidate Search</h1>

        <div class="bg-white shadow sm:rounded-lg p-6 mb-6">
            <div class="grid grid-cols-1 gap-y-6 gap-x-4 sm:grid-cols-6">
                <div class="sm:col-span-3">
                    <label for="keywords" class="block text-sm font-medium text-gray-700">Keywords (Boolean Search)</label>
                    <div class="mt-1">
                        <input id="keywords" type="text" v-model="searchQuery" @keyup.enter="search"
                            class="shadow-sm focus:ring-indigo-500 focus:border-indigo-500 block w-full sm:text-sm border-gray-300 rounded-md"
                            placeholder="e.g. PHP AND Laravel">
                    </div>
                </div>

                <div class="sm:col-span-3">
                    <SkillPicker v-model="selectedSkills" label="Skills (Smart Search)" input-id="candidate-skills" />
                </div>
            </div>
            <div class="mt-4">
                <button type="button" @click="search" class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                    Search Candidates
                </button>
            </div>
        </div>

        <div v-if="loading" class="text-center">Loading...</div>

        <div v-else-if="error" class="text-red-600" role="alert">{{ error }}</div>

        <div v-else class="bg-white shadow overflow-hidden sm:rounded-md">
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
                No candidates found.
            </div>
        </div>
    </div>
</template>
