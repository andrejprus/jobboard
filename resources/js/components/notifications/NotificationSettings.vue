<script setup lang="ts">
import FormGroup from '@/components/forms/FormGroup.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, ref, watch } from 'vue';
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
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
import { categories, notificationCategories, type NotificationAudience, type NotificationPreferences } from '@/modules/notifications/types';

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
const queryKey = computed(() => ['notification-preferences', accountId.value, props.audience] as const);
const { data, isPending: loading, error: loadError, refetch } = useQuery({
    queryKey,
    queryFn: ({ signal, queryKey: [, , audience] }) => loadNotificationPreferences(audience, { signal, cache: false }),
    enabled: () => Boolean(accountId.value),
    gcTime: 0,
    refetchOnWindowFocus: false,
});
watch(data, (response) => {
    draft.value = response ? { search_digest: response.data.search_digest, in_app: { ...response.data.in_app }, email: { ...response.data.email } } : null;
}, { immediate: true });

const { mutate, error: saveError, isSuccess: saved, isPending: saving, reset } = useMutation({
    mutationFn: ({ key, preferences }: { key: typeof queryKey.value; preferences: NotificationPreferences }) => updateNotificationPreferences(key[2], {
        in_app: { ...preferences.in_app },
        search_digest: preferences.search_digest,
        ...(Object.hasOwn(preferences.email, 'applications') ? { email: { ...preferences.email } } : {}),
    }),
    onSuccess: async (response, { key }) => {
        if (key[1] !== accountId.value || key[2] !== props.audience) return;
        cache.setQueryData(key, response);
        refreshWorkspaceIndicators();
        await cache.invalidateQueries({ queryKey: ['notification-feed', accountId.value, props.audience] });
    },
});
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
                <div class="ui-editor-grid">
                    <FormCheckbox icon="notifications" v-for="category in categories" :key="category" v-model="draft.in_app[category]"
                        :label="t(notificationCategories[category].label)" />
                </div>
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
