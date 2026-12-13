<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import { listBrowserSessions, revokeBrowserSession } from '@/modules/identity/api';
import { useLanguageStore } from '@/stores/language';
import { onMounted, ref } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';
import PageHeader from '@/components/layouts/PageHeader.vue';
import BrowserSessionList from '../components/BrowserSessionList.vue';

const auth = useAuthStore();
const language = useLanguageStore();
const t = language.text;
const sessions = ref([]);
const available = ref(null);
const loading = ref(false);
const error = ref('');
const busy = ref(null);
const message = ref('');

async function readSessions() {
    loading.value = true;
    error.value = '';
    try {
        const { data } = (await listBrowserSessions()).data;
        available.value = data.available;
        sessions.value = data.sessions;
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        loading.value = false;
    }
}

async function endSession(session) {
    if (busy.value) return;
    busy.value = session ?? 'others';
    message.value = '';
    error.value = '';
    try {
        await revokeBrowserSession(session);
        await readSessions();
        message.value = t(session ? 'auth.factor.sessionEnded' : 'auth.factor.otherSessionsEnded');
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        busy.value = null;
    }
}

onMounted(readSessions);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <UiRegion as="section" layout="account" data-test="sessions-page">
    <PageHeader :title="t('auth.browserSessions')">
      <template #actions>
        <UiButton icon="back" variant="ghost" size="sm" :to="auth.homePath">{{ t('auth.backToWorkspace') }}</UiButton>
        <UiButton icon="security" variant="secondary" :to="{ name: 'account-security' }">{{ t('auth.factor.security') }}</UiButton>
      </template>
    </PageHeader>
    <UiText inherit v-if="error" class="rounded-md bg-danger-surface p-3 text-sm text-danger" role="alert">{{ error }}</UiText>
    <UiText inherit v-if="message" class="rounded-md bg-success-surface p-3 text-sm text-success" role="status">{{ message }}</UiText>
    <StateBlock v-if="loading && available === null" state="loading" />
    <StateBlock v-else-if="available === null && error" state="error" :action-label="t('common.retry')" @action="readSessions" />
    <StateBlock v-else-if="available === false" state="empty" :title="uiText('auth.ui.session-management-is-unavailable')" />
    <StateBlock v-else-if="!sessions.length" state="empty" :title="uiText('auth.ui.no-active-browser-sessions-2')" />
    <BrowserSessionList v-else :sessions="sessions" :busy="!!busy" :loading="loading" @end="endSession" />
  </UiRegion>
</template>
