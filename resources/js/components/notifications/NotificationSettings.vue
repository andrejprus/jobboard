<script setup lang="ts">
import FormGroup from '@/components/forms/FormGroup.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, ref, watch } from 'vue';
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormCheckboxGroup from '@/components/forms/FormCheckboxGroup.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { DigestFrequency } from '@/generated/enums';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { refreshWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';
import { errorMessage } from '@/localization/apiErrors';
import type { AccountResponse } from '@/types/openapi.generated';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { loadNotificationPreferences, updateNotificationPreferences } from '@/modules/notifications/api';
import {
    categories, notificationCategories, type NotificationAudience, type NotificationCategory, type NotificationPreferences,
} from '@/modules/notifications/types';

const props = defineProps<{ audience: NotificationAudience }>();
const auth = useAuthStore();
const accountId = computed(() => (auth.user as AccountResponse['data'] | null)?.id);
const { text: t } = useLanguageStore();
const cache = useQueryClient();
const frequencies = computed(() => [
    { value: DigestFrequency.Off, label: t('enums.digest_frequency.off.label') },
    { value: DigestFrequency.Daily, label: t('enums.digest_frequency.daily.label') },
    { value: DigestFrequency.Weekly, label: t('enums.digest_frequency.weekly.label') },
]);
const draft = ref<NotificationPreferences | null>(null);
const inAppCategories = computed<NotificationCategory[]>({
    get: () => categories.filter(category => draft.value?.in_app[category]),
    set(selected) {
        const preferences = draft.value?.in_app;
        if (!preferences) return;
        for (const category of categories) preferences[category] = selected.includes(category);
    },
});
const queryKey = computed(() => ['notification-preferences', accountId.value, props.audience] as const);
const { data, isPending: loading, error: loadError, refetch } = useQuery({
    queryKey,
    queryFn: ({ signal, queryKey: [, , audience] }) => loadNotificationPreferences(audience, { signal, cache: false }),
    enabled: () => Boolean(accountId.value),
    gcTime: 0,
    refetchOnWindowFocus: false,
});
function editable(preferences: NotificationPreferences): NotificationPreferences {
    return { search_digest: preferences.search_digest, in_app: { ...preferences.in_app }, email: { ...preferences.email } };
}

const dirty = computed(() => {
    const form = draft.value;
    const saved = data.value?.data;
    return Boolean(form && saved && (form.search_digest !== saved.search_digest
        || form.email.applications !== saved.email.applications
        || categories.some(category => form.in_app[category] !== saved.in_app[category])));
});

watch([data, queryKey], ([response, key], [previous, previousKey]) => {
    if (!response) {
        draft.value = null;
        return;
    }
    const next = editable(response.data);
    const form = draft.value;
    // Refresh untouched fields without transferring edits to a different account.
    if (form && previous && key === previousKey) {
        const saved = previous.data;
        if (form.search_digest !== saved.search_digest) next.search_digest = form.search_digest;
        if (form.email.applications !== saved.email.applications) next.email.applications = form.email.applications;
        for (const category of categories) {
            if (form.in_app[category] !== saved.in_app[category]) next.in_app[category] = form.in_app[category];
        }
    }
    draft.value = next;
}, { immediate: true });

const { mutate, error: saveError, isSuccess: saved, isPending: saving, reset } = useMutation({
    mutationFn: ({ key, preferences }: { key: typeof queryKey.value; preferences: NotificationPreferences }) => updateNotificationPreferences(key[2], {
        in_app: { ...preferences.in_app },
        search_digest: preferences.search_digest,
        ...(Object.hasOwn(preferences.email, 'applications') ? { email: { ...preferences.email } } : {}),
    }),
    onSuccess: async (response, { key }) => {
        await cache.cancelQueries({ queryKey: key, exact: true });
        if (key[1] !== accountId.value || key[2] !== props.audience) return;
        draft.value = editable(response.data);
        cache.setQueryData(key, response);
        refreshWorkspaceIndicators();
        await cache.invalidateQueries({ queryKey: ['notification-feed', accountId.value, props.audience] });
    },
});
watch(queryKey, () => reset());
defineExpose({ dirty, saving });
</script>

<template>
    <UiCard as="section" id="notification-settings" padding="md" class="min-w-0 space-y-4">
        <UiHeading as="h2" size="md" class="ui-editor-heading"><UiIcon name="notifications" decorative />{{ t('notifications.preferences.title') }}</UiHeading>
        <StateBlock v-if="loading && !draft" state="loading" />
        <StateBlock v-else-if="loadError && !draft" state="error" :message="errorMessage(loadError, t('errors.sectionLoadFailed'))"
            :action-label="t('common.retry')" @action="refetch()" />
        <UiForm :validation-route="audience === 'employer' ? 'audience.employer.notifications.preferences.update' : 'audience.candidate.notifications.preferences.update'" :validation-values="draft" v-else-if="draft" class="ui-editor-form" @submit="mutate({ key: queryKey, preferences: draft })">
            <FormGroup class="ui-editor-group space-y-2" icon="category" :legend="t('notifications.preferences.inApp')" :disabled="saving" @change="reset()">
                <p class="text-sm text-secondary">{{ t('notifications.preferences.inAppHint') }}</p>
                <FormCheckboxGroup v-model="inAppCategories" :values="categories" :disabled="saving"
                    icon="notifications" :all-label="t('notifications.category.all')" class="ui-editor-grid">
                    <FormCheckbox v-for="category in categories" :key="category" :value="category"
                        :icon="notificationCategories[category].icon" :label="t(notificationCategories[category].label)" />
                </FormCheckboxGroup>
            </FormGroup>
            <FormGroup class="ui-editor-group space-y-2" icon="email" :legend="t('common.ui.email')" :disabled="saving" @change="reset()">
                <FormField name="search_digest" :label="t('notifications.preferences.digest')" :description="t('notifications.preferences.digestHint')">
                    <FormSelect v-model="draft.search_digest" :empty-value="DigestFrequency.Off" :options="frequencies" icon="email" />
                </FormField>
                <FormCheckbox v-if="Object.hasOwn(draft.email, 'applications')" icon="email" v-model="draft.email.applications" :label="t('employer.settings.applicationEmails')" />
            </FormGroup>
            <p v-if="saveError" role="alert" class="text-sm text-danger">{{ errorMessage(saveError, t('errors.saveFailed')) }}</p>
            <p v-if="saved" role="status" class="text-sm text-success">{{ t('candidate.settings.notificationsSaved') }}</p>
            <div class="ui-editor-actions">
                <UiButton icon="save" type="submit" :loading="saving">{{ t('settings.ui.save-notifications') }}</UiButton>
            </div>
        </UiForm>
    </UiCard>
</template>
