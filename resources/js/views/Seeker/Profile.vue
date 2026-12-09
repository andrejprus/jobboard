<script setup>
import { ref, onMounted } from 'vue';
import api, { errorMessage } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import SkillPicker from '@/components/SkillPicker.vue';
import StatusBadge from '@/components/StatusBadge.vue';

const authStore = useAuthStore();
const selectedSkills = ref([]);
const message = ref('');
const error = ref('');
const saving = ref(false);

const applications = ref([]);
const applicationsLoading = ref(false);
const applicationsError = ref('');

const loadApplications = async () => {
    applicationsLoading.value = true;
    applicationsError.value = '';
    try {
        const response = await api.get('/seeker/applications');
        applications.value = response.data;
    } catch (e) {
        applicationsError.value = errorMessage(e, 'Failed to load your applications.');
    } finally {
        applicationsLoading.value = false;
    }
};

// /api/user carries the seeker's skills; copy them so editing never mutates the store before saving.
const loadProfile = async () => {
    const user = await authStore.fetchUser();
    selectedSkills.value = [...(user?.skills ?? [])];
    if (authStore.isSeeker) await loadApplications();
};

const saveProfile = async () => {
    message.value = '';
    error.value = '';
    saving.value = true;
    try {
        const response = await api.post('/profile/skills', {
            skills: selectedSkills.value.map((s) => s.id)
        });
        // the server answers with the skills it saved
        selectedSkills.value = [...(response.data.skills ?? selectedSkills.value)];
        authStore.user = { ...authStore.user, skills: [...selectedSkills.value] };
        message.value = response.data.message || 'Profile updated successfully.';
    } catch (e) {
        error.value = errorMessage(e, 'Failed to update profile.');
    } finally {
        saving.value = false;
    }
};

const formatDate = (value) => new Date(value).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });

onMounted(loadProfile);
</script>

<template>
    <div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
        <h1 class="text-3xl font-bold text-gray-900 mb-6">My Profile</h1>

        <div class="bg-white shadow sm:rounded-lg p-6 mb-6" data-test="account">
            <h2 class="text-lg font-medium text-gray-900 mb-2">Account</h2>
            <p class="text-sm text-gray-700">{{ authStore.user?.name }} &middot; {{ authStore.user?.email }}</p>
            <p v-if="authStore.isEmployer" class="mt-1 text-sm text-gray-500">
                Employer<span v-if="authStore.user?.company"> at {{ authStore.user.company.name }}</span>
            </p>
            <div v-if="authStore.isEmployer" class="mt-4 flex flex-wrap gap-4 text-sm" data-test="employer-links">
                <router-link :to="{ name: 'employer-dashboard' }" class="font-medium text-indigo-600 hover:text-indigo-900">Dashboard</router-link>
                <router-link :to="{ name: 'job-create' }" class="font-medium text-indigo-600 hover:text-indigo-900">Post a Job</router-link>
                <router-link :to="{ name: 'candidate-search' }" class="font-medium text-indigo-600 hover:text-indigo-900">Candidate Search</router-link>
                <router-link :to="{ name: 'employer.alerts' }" class="font-medium text-indigo-600 hover:text-indigo-900">Resume Alerts</router-link>
            </div>
        </div>

        <template v-if="authStore.isSeeker">
            <slot name="career" :skills="selectedSkills" />
            <div class="bg-white shadow sm:rounded-lg p-6 mb-6" data-test="skills">
                <h2 class="text-lg font-medium text-gray-900 mb-4">Manage Skills</h2>

                <div v-if="message" class="mb-4 text-green-600" role="status">{{ message }}</div>
                <div v-if="error" class="mb-4 text-red-600" role="alert">{{ error }}</div>

                <SkillPicker v-model="selectedSkills" label="Add Skills" input-id="profile-skills" empty-text="No skills added yet." />

                <div class="mt-6">
                    <button type="button" @click="saveProfile" :disabled="saving" class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 disabled:opacity-50">
                        Save Changes
                    </button>
                </div>
            </div>

            <div class="bg-white shadow sm:rounded-lg p-6 mb-6" data-test="applications">
                <h2 class="text-lg font-medium text-gray-900 mb-4">My Applications</h2>

                <div v-if="applicationsLoading" class="text-sm text-gray-500">Loading applications...</div>
                <div v-else-if="applicationsError" class="text-sm text-red-600" role="alert">{{ applicationsError }}</div>
                <div v-else-if="applications.length === 0" class="text-sm text-gray-500">
                    You haven't applied to any jobs yet.
                    <router-link :to="{ name: 'jobs' }" class="font-medium text-indigo-600 hover:text-indigo-900">Browse jobs</router-link>
                </div>
                <ul v-else role="list" class="divide-y divide-gray-200">
                    <li v-for="application in applications" :key="application.id" class="py-4 sm:flex sm:items-center sm:justify-between" data-test="application">
                        <div class="min-w-0">
                            <router-link v-if="application.job?.slug" :to="{ name: 'job-details', params: { slug: application.job.slug } }" class="text-sm font-medium text-indigo-600 hover:text-indigo-900">
                                {{ application.job.title }}
                            </router-link>
                            <span v-else class="text-sm font-medium text-gray-500">Job no longer available</span>
                            <p class="mt-1 text-sm text-gray-500">
                                {{ application.job?.company?.name }}<span v-if="application.job?.location"> &middot; {{ application.job.location }}</span>
                            </p>
                        </div>
                        <div class="mt-2 flex items-center gap-4 sm:mt-0">
                            <StatusBadge :status="application.status" />
                            <time :datetime="application.created_at" class="text-sm text-gray-500">Applied {{ formatDate(application.created_at) }}</time>
                        </div>
                    </li>
                </ul>
            </div>
        </template>
    </div>
</template>
