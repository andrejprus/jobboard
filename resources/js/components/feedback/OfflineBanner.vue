<script setup>
import { pagePath } from '../../router/pagePath.ts';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/lazyUiIcon';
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
    if (!auth.logoutPending && (route.meta.requiresAuth || route.meta.cabinet || route.meta.role)) await router.replace(pagePath('home'));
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
          <UiButton variant="secondary" v-if="offline" type="button" class="ui-button" data-variant="secondary" data-size="md"
              :aria-busy="checking || undefined" :disabled="checking" @click="retryConnection">
            <UiSpinner v-if="checking" size="sm" /><UiIcon v-else name="refresh" />{{ t('components.pwa.checkConnection') }}
          </UiButton>
          <UiButton variant="secondary" v-if="offline && pwaReady" href="/pwa/jobs" class="ui-button" data-variant="ghost" data-size="md"><UiIcon name="tabler:archive" size="inline" /> {{ t('components.pwa.snapshot') }}</UiButton>
          <UiButton variant="secondary" v-if="auth.logoutPending" type="button" class="ui-button" data-variant="secondary" data-size="md"
              :aria-busy="auth.signingOut || undefined" :disabled="offline || auth.signingOut" @click="retrySignOut">
            <UiSpinner v-if="auth.signingOut" size="sm" /><UiIcon v-else name="logout" />{{ t('components.pwa.retrySignOut') }}
          </UiButton>
        </div>
      </div>
    </div>
  </div>
</template>
