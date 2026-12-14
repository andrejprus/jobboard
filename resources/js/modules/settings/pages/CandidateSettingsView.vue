<script setup>
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import NotificationSettings from '@/components/notifications/NotificationSettings.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useDraftGuard } from '@/composables/useDraftGuard';
import { loadCandidateProfile, saveCandidateProfile } from '@/modules/candidate-profile/api';
import { computed, ref, useTemplateRef, watch } from 'vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import CandidateFields from '@/components/candidates/CandidateFields.vue';
import { card, primary, useCandidateResource, useMutation } from '../../../composables/candidateWorkspace';
import { fieldPayload, formValues, localization } from '../../candidate-profile/schemas/profileFields';

const local = ref({});
const savedLocale = ref('');
const notifications = useTemplateRef('notifications');
const auth = useAuthStore();
const languages = useLanguageStore();
const languageFields = computed(() => localization.map((field) => languages.languages.length
    ? { ...field, label: languages.text('candidate.settings.preferredLanguage'), type: 'select', options: languages.languages.map(({ code, name }) => ({ value: code, label: name })) }
    : { ...field, label: languages.text(field.labelKey) }));
const { data, busy, error, errorState, refresh } = useCandidateResource(() => loadCandidateProfile());
watch(data, (account) => {
    const { preferred_locale, locale } = account?.profile ?? {};
    local.value = formValues({ locale: preferred_locale ?? locale }, localization);
    savedLocale.value = local.value.locale ?? '';
});
watch(() => auth.user?.id, (id) => {
    local.value = {};
    savedLocale.value = '';
    if (id) refresh();
});
const languageChange = useMutation();
const { confirmation } = useDraftGuard(
    () => (local.value.locale ?? '') !== savedLocale.value || Boolean(notifications.value?.dirty),
    () => languageChange.saving.value || Boolean(notifications.value?.saving),
);

async function saveLanguage() {
    const account = auth.user?.id;
    await languageChange.mutate(async () => {
        const changes = fieldPayload(local.value, languageFields.value);
        await saveCandidateProfile(changes);
        if (account !== auth.user?.id) return;
        if (changes.locale) await languages.change(changes.locale);
        if (account === auth.user?.id) savedLocale.value = changes.locale ?? '';
    }, languages.text('candidate.settings.languageSaved'));
}

const { text: uiText } = useLanguageStore();
</script>

<template>
    <PageHeader :title="languages.text('candidate.settings.title')" :description="languages.text('candidate.settings.description')" />
    <StateBlock v-if="busy" state="loading" layout="form" />
    <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
    <UiRegion v-else-if="data" class="grid gap-4 lg:grid-cols-2">
        <NotificationSettings ref="notifications" audience="candidate" />
        <UiForm validation-route="audience.candidate.profile.update" :class="card" class="ui-editor-form"
            @submit="saveLanguage">
            <UiHeading as="h2" class="font-semibold text-strong">{{ languages.text('candidate.settings.language') }}</UiHeading>
            <FormErrorSummary :errors="languageChange.errors.value" focus-on-error />
            <CandidateFields v-model="local" :fields="languageFields" :errors="languageChange.errors.value" :loading="languageChange.saving.value" />
            <UiText inherit v-if="languageChange.issue.value" role="alert" class="text-sm text-danger">{{ languageChange.issue.value }}</UiText>
            <UiText inherit v-if="languageChange.notice.value" role="status" class="text-sm text-success">{{ languageChange.notice.value }}</UiText>
            <UiRegion class="ui-editor-actions">
                <UiButton type="submit" :class="primary" :loading="languageChange.saving.value"><UiIcon name="save" size="inline" /> {{ languages.text('candidate.settings.saveLanguage') }}</UiButton>
            </UiRegion>
        </UiForm>
    </UiRegion>
    <UiConfirmDialog v-bind="confirmation" />
</template>
