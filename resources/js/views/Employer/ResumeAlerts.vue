<script setup>
import { ref, onMounted } from 'vue';
import api, { errorMessage } from '@/services/api';

const alerts = ref([]);
const loading = ref(false);
const newAlert = ref({ name: '', keywords: '' });
const error = ref('');
const formError = ref('');
const formErrors = ref({});
const creating = ref(false);

const fetchAlerts = async () => {
    loading.value = true;
    error.value = '';
    try {
        const response = await api.get('/alerts');
        alerts.value = response.data;
    } catch (e) {
        error.value = errorMessage(e, 'Failed to load alerts.');
    } finally {
        loading.value = false;
    }
};

const createAlert = async () => {
    formError.value = '';
    formErrors.value = {};
    creating.value = true;
    try {
        await api.post('/alerts', newAlert.value);
        newAlert.value = { name: '', keywords: '' };
        await fetchAlerts();
    } catch (e) {
        // shown inline in the form, never in a blocking browser dialog
        formErrors.value = e.response?.status === 422 ? (e.response.data?.errors ?? {}) : {};
        formError.value = errorMessage(e, 'Failed to create alert.');
    } finally {
        creating.value = false;
    }
};

const deleteAlert = async (id) => {
    if (!window.confirm('Delete this alert?')) return;
    error.value = '';
    try {
        await api.delete(`/alerts/${id}`);
        alerts.value = alerts.value.filter((item) => item.id !== id);
    } catch (e) {
        error.value = errorMessage(e, 'Failed to delete alert.');
    }
};

onMounted(fetchAlerts);
</script>

<template>
    <div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
        <h1 class="text-3xl font-bold text-gray-900 mb-6">Resume Alerts</h1>

        <!-- Create Alert Form -->
        <div class="bg-white shadow sm:rounded-lg p-6 mb-6">
            <h2 class="text-lg font-medium text-gray-900 mb-4">Create New Alert</h2>
            <p v-if="formError" class="mb-4 text-sm text-red-600" role="alert" data-test="form-error">{{ formError }}</p>
            <form @submit.prevent="createAlert" class="grid grid-cols-1 gap-y-6 sm:grid-cols-2 sm:gap-x-4">
                <div>
                    <label for="alert-name" class="block text-sm font-medium text-gray-700">Alert Name</label>
                    <input id="alert-name" type="text" v-model="newAlert.name" required
                        class="mt-1 block w-full shadow-sm sm:text-sm border-gray-300 rounded-md"
                        placeholder="e.g. Senior PHP Devs">
                    <p v-if="formErrors.name" class="mt-1 text-sm text-red-600">{{ formErrors.name[0] }}</p>
                </div>
                <div>
                    <label for="alert-keywords" class="block text-sm font-medium text-gray-700">Keywords</label>
                    <input id="alert-keywords" type="text" v-model="newAlert.keywords"
                        class="mt-1 block w-full shadow-sm sm:text-sm border-gray-300 rounded-md"
                        placeholder="e.g. Laravel, Vue, MySQL">
                    <p v-if="formErrors.keywords" class="mt-1 text-sm text-red-600">{{ formErrors.keywords[0] }}</p>
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" :disabled="creating" class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 disabled:opacity-50">
                        Create Alert
                    </button>
                </div>
            </form>
        </div>

        <!-- Alerts List -->
        <p v-if="error" class="mb-4 text-red-600" role="alert" data-test="list-error">{{ error }}</p>
        <div v-if="loading" class="text-center">Loading...</div>
        <div v-else-if="alerts.length === 0" class="text-center text-gray-500">No alerts configured.</div>
        <div v-else class="bg-white shadow overflow-hidden sm:rounded-md">
            <ul role="list" class="divide-y divide-gray-200">
                <li v-for="item in alerts" :key="item.id" class="px-4 py-4 sm:px-6" data-test="alert">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-lg leading-6 font-medium text-gray-900">{{ item.name }}</h3>
                            <p class="mt-1 max-w-2xl text-sm text-gray-500">Keywords: {{ item.keywords }}</p>
                        </div>
                        <button type="button" @click="deleteAlert(item.id)" class="text-red-600 hover:text-red-900">Delete</button>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</template>
