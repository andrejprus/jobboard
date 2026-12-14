<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, ref, watch } from 'vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { dateGroups, fileSize, messageTime, safeAttachmentLink, safeAvatar } from '@/modules/messaging/schemas/chatData.js';

const props = defineProps({
    partner: { type: Object, required: true },
    messages: { type: Array, required: true },
    userId: Number,
    jobTitle: String,
    desktop: Boolean,
    selected: Number,
    older: Number,
    firstUnread: Number,
    loading: Boolean,
    earlierLoading: Boolean,
    error: String,
    earlierError: String,
    contextAvailable: Boolean,
    reportsAvailable: Boolean,
    threadRevision: Number,
    outboundRevision: Number,
    inbox: Object,
    loadEarlier: { type: Function, required: true },
});
const emit = defineEmits(['report', 'context', 'retry']);
const feed = ref(null);
const newMessages = ref(false);
const restoring = ref(false);
const received = ref(0);
const language = useLanguageStore();
const { text: uiText } = language;
const groups = computed(() => dateGroups(props.messages, language.current, props.firstUnread));

const own = (message) => Number(props.userId) === Number(message.sender_id);
const attachments = (message) => (message.attachments ?? []).filter((item) => safeAttachmentLink(item.download_url));

function openContext(event) {
    event.currentTarget.focus({ preventScroll: true });
    emit('context');
}

function nearBottom() {
    const element = feed.value;
    return !element || element.scrollHeight - element.scrollTop - element.clientHeight <= 96;
}

function bottom() {
    if (feed.value) feed.value.scrollTop = feed.value.scrollHeight;
    newMessages.value = false;
}

async function earlier() {
    const element = feed.value;
    if (!element || restoring.value || props.earlierLoading || props.older == null) return;
    const revision = props.threadRevision;
    const top = element.getBoundingClientRect().top;
    const visible = [...element.querySelectorAll('[data-message-id]')].find((item) => item.getBoundingClientRect().bottom > top);
    const offset = visible?.getBoundingClientRect().top;
    const height = element.scrollHeight;
    const scrollTop = element.scrollTop;
    const focused = document.activeElement?.matches('[data-test="older-messages"]');
    restoring.value = true;
    try {
        if (await props.loadEarlier()) {
            await nextTick();
            if (element === feed.value && revision === props.threadRevision) {
                if (visible?.isConnected && offset != null) {
                    element.scrollTop += visible.getBoundingClientRect().top - offset;
                } else {
                    element.scrollTop = scrollTop + (element.scrollHeight - height);
                }
                if (focused && !element.querySelector('[data-test="older-messages"]')) element.focus({ preventScroll: true });
            }
        }
    } finally {
        restoring.value = false;
    }
}

function scrolled() {
    const element = feed.value;
    if (!element || restoring.value) return;
    if (nearBottom()) newMessages.value = false;
    if (!props.earlierError && element.scrollHeight > element.clientHeight && element.scrollTop <= 24) earlier();
}

watch(() => props.threadRevision, () => {
    newMessages.value = false;
    received.value = 0;
});
watch(() => props.messages, async (messages, previous) => {
    if (!messages.length || restoring.value) return;
    const follow = !previous.length || nearBottom();
    const last = previous.at(-1)?.id;
    if (last == null || messages.at(-1)?.id > last) {
        await nextTick();
        if (follow) bottom();
        else newMessages.value = true;
    }
    if (last != null) {
        const known = new Set(previous.map((message) => message.id));
        const incoming = messages.filter((message) => message.id > previous[0].id && !own(message) && !known.has(message.id));
        received.value += incoming.length;
    }
});
watch(() => props.outboundRevision, async () => {
    await nextTick();
    bottom();
});

</script>

