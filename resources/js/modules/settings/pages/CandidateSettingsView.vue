<script setup>
import { loadNotificationSettings, saveNotificationSettings } from '@/modules/settings/api';
import { loadCandidateProfile, saveCandidateProfile } from '@/modules/candidate-profile/api';
import { computed, ref } from 'vue';
import { useLanguageStore } from '@/stores/language';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import CandidateFields from '@/components/candidates/CandidateFields.vue';
import { card, primary, useCandidateResource, useMutation } from '../../../composables/candidateWorkspace';
import { fieldPayload, formValues, localization } from '../../candidate-profile/schemas/profileFields';

const alerts = ref({});
const local = ref({});
const languages = useLanguageStore();
const languageFields = computed(() => localization.map((field) => languages.languages.length
    ? { ...field, label: languages.text('candidate.settings.preferredLanguage'), type: 'select', options: languages.languages.map(({ code, name }) => ({ value: code, label: name })) }
    : { ...field, label: languages.text(field.labelKey) }));
const notificationFields = computed(() => [
    { key: 'notify_application_updates', label: languages.text('candidate.settings.applicationUpdates'), type: 'checkbox' },
    { key: 'notify_messages', label: languages.text('candidate.settings.newMessages'), type: 'checkbox' },
]);
const { data, busy, error, refresh } = useCandidateResource(async () => {
    const [settings, profile] = await Promise.all([loadNotificationSettings(), loadCandidateProfile()]);
    alerts.value = settings.data;
    const { preferred_locale, locale } = profile.data.profile;
    local.value = formValues({ locale: preferred_locale ?? locale }, localization);
    return settings;
});
const preferenceChange = useMutation();
const languageChange = useMutation();

async function saveLanguage() {
    await languageChange.mutate(async () => {
        await saveCandidateProfile(fieldPayload(local.value, languageFields.value));
        if (local.value.locale) await languages.change(local.value.locale);
    }, languages.text('candidate.settings.languageSaved'));
}

const { text: uiText } = useLanguageStore();
</script>

<template>
    <PageHeader :title="languages.text('candidate.settings.title')" :description="languages.text('candidate.settings.description')" />
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
    <div v-else-if="data" class="grid gap-4 lg:grid-cols-2">
        <form :class="card" class="space-y-4"
            @submit.prevent="preferenceChange.mutate(() => saveNotificationSettings(alerts), languages.text('candidate.settings.notificationsSaved'))">
            <h2 class="font-semibold text-strong">{{ uiText('navigation.notifications') }}</h2>
            <CandidateFields v-model="alerts" :fields="notificationFields" :errors="preferenceChange.errors.value" />
            <p v-if="preferenceChange.issue.value" role="alert" class="text-sm text-danger">{{ preferenceChange.issue.value }}</p>
            <p v-if="preferenceChange.notice.value" role="status" class="text-sm text-success">{{ preferenceChange.notice.value }}</p>
            <button :class="primary" :disabled="preferenceChange.saving.value">{{ uiText('settings.ui.save-notifications') }}</button>
        </form>
        <form :class="card" class="space-y-4"
            @submit.prevent="saveLanguage">
            <h2 class="font-semibold text-strong">{{ languages.text('candidate.settings.language') }}</h2>
            <CandidateFields v-model="local" :fields="languageFields" :errors="languageChange.errors.value" />
            <p v-if="languageChange.issue.value" role="alert" class="text-sm text-danger">{{ languageChange.issue.value }}</p>
            <p v-if="languageChange.notice.value" role="status" class="text-sm text-success">{{ languageChange.notice.value }}</p>
            <button :class="primary" :disabled="languageChange.saving.value">{{ languages.text('candidate.settings.saveLanguage') }}</button>
        </form>
    </div>
</template>
