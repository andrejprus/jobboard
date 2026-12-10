<script setup lang="ts">
import StateBlock from '@/components/feedback/StateBlock.vue';
import NotificationItem from './NotificationItem.vue';
import { useLanguageStore } from '@/stores/language';
import type { NotificationAudience, NotificationEntry } from '@/modules/notifications/types';

defineProps<{
    entries?: NotificationEntry[];
    audience: NotificationAudience;
    companyId?: number | string;
    loading?: boolean;
    busy?: boolean;
    compact?: boolean;
    error?: string;
    emptyTitle?: string;
    emptyAction?: string;
}>();
defineEmits<{ read: [id: number | string]; navigate: []; retry: []; clear: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <StateBlock v-if="loading && !entries" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" :action-label="t('common.retry')" @action="$emit('retry')" />
    <StateBlock v-else-if="!entries?.length" :title="emptyTitle ?? t('notifications.ui.no-notifications')"
        :action-label="emptyAction" @action="$emit('clear')" />
    <ul v-else role="list" class="space-y-2" :aria-busy="loading || undefined">
        <NotificationItem v-for="entry in entries" :key="entry.id" :entry="entry" :audience="audience"
            :company-id="companyId" :compact="compact" :busy="loading || busy" @read="$emit('read', $event)" @navigate="$emit('navigate')" />
    </ul>
</template>