<template>
    <section class="flex min-h-0 min-w-0 flex-col bg-canvas" aria-labelledby="chat-thread-heading" data-test="chat-thread">
        <header class="flex min-w-0 shrink-0 items-center gap-2 border-b border-subtle bg-surface px-3 py-3 sm:px-4">
            <UiIconButton v-if="!desktop" :to="inbox" variant="ghost" class="shrink-0"
                :label="uiText('messages.ui.back-to-conversations')" icon="back" data-test="chat-back" />
            <UiAvatar v-if="selected" :name="partner.name || uiText('messages.contact')" :src="safeAvatar(partner.avatar_url ?? partner.avatar)" size="sm" decorative />
            <div class="min-w-0 flex-1">
                <component :is="desktop ? 'h2' : 'h1'" id="chat-thread-heading" tabindex="-1" class="wrap-anywhere text-base font-semibold text-strong" data-test="chat-partner">
                    {{ partner.name || uiText('messages.conversation') }}
                </component>
                <p v-if="jobTitle" class="wrap-anywhere text-sm text-secondary">{{ jobTitle }}</p>
            </div>
            <UiButton unstyled v-if="!desktop && contextAvailable" type="button"
                class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-md text-secondary hover:bg-surface-muted"
                :aria-label="uiText('messages.ui.conversation-details')" data-test="chat-context-toggle" @click="openContext"><UiIcon name="info" size="button" /></UiButton>
        </header>

        <StateBlock v-if="loading" class="m-auto" state="loading" :title="uiText('messages.ui.loading-messages')" />
        <StateBlock v-else-if="error" class="m-auto" state="error" :message="error"
            :action-label="selected ? uiText('jobs.search.retry') : undefined" @action="emit('retry')" />
        <template v-else>
            <p class="sr-only" role="status">{{ received ? uiText('messages.newInConversation', undefined, { count: received }) : '' }}</p>
            <div ref="feed" class="chat-feed min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain p-3 sm:p-4"
                role="region" :aria-label="uiText('messages.ui.message-history')" tabindex="0" data-test="chat-feed" @scroll.passive="scrolled">
                <div v-if="older != null" class="text-center">
                    <UiButton type="button" variant="secondary" icon="refresh" :loading="earlierLoading"
                        :loading-label="uiText('messages.ui.loading-earlier-messages')" data-test="older-messages" @click="earlier">
                        {{ earlierLoading ? uiText('messages.ui.loading-earlier-messages') : uiText('messages.ui.load-earlier-messages') }}
                    </UiButton>
                    <p v-if="earlierError" class="mt-1 text-sm text-danger" role="alert">{{ earlierError }}</p>
                </div>
                <p v-if="!messages.length" class="py-6 text-center text-sm text-secondary">{{ uiText('messages.thread.empty') }}</p>
                <section v-for="group in groups" :key="group.date" :aria-label="group.date || uiText('messages.history.earlier')" class="space-y-2">
                    <h3 class="py-1 text-center text-meta font-medium text-muted" data-test="message-date">{{ group.date || uiText('messages.history.earlier') }}</h3>
                    <ol>
                        <li v-for="{ message, unread, continuation } in group.messages" :key="message.id"
                            :class="continuation ? 'mt-1' : 'mt-3'" data-test="message" :data-message-id="message.id"
                            :data-message-continuation="continuation || undefined">
                            <p v-if="unread" class="mb-3 border-b border-subtle pb-2 text-center text-meta font-medium text-info" data-test="unread-boundary">
                                {{ uiText('messages.thread.unreadBoundary') }}
                            </p>
                            <div class="flex min-w-0" :class="own(message) ? 'justify-end' : 'justify-start'">
                                <div class="min-w-0 chat-bubble space-y-1 rounded-xl border border-subtle px-3 py-2"
                                    :class="own(message) ? 'bg-info-surface' : 'bg-surface'">
                                    <span :class="continuation || own(message) ? 'sr-only' : 'block text-meta font-medium text-secondary'">{{ own(message) ? uiText('messages.ui.you') : (message.sender?.name || partner.name || uiText('messages.contact')) }}</span>
                                    <p v-if="message.content" class="wrap-anywhere whitespace-pre-wrap text-sm text-strong">{{ message.content }}</p>
                                    <ul v-if="attachments(message).length" :aria-label="uiText('messages.ui.attachments')" class="space-y-1">
                                        <li v-for="item in attachments(message)" :key="item.id">
                                            <UiButton :href="safeAttachmentLink(item.download_url)" :disabled="!safeAttachmentLink(item.download_url)"
                                                icon="download" variant="secondary" download class="max-w-full">
                                                <span class="min-w-0 wrap-anywhere">{{ item.name || uiText('messages.attachment') }}</span>
                                                <span v-if="item.size_bytes != null" class="shrink-0 text-xs text-secondary">{{ fileSize(item.size_bytes) }}</span>
                                            </UiButton>
                                            <UiLink v-if="safeAttachmentLink(item.preview_url) && ['image/jpeg', 'image/png', 'image/webp'].includes(item.mime)"
                                                :href="safeAttachmentLink(item.preview_url) ?? undefined" purpose="record"
                                                :aria-label="item.name ? `${uiText('common.ui.preview')} ${item.name}` : uiText('common.ui.preview')"
                                                class="mt-1 inline-flex min-h-11 max-w-full flex-col items-start gap-1 py-1 text-sm" target="_blank" rel="noopener" referrerpolicy="same-origin">
                                                <img :src="safeAttachmentLink(item.preview_url)"
                                                    alt="" loading="lazy" decoding="async" class="max-h-48 max-w-full rounded-md object-contain" />
                                                <span class="inline-flex items-center gap-2"><UiIcon name="view" size="inline" /> {{ uiText('common.ui.preview') }}</span>
                                            </UiLink>
                                            <UiButton v-else-if="safeAttachmentLink(item.preview_url)" :href="safeAttachmentLink(item.preview_url)"
                                                :aria-label="item.name ? `${uiText('common.ui.preview')} ${item.name}` : uiText('common.ui.preview')"
                                                class="mt-1" icon="view" variant="ghost" size="sm" target="_blank" rel="noopener" referrerpolicy="same-origin">
                                                {{ uiText('common.ui.preview') }}
                                            </UiButton>
                                        </li>
                                    </ul>
                                    <div class="flex flex-wrap items-center justify-between gap-x-3">
                                        <time :datetime="message.created_at" class="text-xs text-muted">{{ messageTime(message.created_at) }}</time>
                                        <UiButton unstyled v-if="reportsAvailable && !own(message)" type="button" class="min-h-11 rounded px-2 text-xs text-secondary underline hover:bg-surface-muted"
                                            :aria-label="uiText('messages.ui.report-message')" @click="emit('report', message.id)"><UiIcon name="flag" size="inline" /> {{ uiText('messages.ui.report-message') }}</UiButton>
                                    </div>
                                </div>
                            </div>
                        </li>
                    </ol>
                </section>
            </div>
            <div v-if="newMessages" class="flex shrink-0 justify-center border-t border-subtle p-1">
                <UiButton icon="expand" type="button" variant="secondary" @click="bottom">
                    {{ uiText('messages.ui.go-to-new-messages') }}
                </UiButton>
            </div>
            <slot />
        </template>
    </section>
</template>
