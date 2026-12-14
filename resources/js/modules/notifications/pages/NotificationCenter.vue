<script setup lang="ts">
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useConfirmation } from '@/composables/useConfirmation';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import { computed, inject, nextTick, ref, useTemplateRef, watch, type Ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormField from '@/components/forms/FormField.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import CursorControls from '@/components/navigation/CursorControls.vue';
import NotificationList from '@/components/notifications/NotificationList.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { useNotifications } from '../composables/useNotifications';
import { categories, isCategory, notificationCategories, type NotificationAudience, type NotificationCategory } from '../types';

const props = defineProps<{ audience: NotificationAudience }>();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const { text: t } = useLanguageStore();
const filters = useTemplateRef<InstanceType<typeof UiRegion>>('filters');
const { confirmation, runConfirmed, cancel } = useConfirmation();
const confirmedAll = ref(false);
const selectedCompany = inject<Ref<{ id: number } | undefined>>('selectedEmployerCompany', ref(undefined));
const company = computed(() => {
    if (props.audience !== 'employer') return undefined;
    return typeof route.query.company_id === 'string' ? route.query.company_id : selectedCompany.value?.id;
});
const onlyUnread = computed(() => route.query.unread === '1');
const cursor = computed(() => typeof route.query.cursor === 'string' ? route.query.cursor : undefined);
const category = computed(() => isCategory(route.query.category) ? route.query.category : undefined);
const choices = computed(() => [
    { value: '', label: t('notifications.category.all') },
    ...categories.map((value) => ({ value, label: t(notificationCategories[value].label) })),
]);
const { feed, mutation, markRead } = useNotifications(() => props.audience, company, () => ({
    unread: onlyUnread.value, cursor: cursor.value, category: category.value,
}));
const { data, isFetching, error, refetch } = feed;
const { error: saveError, isPending: saving, reset } = mutation;
const unread = ref(0);
const readableCount = computed(() => t('notifications.unreadCount', undefined, { count: unread.value }));
watch(data, (value) => { if (value) unread.value = value.meta.unread; }, { immediate: true });
watch([company, category, cursor], cancel);
watch(company, () => { unread.value = 0; confirmedAll.value = false; reset(); });

function destination(unread: boolean, kind?: NotificationCategory, page?: string) {
    return { name: `${props.audience}.notifications`, query: { ...route.query, unread: unread ? '1' : undefined, category: kind, cursor: page } };
}

function move(page?: string | null) {
    if (page && !isFetching.value) void router.push(destination(onlyUnread.value, category.value, page));
}

function selectCategory(value: unknown) {
    void router.push(destination(onlyUnread.value, isCategory(value) ? value : undefined));
}

function markAll() {
    if (!category.value) return void mark();
    const context = company.value;
    void runConfirmed(() => ({
        title: t('notifications.inbox.markAllRead'),
        description: t('confirmation.markReadAcrossCategories'),
        confirmLabel: t('notifications.inbox.markAllRead'),
        variant: 'primary',
        disabled: context !== company.value || saving.value || isFetching.value || !unread.value || !!error.value,
    }), () => mark());
}

async function mark(id?: string | number) {
    if (saving.value) return;
    const currentRoute = route.name;
    const context = company.value;
    const resetPage = id == null || (onlyUnread.value && data.value?.data.length === 1);
    confirmedAll.value = false;
    try {
        await markRead(id);
    } catch (reason) { return errorMessage(reason, t('errors.saveFailed')); }
    if (route.name !== currentRoute || company.value !== context) return;
    confirmedAll.value = id == null;
    if (cursor.value && resetPage) await router.replace(destination(onlyUnread.value, category.value));
    await nextTick();
    filters.value?.focus();
}
</script>

<template>
    <PageHeader :title="audience === 'employer' ? t('employer.ui.hiring-updates') : t('navigation.notifications')"
        :description="unread ? readableCount : (audience === 'candidate' ? t('notifications.inbox.intro') : '')">
        <template #actions>
            <UiButton v-if="auth.can('settings.own')" variant="secondary"
                :to="{ name: `${audience}.settings`, query: company ? { company_id: company } : {} }">
                <template #leading><UiIcon name="settings" size="button" /></template>
                {{ t('notifications.preferences.title') }}
            </UiButton>
            <UiButton v-if="unread" :disabled="isFetching || saving || Boolean(error)" variant="secondary" :aria-haspopup="category ? 'dialog' : undefined" @click="markAll">
                <template #leading><UiIcon name="confirm" size="button" /></template>
                {{ t('notifications.inbox.markAllRead') }}
            </UiButton>
        </template>
    </PageHeader>

    <UiConfirmDialog v-bind="confirmation" />
    <UiRegion as="nav" layout="actions" ref="filters" :aria-label="t('navigation.notifications')" class="mb-4 items-center" tabindex="-1">
        <UiButton icon="notifications" :to="destination(false, category)" :variant="onlyUnread ? 'secondary' : 'primary'"
            :aria-current-value="onlyUnread ? 'false' : 'page'">{{ t('candidate.dashboard.allNotifications') }}</UiButton>
        <UiButton icon="notifications" :to="destination(true, category)" :variant="onlyUnread ? 'primary' : 'secondary'"
            :aria-current-value="onlyUnread ? 'page' : 'false'">{{ t('candidate.dashboard.unreadNotifications') }}</UiButton>
        <FormField icon="notifications" :label="t('notifications.category.label')">
            <FormSelect :model-value="category ?? ''" :options="choices" @update:model-value="selectCategory" />
        </FormField>
    </UiRegion>

    <UiText inherit class="sr-only" role="status">{{ data ? readableCount : '' }}</UiText>
    <UiText inherit v-if="saveError && !confirmation.open" role="alert" class="mb-3 text-sm text-danger">{{ errorMessage(saveError, t('errors.saveFailed')) }}</UiText>
    <UiText inherit v-if="confirmedAll" role="status" class="mb-3 text-sm text-success">{{ t('notifications.inbox.allMarkedRead') }}</UiText>
    <NotificationList :entries="data?.data" :audience="audience" :company-id="company" :loading="isFetching" :busy="saving"
        :error="error ? errorMessage(error, t('errors.sectionLoadFailed')) : undefined"
        :empty-title="onlyUnread ? t('notifications.inbox.noUnread') : undefined"
        :empty-action="onlyUnread || category ? t('candidate.dashboard.allNotifications') : undefined"
        @read="mark" @retry="refetch()" @clear="router.push(destination(false))" />
    <CursorControls :previous="Boolean(data?.meta.prev_cursor)" :next="Boolean(data?.meta.next_cursor)" :busy="isFetching || saving"
        class="mt-5" @previous="move(data?.meta.prev_cursor)" @next="move(data?.meta.next_cursor)" />
</template>
