<script setup>
import { listCandidateNotifications, readCandidateNotification } from '@/modules/notifications/api';
import { refreshWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';
import { useLanguageStore } from '@/stores/language';
import { ref } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import CursorControls from '@/components/navigation/CursorControls.vue';
import { button, card, moment, useCandidateResource, useMutation } from '../../../composables/candidateWorkspace';

const cursor = ref(null);
const { data, meta, busy, error, refresh } = useCandidateResource(() => listCandidateNotifications({
    params: { pagination: 'cursor', ...(cursor.value ? { cursor: cursor.value } : {}) },
}));
const { issue, saving, mutate } = useMutation();

function move(value) {
    if (!value || busy.value) return;
    cursor.value = value;
    refresh();
}

async function markRead(id) {
    await mutate(async () => {
        await readCandidateNotification(id, {});
        refreshWorkspaceIndicators();
        await refresh();
    });
}

const { text: uiText } = useLanguageStore();
</script>

<template>
    <PageHeader :title="uiText('navigation.notifications')" :description="meta.unread ? uiText('notifications.unreadCount', undefined, { count: meta.unread }) : uiText('notifications.inbox.intro')" />
    <p v-if="issue" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</p>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" :title="uiText('notifications.ui.no-notifications')" />
    <ul v-else class="space-y-3">
        <li v-for="entry in data" :key="entry.id" :class="[card, !entry.read_at && 'border-l-4 border-s-primary']">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <h2 class="font-semibold">{{ entry.title }}</h2>
                <time :datetime="entry.created_at" class="text-sm text-secondary">{{ moment(entry.created_at) }}</time>
            </div>
            <RichTextContent :value="entry.message_document ?? entry.message" class="mt-2 text-sm text-secondary" />
            <button v-if="!entry.read_at" type="button" :class="button" class="mt-3" :disabled="saving" @click="markRead(entry.id)">{{ uiText('notifications.ui.mark-as-read') }}</button>
        </li>
    </ul>
    <CursorControls :previous="Boolean(meta.prev_cursor)" :next="Boolean(meta.next_cursor)" :busy="busy" class="mt-5"
        @previous="move(meta.prev_cursor)" @next="move(meta.next_cursor)" />
</template>
