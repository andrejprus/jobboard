<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import { safeRedirect } from '@/router/redirect';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from '../components/AuthFeedback.vue';

const props = defineProps({ verified: Boolean });
const route = useRoute();
const auth = useAuthStore();
const sending = ref(false);
const message = ref('');
const next = computed(() => safeRedirect(route.query.next, auth.homePath));
auth.clearErrors();

onMounted(() => {
    if (props.verified && auth.isAuthenticated) auth.fetchUser();
});

async function resend() {
    if (sending.value) return;
    sending.value = true;
    message.value = '';
    try {
        message.value = (await auth.accountPost('verification/send')).message;
    } catch {
        // The form displays validation and transport errors.
    } finally {
        sending.value = false;
    }
}

const { text: t } = useLanguageStore();
</script>

<template>
  <section class="mx-auto w-full max-w-md space-y-5 p-6 sm:p-8">
    <template v-if="verified || auth.user?.email_verified_at">
      <h1 class="text-page-title font-semibold text-strong">{{ t('auth.emailVerified') }}</h1>
      <p class="text-sm text-muted">{{ t('auth.verificationComplete') }}</p>
    </template>
    <template v-else>
      <h1 class="text-page-title font-semibold text-strong">{{ t('auth.verifyEmail') }}</h1>
      <p class="text-sm text-muted">{{ t('auth.checkEmail', undefined, { email: auth.user?.email ?? '' }) }}</p>
      <AuthFeedback />
      <p v-if="message" class="rounded-md bg-success-surface p-3 text-sm text-success" role="status">{{ message }}</p>
      <UiButton type="button" :disabled="sending" @click="resend">{{ sending ? t('common.sending') : t('auth.resend') }}</UiButton>
    </template>
    <p class="text-sm">
      <RouterLink :to="auth.isAuthenticated ? next : '/login'" class="font-semibold text-primary hover:underline">{{ auth.isAuthenticated ? t('auth.continue') : t('auth.signIn') }}</RouterLink>
    </p>
  </section>
</template>
