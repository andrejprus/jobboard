<script setup>
import { listBrowserSessions, revokeBrowserSession } from '@/modules/identity/api';
import { useLanguageStore } from '@/stores/language';
import { formatDate } from '@/localization/format';
import { computed, onMounted, ref } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';
import UiCard from '@/components/ui/UiCard.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiHeading from '@/components/ui/UiHeading.vue';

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
  <section class="w-full min-w-0 space-y-5 py-6 sm:py-8" data-test="sessions-page">
    <PageHeader :title="t('auth.browserSessions')">
      <template #actions>
        <UiButton icon="back" variant="ghost" size="sm" :to="auth.homePath">{{ t('auth.backToWorkspace') }}</UiButton>
        <UiButton icon="security" variant="secondary" :to="{ name: 'account-security' }">{{ t('auth.factor.security') }}</UiButton>
      </template>
    </PageHeader>
    <p v-if="error" class="rounded-md bg-danger-surface p-3 text-sm text-danger" role="alert">{{ error }}</p>
    <p v-if="message" class="rounded-md bg-success-surface p-3 text-sm text-success" role="status">{{ message }}</p>
    <StateBlock v-if="loading && available === null" state="loading" />
    <StateBlock v-else-if="available === null && error" state="error" :action-label="t('common.retry')" @action="readSessions" />
    <StateBlock v-else-if="available === false" state="empty" :title="uiText('auth.ui.session-management-is-unavailable')" />
    <StateBlock v-else-if="!sessions.length" state="empty" :title="uiText('auth.ui.no-active-browser-sessions-2')" />
    <UiCard v-else variant="surface" class="grid w-full min-w-0 gap-4 p-4 sm:gap-5 sm:p-6">
      <header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3">
          <span class="grid size-10 shrink-0 place-items-center rounded-lg border border-info-line bg-info-surface text-primary">
            <UiIcon name="tabler:device-desktop" size="navigation" />
          </span>
          <div class="min-w-0">
            <UiHeading as="h2">{{ t('auth.browserSessions') }}</UiHeading>
            <p class="text-sm text-secondary">{{ t('auth.browser') }}</p>
          </div>
        </div>
        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-surface-muted text-sm font-semibold tabular-nums text-strong"
          :aria-label="t('auth.browserSessions')">{{ sessions.length }}</span>
        <UiButton icon="logout" v-if="hasOthers" type="button" variant="secondary" :disabled="!!busy" @click="endSession()">
          {{ t('auth.endOtherSessions') }}
        </UiButton>
      </header>
      <ul class="grid min-w-0 gap-3" :aria-busy="loading || !!busy">
        <li v-for="session in sessions" :key="session.id"
          class="flex min-w-0 flex-col gap-3 rounded-lg border border-subtle bg-canvas p-3 sm:flex-row sm:items-center sm:justify-between sm:gap-5 sm:p-4">
          <div class="flex min-w-0 flex-1 items-start gap-3">
            <span class="grid size-9 shrink-0 place-items-center rounded-md bg-surface-muted text-secondary">
              <UiIcon name="tabler:browser" size="navigation" />
            </span>
            <div class="min-w-0 flex-1">
              <p class="break-words text-sm font-medium text-strong">{{ session.user_agent || t('auth.browser') }}</p>
              <p class="mt-1 text-sm text-secondary">{{ date(session.last_activity_at) }}</p>
              <p v-if="session.ip_address" class="mt-1 break-all font-mono text-xs text-muted">{{ session.ip_address }}</p>
            </div>
          </div>
          <div class="flex flex-wrap items-center justify-between gap-2 sm:justify-end">
            <span v-if="session.current" class="inline-flex items-center gap-2 rounded-full bg-success-surface px-3 py-1 text-xs font-medium text-success">
              <UiIcon name="success" size="inline" />{{ t('auth.currentSession') }}
            </span>
            <UiButton icon="logout" v-else type="button" variant="secondary" size="sm" :disabled="!!busy" @click="endSession(session.id)">
              {{ t('auth.endSession') }}
            </UiButton>
          </div>
        </li>
      </ul>
    </UiCard>
  </section>
</template>
