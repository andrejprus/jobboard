<script setup>
import { ref } from 'vue';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import FormField from '@/components/forms/FormField.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from './AuthFeedback.vue';

const auth = useAuthStore();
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
</script>

<template>
  <section class="mx-auto w-full max-w-md space-y-6 p-6 sm:p-8">
    <div>
      <h1 class="text-2xl font-semibold text-strong">Reset your password</h1>
      <p class="mt-1 text-sm text-muted">Enter the email address you use for JobBoard.</p>
    </div>
    <p v-if="message" class="rounded-md bg-success-surface p-3 text-sm text-success" role="status">{{ message }}</p>
    <form class="space-y-4" @submit.prevent="send">
      <AuthFeedback />
      <FormField id="email" name="email" label="Email address" :error="auth.errors.email" required>
        <FormEmailInput v-model.trim="email" autocomplete="username" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
      </FormField>
      <UiButton class="w-full" type="submit" :disabled="submitting">{{ submitting ? 'Sending…' : 'Send reset link' }}</UiButton>
    </form>
    <p class="text-sm"><RouterLink to="/login" class="font-semibold text-primary hover:underline">Back to sign in</RouterLink></p>
  </section>
</template>
