<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/layouts/PageHeader.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import CursorControls from '@/components/navigation/CursorControls.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { moment, useMutation } from '@/composables/candidateWorkspace';
import { refreshWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { CandidateNotification, CandidateNotificationPage } from '@/types/openapi.generated';
import { listCandidateNotifications, readAllCandidateNotifications, readCandidateNotification } from '../api';

const route = useRoute();
const router = useRouter();
const language = useLanguageStore();
const { text: t } = language;
const onlyUnread = computed(() => route.query.unread === '1');
const cursor = computed(() => typeof route.query.cursor === 'string' ? route.query.cursor : undefined);
const filters = ref<HTMLElement | null>(null);
const results = shallowRef<CandidateNotificationPage | null>(null);
const unreadCount = ref(0);
const unreadLabel = computed(() => t('notifications.unreadCount', undefined, { count: unreadCount.value }));
const loading = ref(true);
const error = ref('');
const refresh = ref(0);
const { issue, notice, saving, mutate } = useMutation();

watch([onlyUnread, cursor, () => language.current, refresh], async ([unread, page], previous, onCleanup) => {
    const controller = new AbortController();
    const { signal } = controller;
    onCleanup(() => controller.abort());
    if (previous[0] !== unread || previous[1] !== page) results.value = null;
    loading.value = true;
    error.value = '';

    try {
        const response = await listCandidateNotifications({
            signal,
            params: { pagination: 'cursor', cursor: page, unread: unread ? 1 : undefined },
        });
        if (signal.aborted) return;
        results.value = response;
        unreadCount.value = response.meta.unread;
    } catch (reason) {
        if (!signal.aborted) error.value = errorMessage(reason, t('errors.sectionLoadFailed'));
    } finally {
        if (!signal.aborted) loading.value = false;
    }
}, { immediate: true });

function filterRoute(unread: boolean, page?: string) {
    return {
        name: 'candidate.notifications',
        query: { ...route.query, unread: unread ? '1' : undefined, cursor: page },
    };
}

function move(page?: string | null) {
    if (page && !loading.value) void router.push(filterRoute(onlyUnread.value, page));
}

async function markRead(entry?: CandidateNotification) {
    const resetPage = !entry || (onlyUnread.value && results.value?.data.length === 1);
    const saved = await mutate(async () => {
        if (entry) {
            await readCandidateNotification(entry.id);
        } else {
            await readAllCandidateNotifications();
        }
    }, entry ? '' : t('notifications.inbox.allMarkedRead'));

    if (!saved) return;
    refreshWorkspaceIndicators();
    if (route.name !== 'candidate.notifications') return;
    if (cursor.value && resetPage) {
        await router.replace(filterRoute(onlyUnread.value));
    } else {
        refresh.value++;
    }
    await nextTick();
    filters.value?.focus();
}
</script>

<template>
    <PageHeader :title="t('navigation.notifications')"
        :description="unreadCount ? unreadLabel : t('notifications.inbox.intro')">
        <template #actions>
            <UiButton v-if="unreadCount" :disabled="loading || saving" variant="secondary" @click="markRead()">
                <template #leading><UiIcon name="confirm" size="button" /></template>
                {{ t('notifications.inbox.markAllRead') }}
            </UiButton>
        </template>
    </PageHeader>

    <nav ref="filters" :aria-label="t('navigation.notifications')" class="mb-4 flex flex-wrap gap-2" tabindex="-1">
        <UiButton :to="filterRoute(false)" :variant="onlyUnread ? 'secondary' : 'primary'"
            :aria-current-value="onlyUnread ? 'false' : 'page'">
            {{ t('candidate.dashboard.allNotifications') }}
        </UiButton>
        <UiButton :to="filterRoute(true)" :variant="onlyUnread ? 'primary' : 'secondary'"
            :aria-current-value="onlyUnread ? 'page' : 'false'">
            {{ t('candidate.dashboard.unreadNotifications') }}
        </UiButton>
    </nav>

    <p class="sr-only" role="status">{{ results ? unreadLabel : '' }}</p>
    <p v-if="issue" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</p>
    <p v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</p>
    <StateBlock v-if="loading && !results" state="loading" />
    <StateBlock v-if="error" state="error" :message="error" :action-label="t('common.retry')" @action="refresh++" />
    <StateBlock v-else-if="results && !results.data.length"
        :title="onlyUnread ? t('notifications.inbox.noUnread') : t('notifications.ui.no-notifications')"
        :action-label="onlyUnread ? t('candidate.dashboard.allNotifications') : undefined"
        @action="router.push(filterRoute(false))" />

    <ul v-if="results?.data.length" role="list" class="space-y-3" :aria-busy="loading || undefined">
        <UiCard v-for="entry in results.data" :key="entry.id" as="li" padding="md">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <UiHeading as="h2" size="sm" class="min-w-0 wrap-anywhere">{{ entry.title }}</UiHeading>
                <div class="flex flex-wrap items-center gap-2">
                    <UiBadge v-if="!entry.read_at" size="sm" variant="info">{{ t('navigation.ui.unread') }}</UiBadge>
                    <time v-if="entry.created_at" :datetime="entry.created_at" class="text-sm text-secondary">{{ moment(entry.created_at) }}</time>
                </div>
            </div>
            <RichTextContent :value="entry.message_document ?? entry.message" class="mt-2 wrap-anywhere text-sm text-secondary" />
            <UiButton v-if="!entry.read_at" variant="secondary" class="mt-3" :disabled="saving || loading"
                @click="markRead(entry)">{{ t('notifications.ui.mark-as-read') }}</UiButton>
        </UiCard>
    </ul>
    <CursorControls :previous="Boolean(results?.meta.prev_cursor)" :next="Boolean(results?.meta.next_cursor)"
        :busy="loading || saving" class="mt-5" @previous="move(results?.meta.prev_cursor)" @next="move(results?.meta.next_cursor)" />
</template>
