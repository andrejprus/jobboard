<script setup>
import { useBreadcrumbs } from '@/components/navigation/pageBreadcrumbs';
import UiText from '@/components/ui/UiText.vue';
import AuthContinuation from '../components/AuthContinuation.vue';
import { Cabinet } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import { safeRedirect } from '@/router/redirect';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from '@/components/feedback/AuthFeedback.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import AuthResult from '../components/AuthResult.vue';
import AuthPanel from '../components/AuthPanel.vue';

const props = defineProps({ verified: Boolean });
const route = useRoute();
const auth = useAuthStore();
const sending = ref(false);
const message = ref('');
const marker = props.verified && typeof document !== 'undefined'
    ? document.querySelector('meta[name="email-verification"][content="complete"]')
    : null;
const verifiedLink = Boolean(marker);
const next = computed(() => {
    const onboarding = props.verified && [Cabinet.Candidate, Cabinet.Employer].includes(auth.cabinet);
    return safeRedirect(route.query.next, onboarding ? `/${auth.cabinet}/onboarding` : auth.homePath);
});
const confirmed = computed(() => Boolean(auth.user?.email_verified_at) || verifiedLink);
auth.clearErrors();

onMounted(() => {
    if (!props.verified) return;
    marker?.remove();
    if (auth.isAuthenticated) auth.fetchUser();
});

async function resend() {
    if (sending.value) return;
    sending.value = true;
    message.value = '';
    try {
        message.value = (await auth.accountPost('verification/send')).message;
        auth.verificationFailed = false;
    } catch {
        // The form displays validation and transport errors.
    } finally {
        sending.value = false;
    }
}

const { text: t } = useLanguageStore();
useBreadcrumbs(items => ({
    items: confirmed.value ? [{ label: t('auth.emailVerified'), icon: 'verification' }] : items,
}));
</script>

<template>
  <AuthResult v-if="confirmed" icon="email" :title="t('auth.emailVerified')"
    :description="t(auth.isAuthenticated ? 'auth.verifiedContinue' : 'auth.verificationComplete')">
    <AuthContinuation :next="next" size="lg" />
  </AuthResult>
  <AuthPanel v-else standalone :title="t('auth.verifyEmail')" icon="email">
    <template v-if="auth.isAuthenticated">
      <UiAlert v-if="auth.verificationFailed && !auth.generalError" variant="warning" :message="t('auth.verificationFailed')" announce />
      <UiText v-else-if="!auth.verificationFailed" inherit class="text-sm text-muted">{{ t('auth.checkEmail', undefined, { email: auth.user?.email ?? '' }) }}</UiText>
      <AuthFeedback />
      <UiAlert v-if="message" variant="success" :message="message" announce />
      <UiButton icon="refresh" type="button" :loading="sending" @click="resend">{{ sending ? t('common.sending') : t('auth.resend') }}</UiButton>
    </template>
    <UiText inherit v-else class="text-sm text-muted">{{ t('auth.signInDescription') }}</UiText>
    <template #footer>
      <AuthContinuation :next="next" variant="secondary" />
    </template>
  </AuthPanel>
</template>
