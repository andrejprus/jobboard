<script setup>
import { onScopeDispose, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import UiSpinner from './UiSpinner.vue';
import { checkConnection, connectionOffline as offline, pwaReady } from '@/composables/pwa';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const { text: t } = useLanguageStore();
const checking = ref(false);
let request;

async function retryConnection() {
    if (checking.value) return;
    request = new AbortController();
    checking.value = true;
    try {
        offline.value = !await checkConnection(request.signal);
    } catch {
        offline.value = true;
    } finally {
        checking.value = false;
    }
}

async function retrySignOut() {
    await auth.logout();
    if (!auth.logoutPending && (route.meta.requiresAuth || route.meta.cabinet || route.meta.role)) await router.replace('/');
}

onScopeDispose(() => request?.abort());
</script>

<template>
  <div class="p-2" data-test="connection-status">
    <div class="ui-alert" data-tone="warning" role="status">
      <div class="ui-alert-content">
        <template v-if="offline">
          <p class="ui-alert-title">{{ t('components.states.offline') }}</p>
          <p>{{ t('components.pwa.offlineMessage') }}</p>
        </template>
        <p v-if="auth.logoutPending" class="ui-alert-title">{{ t('components.pwa.signOutPending') }}</p>
        <div class="mt-2 flex flex-wrap items-center gap-2">
          <button v-if="offline" type="button" class="ui-button" data-variant="secondary" data-size="md"
              :aria-busy="checking || undefined" :disabled="checking" @click="retryConnection">
            <UiSpinner v-if="checking" size="sm" />{{ t('components.pwa.checkConnection') }}
          </button>
          <a v-if="offline && pwaReady" href="/pwa/jobs" class="ui-button" data-variant="ghost" data-size="md">{{ t('components.pwa.snapshot') }}</a>
          <button v-if="auth.logoutPending" type="button" class="ui-button" data-variant="secondary" data-size="md"
              :aria-busy="auth.signingOut || undefined" :disabled="offline || auth.signingOut" @click="retrySignOut">
            <UiSpinner v-if="auth.signingOut" size="sm" />{{ t('components.pwa.retrySignOut') }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
