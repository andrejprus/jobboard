<script setup>
import { computed, watch, ref, nextTick } from 'vue';
import { useRoute } from 'vue-router';
import api, { errorMessage } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import ReportContent from '@/components/ui/ReportContent.vue';

const route = useRoute();
const authStore = useAuthStore();
const endpoint = computed(() => ['candidate', 'employer'].includes(route.meta.cabinet) ? `/v1/${route.meta.cabinet}/messages` : '/conversations');
const reportMessage = ref(null);
const conversations = ref([]);
const activeConversation = ref(null);
const messages = ref([]);
const newMessage = ref('');
const loading = ref(true);
const loadingMessages = ref(false);
const error = ref('');
const messagesError = ref('');
const sendError = ref('');
const messageContainer = ref(null);

// The logged-in user comes from the auth store (the session), never from localStorage.
const isMine = (msg) => msg.sender_id === authStore.user?.id;

// The other participant: if I am this conversation's employer it is the seeker, otherwise the employer.
const getOtherUser = (conv) => (conv.employer_id === authStore.user?.id ? conv.seeker : conv.employer) ?? {};

const formatTime = (value) => new Date(value).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

const scrollToBottom = async () => {
    await nextTick();
    if (messageContainer.value) {
        messageContainer.value.scrollTop = messageContainer.value.scrollHeight;
    }
};

const selectConversation = async (conversation) => {
    activeConversation.value = conversation;
    reportMessage.value = null;
    loadingMessages.value = true;
    messagesError.value = '';
    sendError.value = '';
    try {
        const response = await api.get(`${endpoint.value}/${conversation.id}`);
        messages.value = response.data;
        conversation.unread_count = 0;
        window.dispatchEvent(new Event('workspace-indicators-updated'));
    } catch (e) {
        messages.value = [];
        messagesError.value = errorMessage(e, 'Failed to load messages.');
    } finally {
        loadingMessages.value = false;
    }
    await scrollToBottom();
};

const fetchConversations = async () => {
    try {
        loading.value = true;
        activeConversation.value = null;
        const response = route.query.company_id
            ? await api.get(endpoint.value, { params: { company_id: route.query.company_id } })
            : await api.get(endpoint.value);
        conversations.value = response.data;

        // ?id=… (from the employer dashboard) opens that conversation, otherwise the first one
        const requested = conversations.value.find((c) => String(c.id) === String(route.query.id));
        const initial = requested ?? conversations.value[0];
        if (initial) selectConversation(initial);
    } catch (e) {
        error.value = errorMessage(e, 'Failed to load conversations.');
    } finally {
        loading.value = false;
    }
};

const sendMessage = async () => {
    const content = newMessage.value.trim();
    if (!content || !activeConversation.value) return;

    newMessage.value = '';
    sendError.value = '';
    try {
        const suffix = endpoint.value === '/conversations' ? '/messages' : '';
        const response = await api.post(`${endpoint.value}/${activeConversation.value.id}${suffix}`, { content });
        const message = { ...response.data, sender: response.data.sender ?? authStore.user };
        messages.value.push(message);
        // keep the conversation list preview in step
        activeConversation.value.messages = [message];
        await scrollToBottom();
    } catch (e) {
        newMessage.value = content; // give the text back so nothing is lost
        sendError.value = errorMessage(e, 'Failed to send message.');
    }
};

watch(() => [route.query.company_id, route.query.id], fetchConversations, { immediate: true });
</script>

