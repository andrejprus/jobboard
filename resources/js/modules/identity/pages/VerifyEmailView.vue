<script setup>
import { useBreadcrumbs } from '@/components/navigation/pageBreadcrumbs';
import UiText from '@/components/ui/UiText.vue';
import { pagePath } from '../../../router/pagePath.ts';
import { Cabinet } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import { safeRedirect } from '@/router/redirect';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from '@/components/feedback/AuthFeedback.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import FormField from '@/components/forms/FormField.vue';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import AuthPanel from '../components/AuthPanel.vue';

const props = defineProps({ verified: Boolean });
const route = useRoute();
const auth = useAuthStore();
const sending = ref(false);
const message = ref('');
const verifiedLink = ref(false);
const next = computed(() => {
    const onboarding = props.verified && [Cabinet.Candidate, Cabinet.Employer].includes(auth.cabinet);
    return safeRedirect(route.query.next, onboarding ? `/${auth.cabinet}/onboarding` : auth.homePath);
});
const confirmed = computed(() => Boolean(auth.user?.email_verified_at) || verifiedLink.value);
auth.clearErrors();

onMounted(() => {
    if (!props.verified) return;
    const marker = document.querySelector('meta[name="email-verification"][content="complete"]');
    verifiedLink.value = Boolean(marker);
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
  <AuthPanel standalone :title="confirmed ? t('auth.emailVerified') : t('auth.verifyEmail')" :icon="confirmed ? 'success' : 'email'">
    <UiText inherit v-if="confirmed" class="text-sm text-muted" role="status">{{ t('auth.verificationComplete') }}</UiText>
    <template v-else-if="auth.isAuthenticated">
      <UiAlert v-if="auth.verificationFailed && !auth.generalError" variant="warning" :message="t('auth.verificationFailed')" announce />
      <UiText v-else-if="!auth.verificationFailed" inherit class="text-sm text-muted">{{ t('auth.checkEmail', undefined, { email: auth.user?.email ?? '' }) }}</UiText>
      <AuthFeedback />
      <UiAlert v-if="message" variant="success" :message="message" announce />
      <UiButton icon="refresh" type="button" :loading="sending" @click="resend">{{ sending ? t('common.sending') : t('auth.resend') }}</UiButton>
    </template>
    <UiText inherit v-else class="text-sm text-muted">{{ t('auth.signInDescription') }}</UiText>
    <FormField icon="email" v-if="auth.user?.email_verified_at && auth.user?.email" :label="t('common.email')" readonly>
      <FormEmailInput :model-value="auth.user.email" verified />
    </FormField>
    <template #footer>
      <UiButton :icon="auth.isAuthenticated ? 'forward' : 'login'" variant="secondary" :to="auth.isAuthenticated ? next : pagePath('login')">
        {{ auth.isAuthenticated ? t('auth.continue') : t('auth.signIn') }}
      </UiButton>
    </template>
  </AuthPanel>
</template>
