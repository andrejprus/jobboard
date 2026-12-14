<script setup>
import { onScopeDispose, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { pagePath } from '@/router/pagePath';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import UiButton from '@/components/ui/UiButton.vue';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const { text: t } = useLanguageStore();
const connected = ref(navigator.onLine);
const updateConnection = () => { connected.value = navigator.onLine; };
for (const event of ['online', 'offline']) {
    window.addEventListener(event, updateConnection);
    onScopeDispose(() => window.removeEventListener(event, updateConnection));
}

async function retrySignOut() {
    await auth.logout();
    if (!auth.logoutPending && (route.meta.requiresAuth || route.meta.cabinet || route.meta.role)) await router.replace(pagePath('home'));
}
</script>

<template>
  <div class="p-2" data-test="connection-status">
    <div class="ui-alert" data-tone="warning" role="status">
      <div class="ui-alert-content">
        <p class="ui-alert-title">{{ t('components.pwa.signOutPending') }}</p>
        <UiButton class="mt-2" icon="logout" variant="secondary" :disabled="!connected" :loading="auth.signingOut" @click="retrySignOut">
          {{ t('components.pwa.retrySignOut') }}
        </UiButton>
      </div>
    </div>
  </div>
</template>
