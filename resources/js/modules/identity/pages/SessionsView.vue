<script setup>
import UiHeading from '@/components/ui/UiHeading.vue';
import { listBrowserSessions, revokeBrowserSession } from '@/modules/identity/api';
import { useLanguageStore } from '@/stores/language';
import { formatDate } from '@/localization/format';
import { computed, onMounted, ref } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const language = useLanguageStore();
const t = language.text;
const sessions = ref([]);
const available = ref(null);
const loading = ref(false);
const error = ref('');
const busy = ref(null);
const message = ref('');
const hasOthers = computed(() => sessions.value.some((session) => !session.current));
const date = (value) => formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current);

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
  <section class="w-full min-w-0 space-y-5 py-6 sm:py-8">
    <div class="ui-section-flow">
      <RouterLink :to="auth.homePath" class="justify-self-start text-sm font-semibold text-primary hover:underline">{{ t('auth.backToWorkspace') }}</RouterLink>
      <UiHeading as="h1" class="text-page-title text-strong">{{ t('auth.browserSessions') }}</UiHeading>
      <RouterLink :to="{ name: 'account-security' }" class="inline-flex min-h-11 items-center justify-self-start text-sm font-semibold text-primary hover:underline">{{ t('auth.factor.security') }}</RouterLink>
    </div>
    <p v-if="error" class="rounded-md bg-danger-surface p-3 text-sm text-danger" role="alert">{{ error }}</p>
    <p v-if="message" class="rounded-md bg-success-surface p-3 text-sm text-success" role="status">{{ message }}</p>
    <StateBlock v-if="loading && available === null" state="loading" />
    <StateBlock v-else-if="available === null && error" state="error" :action-label="t('common.retry')" @action="readSessions" />
    <StateBlock v-else-if="available === false" state="empty" :title="uiText('auth.ui.session-management-is-unavailable')" />
    <StateBlock v-else-if="!sessions.length" state="empty" :title="uiText('auth.ui.no-active-browser-sessions-2')" />
    <template v-else>
      <UiButton icon="logout" v-if="hasOthers" type="button" variant="secondary" :disabled="!!busy" @click="endSession()">{{ t('auth.endOtherSessions') }}</UiButton>
      <ul class="divide-y divide-subtle rounded-lg border border-subtle bg-surface" :aria-busy="loading || !!busy">
        <li v-for="session in sessions" :key="session.id" class="flex flex-wrap items-center justify-between gap-3 p-4">
          <div class="min-w-0 flex-1">
            <p class="break-words text-sm font-medium text-strong">{{ session.user_agent || t('auth.browser') }}</p>
            <p class="mt-1 text-xs text-muted">{{ date(session.last_activity_at) }}{{ session.ip_address ? ` · ${session.ip_address}` : '' }}</p>
          </div>
          <span v-if="session.current" class="text-sm font-medium text-success">{{ t('auth.currentSession') }}</span>
          <UiButton icon="logout" v-else type="button" variant="secondary" :disabled="!!busy" @click="endSession(session.id)">{{ t('auth.endSession') }}</UiButton>
        </li>
      </ul>
    </template>
  </section>
</template>
