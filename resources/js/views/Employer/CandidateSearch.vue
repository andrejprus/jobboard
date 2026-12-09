<script setup>
import { onScopeDispose, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api, { errorMessage } from '@/services/api';
import CandidateSummary from '@/components/ui/CandidateSummary.vue';
import SkillPicker from '@/components/SkillPicker.vue';
import LocationSelector from '@/components/forms/LocationSelector.vue';
import { useGeographyLabels } from '@/modules/geography/labels';

const route = useRoute();
const { text } = useGeographyLabels();
const location = ref({ country: null, region: null, city: null });
const candidates = ref([]);
const page = ref(1);
const lastPage = ref(1);
const total = ref(0);
const filters = ref({ profession: '', experience: '', qualification: '', education: '', certificate: '', language: '', work_format: '', available_by: '' });
const filterLabels = { profession: 'Profession', experience: 'Minimum years of experience', qualification: 'Qualification', education: 'Education level', certificate: 'Certificate', language: 'Language', work_format: 'Work format', available_by: 'Available by' };
const loading = ref(false);
const error = ref('');
const searchQuery = ref('');
const selectedSkills = ref([]);
const showLocation = ref(false);
let lookup;

const search = async (targetPage = 1) => {
    lookup?.abort();
    const request = new AbortController();
    lookup = request;
    loading.value = true;
    error.value = '';
    try {
        const geography = { country_code: location.value.country, region_id: location.value.region, city_id: location.value.city };
        const params = Object.fromEntries(Object.entries({ ...filters.value, ...geography }).filter(([, value]) => value != null && value !== ''));
        if (route.query.company_id) params.company_id = route.query.company_id;
        if (targetPage > 1) params.page = targetPage;
        if (searchQuery.value.trim()) params.search = searchQuery.value.trim();
        if (selectedSkills.value.length) params.skills = selectedSkills.value.map((s) => s.id);

        const endpoint = route.meta.cabinet === 'employer' ? '/v1/employer/candidate-search' : '/candidates';
        const response = await api.get(endpoint, { params, signal: request.signal });
        if (request.signal.aborted) return;
        candidates.value = response.data.data ?? [];
        page.value = response.data.current_page ?? 1;
        lastPage.value = response.data.last_page ?? 1;
        total.value = response.data.total ?? candidates.value.length;
    } catch (e) {
        if (request.signal.aborted) return;
        candidates.value = [];
        error.value = errorMessage(e, 'Failed to search candidates.');
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
};

watch(() => route.query.company_id, () => search(), { immediate: true });
onScopeDispose(() => lookup?.abort());
</script>

<template>
    <div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
        <h1 class="text-3xl font-bold text-strong mb-6">Candidate Search</h1>

        <div class="bg-surface shadow sm:rounded-lg p-6 mb-6">
            <div class="grid grid-cols-1 gap-y-6 gap-x-4 sm:grid-cols-6">
                <div class="sm:col-span-3">
                    <label for="keywords" class="block text-sm font-medium text-secondary">Keywords (Boolean Search)</label>
                    <div class="mt-1">
                        <input id="keywords" type="text" v-model="searchQuery" @keyup.enter="search()"
                            class="shadow-sm focus:ring-indigo-500 focus:border-indigo-500 block w-full sm:text-sm border-control rounded-md"
                            placeholder="e.g. PHP AND Laravel">
                    </div>
                </div>

                <div class="sm:col-span-3">
                    <SkillPicker v-model="selectedSkills" label="Skills (Smart Search)" input-id="candidate-skills" />
                </div>
            </div>
            <details class="mt-5" @toggle="showLocation = $event.target.open">
                <summary class="cursor-pointer text-sm font-semibold text-strong">Advanced filters</summary>
                <div v-if="showLocation" class="mt-3"><LocationSelector v-model="location" :label="text('location')" /></div>
                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                    <label v-for="(label, name) in filterLabels" :key="name" class="grid gap-1 text-sm font-medium text-secondary">
                        {{ label }}
                        <input v-model="filters[name]" :type="{ experience: 'number', available_by: 'date' }[name] ?? 'text'" class="rounded-md border-control text-sm">
                    </label>
                </div>
            </details>
            <div class="mt-4">
                <button type="button" @click="search()" class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-on-primary bg-primary hover:bg-action-hover focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                    Search Candidates
                </button>
            </div>
        </div>

        <div v-if="loading" class="text-center">Loading...</div>

        <div v-else-if="error" class="text-danger" role="alert">{{ error }}</div>

        <div v-else class="bg-surface shadow overflow-hidden sm:rounded-md">
            <ul role="list" class="divide-y divide-gray-200">
                <li v-for="candidate in candidates" :key="candidate.id" data-test="candidate">
                    <CandidateSummary :candidate="candidate" />
                </li>
            </ul>
            <div v-if="lastPage > 1" class="flex items-center justify-between gap-3 border-t border-subtle p-4 text-sm">
                <span>Page {{ page }} of {{ lastPage }} · {{ total }} candidates</span>
                <span class="flex gap-2">
                    <button class="rounded-md border px-3 py-1 disabled:opacity-40" :disabled="page <= 1" @click="search(page - 1)">Previous</button>
                    <button class="rounded-md border px-3 py-1 disabled:opacity-40" :disabled="page >= lastPage" @click="search(page + 1)">Next</button>
                </span>
            </div>
            <div v-if="candidates.length === 0" class="p-4 text-center text-muted">
                No candidates found.
            </div>
        </div>
    </div>
</template>
