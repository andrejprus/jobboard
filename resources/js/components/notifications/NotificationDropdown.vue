<script setup lang="ts">
import { computed } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import { useNotifications } from '@/modules/notifications/composables/useNotifications';
import type { NotificationAudience } from '@/modules/notifications/types';
import NotificationList from './NotificationList.vue';

const props = defineProps<{ audience: NotificationAudience; companyId?: number | string; destination: RouteLocationRaw; canConfigure: boolean }>();
const emit = defineEmits<{ close: [] }>();
const { text: t } = useLanguageStore();
const { feed, mutation, markRead } = useNotifications(() => props.audience, () => props.companyId, { limit: 5 });
const { data, isFetching, error, refetch } = feed;
const { error: saveError, isPending: saving } = mutation;
const settings = computed(() => ({
    name: `${props.audience}.settings`,
    ...(props.companyId ? { query: { company_id: props.companyId } } : {}),
}));

async function mark(id?: number | string) {
    try { await markRead(id); } catch { /* The mutation exposes the error to the panel. */ }
}
</script>

<template>
    <section class="space-y-3" aria-labelledby="notification-dropdown-title" data-test="notification-dropdown">
        <UiHeading as="h2" size="sm" id="notification-dropdown-title">{{ t('navigation.notifications') }}</UiHeading>
        <p v-if="saveError" role="alert" class="text-sm text-danger">{{ errorMessage(saveError, t('errors.saveFailed')) }}</p>
        <NotificationList :entries="data?.data" :audience="audience" :company-id="companyId" compact :loading="isFetching" :busy="saving"
            :error="error ? errorMessage(error, t('errors.sectionLoadFailed')) : undefined"
            @read="mark" @retry="refetch()" @navigate="emit('close')" />
        <div class="flex flex-wrap gap-2 border-t border-subtle pt-3">
            <UiButton icon="confirm" v-if="data?.meta.unread" size="sm" variant="secondary" :disabled="saving || isFetching" @click="mark()">
                {{ t('notifications.inbox.markAllRead') }}
            </UiButton>
            <UiButton icon="notifications" :to="destination" size="sm" variant="secondary" @click="emit('close')">{{ t('candidate.dashboard.allNotifications') }}</UiButton>
            <UiButton icon="settings" v-if="canConfigure" :to="settings" size="sm" variant="secondary" @click="emit('close')">{{ t('notifications.preferences.title') }}</UiButton>
        </div>
    </section>
</template>
