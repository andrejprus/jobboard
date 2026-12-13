<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import { useLanguageStore } from '@/stores/language';
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { safeRedirect } from '@/router/redirect';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import FormField from '@/components/forms/FormField.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from '@/components/feedback/AuthFeedback.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import AuthPanel from '../components/AuthPanel.vue';

const auth = useAuthStore();
const route = useRoute();
const redirect = computed(() => safeRedirect(route.query.redirect, ''));
const email = ref('');
const submitting = ref(false);
const message = ref('');
auth.clearErrors();

async function send() {
    if (submitting.value) return;
    submitting.value = true;
    message.value = '';
    try {
        message.value = (await auth.accountPost('forgot-password', { email: email.value })).message;
    } catch {
        // The form renders the same service errors for all submitted email addresses.
    } finally {
        submitting.value = false;
    }
}

const { text: t } = useLanguageStore();
</script>

<template>
  <AuthPanel :title="t('auth.resetTitle')" :description="t('auth.resetDescription')" icon="key" standalone>
    <UiAlert v-if="message" variant="success" :message="message" announce />
    <UiForm validation-route="auth.password.request" :validation-values="{ email }" class="sign-in-form" :aria-busy="submitting || undefined" @submit="send">
      <AuthFeedback />
      <FormField id="email" name="email" :label="t('common.email')" :error="auth.errors.email" required>
        <FormEmailInput v-model.trim="email" @update:model-value="message = ''" autocomplete="username" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
      </FormField>
      <UiButton icon="send" size="lg" class="w-full" type="submit" :loading="submitting">{{ submitting ? t('common.sending') : t('auth.sendReset') }}</UiButton>
    </UiForm>
    <template #footer><UiButton icon="back" variant="ghost" :to="{ name: 'login', query: redirect ? { redirect } : {} }">{{ t('auth.backToSignIn') }}</UiButton></template>
  </AuthPanel>
</template>
