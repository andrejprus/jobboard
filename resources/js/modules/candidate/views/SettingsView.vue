<script setup>
import { computed, ref } from 'vue';
import { useLanguageStore } from '@/stores/language';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import CandidateFields from '../components/CandidateFields.vue';
import candidateApi from '../api';
import { card, primary, useCandidateResource, useMutation } from '../career';
import { fieldPayload, formValues, localization } from '../profileFields';

const alerts = ref({});
const local = ref({});
const languages = useLanguageStore();
const languageFields = computed(() => localization.map((field) => field.key === 'locale' && languages.languages.length
    ? { ...field, label: languages.text('candidate.settings.preferredLanguage'), type: 'select', options: languages.languages.map(({ code, name }) => ({ value: code, label: name })) }
    : field));
const notificationFields = [
    { key: 'notify_application_updates', label: 'Application updates', type: 'checkbox' },
    { key: 'notify_messages', label: 'New messages', type: 'checkbox' },
];
const { data, busy, error, refresh } = useCandidateResource(async () => {
    const [settings, profile] = await Promise.all([candidateApi.get('/settings'), candidateApi.get('/profile')]);
    alerts.value = settings.data;
    local.value = formValues(profile.data.profile, localization);
    return settings;
});
const preferenceChange = useMutation();
const languageChange = useMutation();

async function saveLanguage() {
    await languageChange.mutate(async () => {
        await candidateApi.patch('/profile', fieldPayload(local.value, languageFields.value));
        if (local.value.locale) await languages.change(local.value.locale);
    }, languages.text('candidate.settings.languageSaved'));
}
</script>

<template>
    <PageHeader :title="languages.text('candidate.settings.title')" :description="languages.text('candidate.settings.description')" />
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="refresh()" />
    <div v-else-if="data" class="grid gap-4 lg:grid-cols-2">
        <form :class="card" class="space-y-4"
            @submit.prevent="preferenceChange.mutate(() => candidateApi.patch('/settings', alerts), 'Notification settings saved.')">
            <h2 class="font-semibold text-strong">Notifications</h2>
            <CandidateFields v-model="alerts" :fields="notificationFields" />
            <p v-if="preferenceChange.issue.value" role="alert" class="text-sm text-danger">{{ preferenceChange.issue.value }}</p>
            <p v-if="preferenceChange.notice.value" role="status" class="text-sm text-success">{{ preferenceChange.notice.value }}</p>
            <button :class="primary" :disabled="preferenceChange.saving.value">Save notifications</button>
        </form>
        <form :class="card" class="space-y-4"
            @submit.prevent="saveLanguage">
            <h2 class="font-semibold text-strong">{{ languages.text('candidate.settings.language') }}</h2>
            <CandidateFields v-model="local" :fields="languageFields" />
            <p v-if="languageChange.issue.value" role="alert" class="text-sm text-danger">{{ languageChange.issue.value }}</p>
            <p v-if="languageChange.notice.value" role="status" class="text-sm text-success">{{ languageChange.notice.value }}</p>
            <button :class="primary" :disabled="languageChange.saving.value">{{ languages.text('candidate.settings.saveLanguage') }}</button>
        </form>
    </div>
</template>
