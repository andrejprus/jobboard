<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import { safeRedirect } from '@/router/redirect';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from './AuthFeedback.vue';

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
</script>

<template>
  <section class="mx-auto w-full max-w-md space-y-5 p-6 sm:p-8">
    <template v-if="verified || auth.user?.email_verified_at">
      <h1 class="text-2xl font-semibold text-strong">Email verified</h1>
      <p class="text-sm text-muted">Your email verification is complete.</p>
    </template>
    <template v-else>
      <h1 class="text-2xl font-semibold text-strong">Verify your email address</h1>
      <p class="text-sm text-muted">Check for a verification link at <strong>{{ auth.user?.email }}</strong>.</p>
      <AuthFeedback />
      <p v-if="message" class="rounded-md bg-success-surface p-3 text-sm text-success" role="status">{{ message }}</p>
      <UiButton type="button" :disabled="sending" @click="resend">{{ sending ? 'Sending…' : 'Resend verification email' }}</UiButton>
    </template>
    <p class="text-sm">
      <RouterLink :to="auth.isAuthenticated ? next : '/login'" class="font-semibold text-primary hover:underline">{{ auth.isAuthenticated ? 'Continue to your workspace' : 'Sign in' }}</RouterLink>
    </p>
  </section>
</template>