<template>
    <div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8 h-[calc(100vh-120px)]">
        <div class="bg-surface shadow overflow-hidden sm:rounded-lg h-full flex">
            <!-- Conversations List -->
            <div class="w-1/3 border-r border-subtle flex flex-col">
                <div class="p-4 border-b border-subtle bg-canvas">
                    <h2 class="text-lg font-medium text-strong">Messages</h2>
                </div>
                <div class="flex-1 overflow-y-auto">
                    <div v-if="loading" class="p-4 text-center">Loading...</div>
                    <div v-else-if="error" class="p-4 text-center text-danger" role="alert">{{ error }}</div>
                    <div v-else-if="conversations.length === 0" class="p-4 text-center text-muted">
                        No conversations yet.
                    </div>
                    <ul v-else class="divide-y divide-gray-200">
                        <li v-for="conv in conversations" :key="conv.id"
                            @click="selectConversation(conv)"
                            :class="['p-4 cursor-pointer hover:bg-canvas transition', activeConversation?.id === conv.id ? 'bg-info-surface' : '']"
                            data-test="conversation">
                            <div class="flex items-center space-x-3">
                                <div class="shrink-0">
                                    <div class="h-10 w-10 rounded-full bg-primary flex items-center justify-center text-on-primary font-bold">
                                        {{ getOtherUser(conv).name?.charAt(0) }}
                                    </div>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-medium text-strong truncate">
                                        {{ getOtherUser(conv).name }}
                                    </p>
                                    <p class="text-xs text-muted wrap-anywhere" v-if="conv.job_listing">
                                        Re: {{ conv.job_listing.title }}
                                    </p>
                                    <p class="text-xs text-muted mt-1 truncate" v-if="conv.messages?.length > 0">
                                        {{ conv.messages[0].content }}
                                    </p>
                                </div>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Chat Window -->
            <div class="flex-1 flex flex-col bg-canvas">
                <div v-if="activeConversation" class="h-full flex flex-col">
                    <!-- Chat Header -->
                    <div class="p-4 border-b border-subtle bg-surface shadow-sm flex items-center justify-between">
                        <div class="flex items-center space-x-3">
                            <div class="h-8 w-8 rounded-full bg-primary flex items-center justify-center text-on-primary font-bold text-sm">
                                {{ getOtherUser(activeConversation).name?.charAt(0) }}
                            </div>
                            <div>
                                <h3 class="text-sm font-medium text-strong" data-test="chat-partner">{{ getOtherUser(activeConversation).name }}</h3>
                                <p class="text-xs text-muted" v-if="activeConversation.job_listing">
                                    Regarding: {{ activeConversation.job_listing.title }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <details v-if="messages.length" class="border-b bg-surface px-4 py-2 text-sm">
                        <summary class="cursor-pointer font-medium text-secondary">Report a message</summary>
                        <label class="my-2 grid gap-1">
                            Message
                            <select v-model="reportMessage" class="rounded-md border-control text-sm">
                                <option :value="null">Select a message</option>
                                <option v-for="message in messages" :key="message.id" :value="message.id">{{ message.content.slice(0, 100) }}</option>
                            </select>
                        </label>
                        <ReportContent v-if="reportMessage" :key="reportMessage" target-type="message" :target-id="reportMessage" />
                    </details>

                    <!-- Messages Area -->
                    <div ref="messageContainer" class="flex-1 overflow-y-auto p-4 space-y-4">
                        <div v-if="loadingMessages" class="text-center py-4">Loading messages...</div>
                        <div v-else-if="messagesError" class="text-center py-4 text-danger" role="alert">{{ messagesError }}</div>
                        <template v-else>
                            <div v-for="msg in messages" :key="msg.id"
                                :class="['flex', isMine(msg) ? 'justify-end' : 'justify-start']"
                                data-test="message">
                                <div :class="['max-w-xs px-4 py-2 rounded-lg shadow-sm',
                                    isMine(msg) ? 'bg-primary text-on-primary' : 'bg-surface text-strong']">
                                    <p class="text-sm">{{ msg.content }}</p>
                                    <p :class="['text-[10px] mt-1', isMine(msg) ? 'text-indigo-200' : 'text-muted']">
                                        {{ formatTime(msg.created_at) }}
                                    </p>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Input Area -->
                    <div class="p-4 bg-surface border-t border-subtle">
                        <p v-if="sendError" class="mb-2 text-sm text-danger" role="alert">{{ sendError }}</p>
                        <form @submit.prevent="sendMessage" class="flex space-x-3">
                            <input v-model="newMessage" type="text" placeholder="Type a message..." aria-label="Message"
                                class="flex-1 rounded-md border-control shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
                            <button type="submit"
                                class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-on-primary bg-primary hover:bg-action-hover focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                Send
                            </button>
                        </form>
                    </div>
                </div>
                <div v-else class="flex-1 flex items-center justify-center text-muted">
                    Select a conversation to start chatting
                </div>
            </div>
        </div>
    </div>
</template>
