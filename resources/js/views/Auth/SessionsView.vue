<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed, onMounted, ref } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import api, { errorMessage } from '@/services/api';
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
const dateFormat = computed(() => new Intl.DateTimeFormat(language.current, { dateStyle: 'medium', timeStyle: 'short' }));

async function readSessions() {
    loading.value = true;
    error.value = '';
    try {
        const { data } = (await api.get('/v1/account/sessions')).data;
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
        await api.get('/sanctum/csrf-cookie', { baseURL: '' });
        const path = session ? `/v1/account/sessions/${encodeURIComponent(session)}` : '/v1/account/sessions';
        await api.delete(path);
        await readSessions();
        message.value = session ? 'Session ended.' : 'Other browser sessions ended.';
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        busy.value = null;
    }
}

onMounted(readSessions);

</script>

<template>
  <section class="mx-auto w-full max-w-3xl space-y-5 p-6 sm:p-8">
    <div>
      <RouterLink :to="auth.homePath" class="text-sm font-semibold text-primary hover:underline">{{ t('auth.backToWorkspace') }}</RouterLink>
      <h1 class="mt-2 text-2xl font-semibold text-strong">{{ t('auth.browserSessions') }}</h1>
    </div>
    <p v-if="error" class="rounded-md bg-danger-surface p-3 text-sm text-danger" role="alert">{{ error }}</p>
    <p v-if="message" class="rounded-md bg-success-surface p-3 text-sm text-success" role="status">{{ message }}</p>
    <StateBlock v-if="loading && available === null" state="loading" />
    <StateBlock v-else-if="available === null && error" state="error" :action-label="t('common.retry')" @action="readSessions" />
    <StateBlock v-else-if="available === false" state="empty" title="Session management is unavailable" />
    <StateBlock v-else-if="!sessions.length" state="empty" title="No active browser sessions" />
    <template v-else>
      <UiButton v-if="hasOthers" type="button" variant="secondary" :disabled="!!busy" @click="endSession()">{{ t('auth.endOtherSessions') }}</UiButton>
      <ul class="divide-y divide-subtle rounded-lg border border-subtle bg-surface" :aria-busy="loading || !!busy">
        <li v-for="session in sessions" :key="session.id" class="flex flex-wrap items-center justify-between gap-3 p-4">
          <div class="min-w-0 flex-1">
            <p class="break-words text-sm font-medium text-strong">{{ session.user_agent || t('auth.browser') }}</p>
            <p class="mt-1 text-xs text-muted">{{ dateFormat.format(new Date(session.last_activity_at)) }}{{ session.ip_address ? ` · ${session.ip_address}` : '' }}</p>
          </div>
          <span v-if="session.current" class="text-sm font-medium text-success">{{ t('auth.currentSession') }}</span>
          <UiButton v-else type="button" variant="secondary" :disabled="!!busy" @click="endSession(session.id)">{{ t('auth.endSession') }}</UiButton>
        </li>
      </ul>
    </template>
  </section>
</template>
