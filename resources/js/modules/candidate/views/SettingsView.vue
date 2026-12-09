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
const regionalFields = computed(() => localization.map((field) => field.key === 'locale' && languages.languages.length
    ? { ...field, label: 'Preferred language', type: 'select', options: languages.languages.map(({ code, name }) => ({ value: code, label: name })) }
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

async function saveRegionalSettings() {
    await languageChange.mutate(async () => {
        await candidateApi.patch('/profile', fieldPayload(local.value, regionalFields.value));
        if (local.value.locale) await languages.change(local.value.locale);
    }, 'Regional preferences saved.');
}
</script>

<template>
    <PageHeader title="Account settings" description="Manage your notification and regional preferences." />
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="refresh()" />
    <div v-else-if="data" class="grid gap-4 lg:grid-cols-2">
        <form :class="card" class="space-y-4"
            @submit.prevent="preferenceChange.mutate(() => candidateApi.patch('/settings', alerts), 'Notification settings saved.')">
            <h2 class="font-semibold text-slate-900">Notifications</h2>
            <CandidateFields v-model="alerts" :fields="notificationFields" />
            <p v-if="preferenceChange.issue.value" role="alert" class="text-sm text-red-700">{{ preferenceChange.issue.value }}</p>
            <p v-if="preferenceChange.notice.value" role="status" class="text-sm text-emerald-700">{{ preferenceChange.notice.value }}</p>
            <button :class="primary" :disabled="preferenceChange.saving.value">Save notifications</button>
        </form>
        <form :class="card" class="space-y-4"
            @submit.prevent="saveRegionalSettings">
            <h2 class="font-semibold text-slate-900">Language and time zone</h2>
            <CandidateFields v-model="local" :fields="regionalFields" />
            <p v-if="languageChange.issue.value" role="alert" class="text-sm text-red-700">{{ languageChange.issue.value }}</p>
            <p v-if="languageChange.notice.value" role="status" class="text-sm text-emerald-700">{{ languageChange.notice.value }}</p>
            <button :class="primary" :disabled="languageChange.saving.value">Save regional preferences</button>
        </form>
    </div>
</template>
