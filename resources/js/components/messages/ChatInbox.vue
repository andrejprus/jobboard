<script setup>
import UiLink from '@/components/ui/UiLink.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import { ref } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import CursorControls from '@/components/navigation/CursorControls.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { conversationPartner, displayDate, safeAvatar } from '@/modules/messaging/schemas/chatData.js';

const props = defineProps({
    threads: { type: Array, required: true },
    selected: Number,
    userId: Number,
    loading: Boolean,
    hasNext: Boolean,
    hasPrevious: Boolean,
    error: String,
    destination: { type: Function, required: true },
});
const emit = defineEmits(['retry', 'next', 'previous']);
const search = defineModel('search', { type: String, default: '' });
const list = ref(null);
const language = useLanguageStore();
const { text: uiText } = language;

function person(thread) {
    return conversationPartner(thread, props.userId);
}

function preview(thread) {
    const message = thread.messages?.[0];
    if (message?.content) return message.content;
    if (message?.attachments?.length) return uiText('messages.preview.attachments', undefined, { count: message.attachments.length });
    return uiText('messages.preview.empty');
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
            <UiHeading as="h1" size="lg" id="chat-inbox-heading" tabindex="-1">{{ uiText('navigation.employer.section.messages') }}</UiHeading>
            <FormSearchInput v-model="search" :aria-label="uiText('messages.ui.search-conversations')" :placeholder="uiText('messages.ui.search-conversations')" maxlength="150">
                <template #prefix><UiIcon name="search" size="button" /></template>
            </FormSearchInput>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto p-2" :aria-busy="loading || undefined">
            <StateBlock v-if="loading && !threads.length" state="loading" :title="uiText('messages.ui.loading-conversations')" />
            <StateBlock v-else-if="error" state="error" :message="error" :action-label="uiText('jobs.search.retry')" @action="emit('retry')" />
            <StateBlock v-else-if="!threads.length" :title="search.trim() ? uiText('messages.ui.no-matching-conversations') : uiText('messages.ui.no-conversations-yet')" />
            <ul v-else ref="list" :aria-label="uiText('messages.ui.conversations')" class="space-y-1" @keydown="moveFocus">
                <li v-for="thread in threads" :key="thread.id">
                    <UiLink purpose="record" variant="plain" :to="destination(thread.id)" :aria-current="selected === thread.id ? 'page' : undefined" :data-conversation-id="thread.id"
                        :class="['grid layout-icon-content items-center gap-3 rounded-lg border p-3 text-sm transition-colors',
                            selected === thread.id ? 'border-control bg-info-surface' : 'border-transparent hover:bg-surface-muted']"
                        data-test="conversation">
                        <UiAvatar :name="person(thread).name || uiText('messages.contact')" :src="safeAvatar(person(thread).avatar_url ?? person(thread).avatar)" decorative size="sm" />
                        <div class="min-w-0 space-y-1">
                            <div class="flex min-w-0 flex-wrap items-start justify-between gap-1">
                                <p class="min-w-0 wrap-anywhere font-semibold text-strong">{{ person(thread).name || uiText('messages.contact') }}</p>
                                <span v-if="Number(thread.unread_count) > 0" class="shrink-0 rounded-full bg-primary px-2 py-1 text-xs font-semibold text-on-primary">
                                    <span class="sr-only">{{ uiText('messages.ui.unread-messages') }} </span><span data-test="unread-count">{{ thread.unread_count }}</span>
                                </span>
                            </div>
                            <p v-if="thread.job_listing || thread.job" class="wrap-anywhere text-xs text-secondary">{{ (thread.job_listing ?? thread.job).title }}</p>
                            <p class="line-clamp-2 wrap-anywhere text-sm text-secondary">{{ preview(thread) }}</p>
                            <time v-if="thread.messages?.[0]?.created_at" :datetime="thread.messages[0].created_at" class="block text-xs text-secondary">
                                {{ displayDate(thread.messages[0].created_at, { dateStyle: 'medium', timeStyle: 'short' }, language.current) }}
                            </time>
                        </div>
                    </UiLink>
                </li>
            </ul>
        </div>

        <CursorControls :previous="hasPrevious" :next="hasNext" :busy="loading" class="border-t border-subtle p-2"
            @previous="emit('previous')" @next="emit('next')" />
    </aside>
</template>
