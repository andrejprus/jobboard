<script setup>
import { ref } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiAvatar from '@/components/ui/UiAvatar.vue';
import FormInput from '@/components/forms/FormInput.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { conversationPartner, displayDate, safeAvatar } from './chatData';

const props = defineProps({
    threads: { type: Array, required: true },
    selected: Number,
    userId: Number,
    loading: Boolean,
    error: String,
    destination: { type: Function, required: true },
});
const emit = defineEmits(['retry']);
const search = defineModel('search', { type: String, default: '' });
const list = ref(null);

function person(thread) {
    return conversationPartner(thread, props.userId);
}

function preview(thread) {
    const message = thread.messages?.[0];
    if (message?.content) return message.content;
    if (message?.attachments?.length) return message.attachments.length === 1 ? 'Attachment' : `${message.attachments.length} attachments`;
    return 'No messages yet.';
}

function moveFocus(event) {
    if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
    const links = [...(list.value?.querySelectorAll('a') ?? [])];
    const current = links.indexOf(event.target);
    if (current < 0) return;
    const next = event.key === 'Home' ? 0 : event.key === 'End' ? links.length - 1
        : Math.max(0, Math.min(links.length - 1, current + (event.key === 'ArrowDown' ? 1 : -1)));
    event.preventDefault();
    links[next]?.focus();
}
</script>

<template>
    <aside class="flex min-h-0 min-w-0 flex-col bg-surface" aria-labelledby="chat-inbox-heading" data-test="conversation-list">
        <div class="space-y-3 border-b border-subtle p-4">
            <h1 id="chat-inbox-heading" class="text-xl font-semibold text-strong" tabindex="-1">Messages</h1>
            <FormInput v-model="search" type="search" aria-label="Search conversations" placeholder="Search conversations" maxlength="150">
                <template #prefix><UiIcon name="search" size="button" /></template>
            </FormInput>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto p-2" :aria-busy="loading || undefined">
            <StateBlock v-if="loading && !threads.length" state="loading" title="Loading conversations…" />
            <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="emit('retry')" />
            <StateBlock v-else-if="!threads.length" :title="search.trim() ? 'No matching conversations' : 'No conversations yet.'" />
            <ul v-else ref="list" aria-label="Conversations" class="space-y-1" @keydown="moveFocus">
                <li v-for="thread in threads" :key="thread.id">
                    <RouterLink :to="destination(thread.id)" :aria-current="selected === thread.id ? 'page' : undefined"
                        :class="['grid grid-cols-[auto_minmax(0,1fr)] items-start gap-3 rounded-lg border p-3 text-sm transition-colors',
                            selected === thread.id ? 'border-control bg-info-surface' : 'border-transparent hover:bg-surface-muted']"
                        data-test="conversation">
                        <UiAvatar :name="person(thread).name || 'Contact'" :src="safeAvatar(person(thread).avatar_url ?? person(thread).avatar)" decorative size="sm" />
                        <div class="min-w-0 space-y-1">
                            <div class="flex min-w-0 flex-wrap items-start justify-between gap-1">
                                <p class="min-w-0 wrap-anywhere font-semibold text-strong">{{ person(thread).name || 'Contact' }}</p>
                                <span v-if="Number(thread.unread_count) > 0" class="shrink-0 rounded-full bg-primary px-2 py-0.5 text-xs font-semibold text-on-primary">
                                    <span class="sr-only">Unread messages: </span><span data-test="unread-count">{{ thread.unread_count }}</span>
                                </span>
                            </div>
                            <p v-if="thread.job_listing || thread.job" class="wrap-anywhere text-xs text-secondary">{{ (thread.job_listing ?? thread.job).title }}</p>
                            <p class="line-clamp-2 wrap-anywhere text-sm text-secondary">{{ preview(thread) }}</p>
                            <time v-if="thread.messages?.[0]?.created_at" :datetime="thread.messages[0].created_at" class="block text-xs text-muted">
                                {{ displayDate(thread.messages[0].created_at, { month: 'short', day: 'numeric' }) }}
                            </time>
                        </div>
                    </RouterLink>
                </li>
            </ul>
        </div>
    </aside>
</template>
