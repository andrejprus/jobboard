<script setup lang="ts">
import { ref, watch } from 'vue';
import { useRoute, type RouteLocationRaw } from 'vue-router';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import UiPopover from '@/components/overlays/UiPopover.vue';
import { useLanguageStore } from '@/stores/language';
import type { NotificationAudience } from '@/modules/notifications/types';
import NotificationDropdown from './NotificationDropdown.vue';

const props = defineProps<{
    unread: number;
    audience: NotificationAudience;
    companyId?: number | string;
    destination: RouteLocationRaw;
    canConfigure?: boolean;
}>();
const route = useRoute();
const { text: t } = useLanguageStore();
const open = ref(false);
watch([() => route.fullPath, () => props.companyId], () => { open.value = false; });
</script>

<template>
    <UiPopover v-model:open="open" class="notification-bell" placement="bottom-end">
        <template #trigger="{ attrs }">
            <UiIconButton v-bind="attrs" :label="t('navigation.unreadNotifications', undefined, { count: unread })"
                data-test="notification-bell" variant="ghost" class="relative">
                <UiIcon name="notifications" size="navigation" />
                <span v-if="unread" aria-hidden="true" class="absolute end-0 top-0 rounded bg-info-surface px-1 text-meta text-info">{{ unread > 99 ? '99+' : unread }}</span>
            </UiIconButton>
        </template>
        <template #default="{ close }">
            <NotificationDropdown :audience="audience" :company-id="companyId" :destination="destination"
                :can-configure="Boolean(canConfigure)" @close="close" />
        </template>
    </UiPopover>
</template>
