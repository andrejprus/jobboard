<script setup>
import { nextTick, onMounted, ref, useTemplateRef } from 'vue';
import { useRouter } from 'vue-router';
import api, { errorMessage } from '@/services/api';
import StatusBadge from '@/components/StatusBadge.vue';

const router = useRouter();
const jobs = ref([]);
const loading = ref(true);
const error = ref(null);

const showChatModal = ref(false);
const selectedApplication = ref(null);
const selectedJob = ref(null);
const chatMessage = ref('');
const chatError = ref('');
const sending = ref(false);
const messageInput = useTemplateRef('messageInput');

const openChatModal = async (application, job) => {
    selectedApplication.value = application;
    selectedJob.value = job;
    chatMessage.value = '';
    chatError.value = '';
    showChatModal.value = true;
    // move keyboard focus into the dialog, onto the message box
    await nextTick();
    messageInput.value?.focus();
};

const closeChatModal = () => {
    showChatModal.value = false;
    chatError.value = '';
};

const sendFirstMessage = async () => {
    chatError.value = '';
    const message = chatMessage.value.trim();
    if (!message) {
        chatError.value = 'Please write a message first.';
        return;
    }

    sending.value = true;
    try {
        const response = await api.post('/conversations', {
            seeker_id: selectedApplication.value.user_id,
            job_listing_id: selectedJob.value.id,
            message
        });

        showChatModal.value = false;
        chatMessage.value = '';
        router.push({ name: 'chat', query: { id: response.data.conversation.id } });
    } catch (e) {
        // shown inside the modal (no blocking alert); the typed message stays
        chatError.value = errorMessage(e, 'Failed to start chat. Please try again.');
    } finally {
        sending.value = false;
    }
};

const loadApplications = async () => {
    try {
        const response = await api.get('/employer/applications');
        jobs.value = response.data;
    } catch (e) {
        error.value = errorMessage(e, 'Failed to load applications.');
    } finally {
        loading.value = false;
    }
};

onMounted(loadApplications);
</script>

<template>
    <div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-3xl font-bold text-gray-900">Employer Dashboard</h1>
            <div class="flex space-x-4">
                <router-link :to="{ name: 'candidate-search' }" class="text-indigo-600 hover:text-indigo-900">Candidate Search</router-link>
                <router-link :to="{ name: 'employer.alerts' }" class="text-indigo-600 hover:text-indigo-900">Resume Alerts</router-link>
            </div>
        </div>

        <div v-if="loading" class="text-center py-4">Loading applications...</div>
        <div v-else-if="error" class="text-red-600 py-4" role="alert">{{ error }}</div>

        <div v-else class="space-y-6">
            <div v-if="jobs.length === 0" class="bg-white shadow overflow-hidden sm:rounded-lg p-6">
                <p>You haven't posted any jobs yet.</p>
                <router-link :to="{ name: 'job-create' }" class="mt-2 inline-block text-indigo-600 hover:text-indigo-900">Post your first job</router-link>
            </div>

            <div v-for="job in jobs" :key="job.id" class="bg-white shadow overflow-hidden sm:rounded-lg" data-test="job">
                <div class="px-4 py-5 sm:px-6 bg-gray-50 border-b border-gray-200 sm:flex sm:items-start sm:justify-between">
                    <div>
                        <h3 class="text-lg leading-6 font-medium text-gray-900">{{ job.title }}</h3>
                        <p class="mt-1 max-w-2xl text-sm text-gray-500">
                            {{ job.applications.length }} Application{{ job.applications.length !== 1 ? 's' : '' }}
                        </p>
                    </div>
                    <div class="mt-2 flex space-x-4 text-sm sm:mt-0">
                        <router-link v-if="job.slug" :to="{ name: 'job-details', params: { slug: job.slug } }" class="text-indigo-600 hover:text-indigo-900">View Job</router-link>
                        <router-link :to="{ name: 'candidate-match', params: { id: job.id } }" class="text-indigo-600 hover:text-indigo-900">Find Candidates</router-link>
                    </div>
                </div>
                <div class="border-t border-gray-200">
                    <ul v-if="job.applications.length > 0" role="list" class="divide-y divide-gray-200">
                        <li v-for="application in job.applications" :key="application.id" class="px-4 py-4 sm:px-6 hover:bg-gray-50" data-test="application">
                            <div class="flex items-center justify-between">
                                <div class="text-sm font-medium text-indigo-600 truncate">
                                    {{ application.user?.name }}
                                </div>
                                <div class="ml-2 shrink-0 flex">
                                    <StatusBadge :status="application.status" />
                                </div>
                            </div>
                            <div class="mt-2 sm:flex sm:justify-between">
                                <div class="sm:flex">
                                    <p class="flex items-center text-sm text-gray-500">
                                        {{ application.user?.email }}
                                    </p>
                                </div>
                                <div class="mt-2 flex items-center text-sm text-gray-500 sm:mt-0">
                                    <button type="button" @click="openChatModal(application, job)" class="text-indigo-600 hover:text-indigo-900 mr-4">
                                        Chat
                                    </button>
                                    <a :href="`/api/v1/employer/applications/${application.id}/resume`" target="_blank" rel="noopener" class="text-indigo-600 hover:text-indigo-900">
                                        View Resume
                                    </a>
                                </div>
                            </div>
                            <div v-if="application.cover_letter" class="mt-2 text-sm text-gray-500 bg-gray-50 p-3 rounded">
                                <p class="font-medium">Cover Letter:</p>
                                <p class="whitespace-pre-line">{{ application.cover_letter }}</p>
                            </div>
                        </li>
                    </ul>
                    <div v-else class="px-4 py-5 sm:px-6 text-sm text-gray-500">
                        No applications received yet.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Chat Initiation Modal -->
    <div v-if="showChatModal" class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="chat-modal-title" data-test="chat-modal" @keydown.esc="closeChatModal">
        <!-- Backdrop: clicking it cancels, like the Cancel button. -->
        <div class="fixed inset-0 bg-gray-500/75" aria-hidden="true" data-test="chat-modal-overlay" @click="closeChatModal"></div>
        <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
            <!-- `relative` makes the panel a positioned box after the fixed backdrop, so it paints (and takes clicks) above it. -->
            <div class="relative w-full overflow-hidden rounded-lg bg-white px-4 pt-5 pb-4 text-left shadow-xl sm:my-8 sm:max-w-lg sm:p-6" data-test="chat-modal-panel">
                <div>
                    <h3 id="chat-modal-title" class="text-lg leading-6 font-medium text-gray-900">Start Conversation with {{ selectedApplication?.user?.name }}</h3>
                    <div class="mt-2">
                        <p class="text-sm text-gray-500">Respond to their application for "{{ selectedJob?.title }}".</p>
                        <textarea ref="messageInput" v-model="chatMessage" rows="4" aria-label="Message" class="mt-4 block w-full shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm border border-gray-300 rounded-md" placeholder="Enter your message..."></textarea>
                        <p v-if="chatError" class="mt-2 text-sm text-red-600" role="alert" data-test="chat-error">{{ chatError }}</p>
                    </div>
                </div>
                <div class="mt-5 sm:mt-6 sm:grid sm:grid-cols-2 sm:gap-3 sm:grid-flow-row-dense">
                    <button @click="sendFirstMessage" :disabled="sending" type="button" class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-indigo-600 text-base font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 disabled:opacity-50 sm:col-start-2 sm:text-sm">
                        Send Message
                    </button>
                    <button @click="closeChatModal" type="button" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 sm:mt-0 sm:col-start-1 sm:text-sm">
                        Cancel
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
