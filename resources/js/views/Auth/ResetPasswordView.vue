<script setup>
import { computed, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import FormField from '@/components/forms/FormField.vue';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from './AuthFeedback.vue';
import AuthPasswordInput from './AuthPasswordInput.vue';

const auth = useAuthStore();
const route = useRoute();
const token = computed(() => typeof route.params.token === 'string' ? route.params.token : '');
const validToken = computed(() => /^[a-f0-9]{64}$/i.test(token.value));
const form = reactive({
    email: typeof route.query.email === 'string' ? route.query.email : '',
    password: '', password_confirmation: '',
});
const submitting = ref(false);
const success = ref('');
auth.clearErrors();

async function reset() {
    if (submitting.value || !validToken.value) return;
    submitting.value = true;
    try {
        const response = await auth.accountPost('reset-password', { ...form, token: token.value });
        success.value = response.message;
        form.password = '';
        form.password_confirmation = '';
        await auth.fetchUser();
    } catch {
        // An expired or invalid link is displayed in the form error summary.
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
  <section class="mx-auto w-full max-w-md space-y-6 p-6 sm:p-8">
    <h1 class="text-2xl font-semibold text-strong">Choose a new password</h1>
    <p v-if="success" class="rounded-md bg-success-surface p-3 text-sm text-success" role="status">{{ success }}</p>
    <p v-else-if="!validToken" class="rounded-md bg-danger-surface p-3 text-sm text-danger" role="alert">
      This reset link is incomplete. <RouterLink to="/forgot-password" class="font-semibold underline">Request a new link</RouterLink>.
    </p>
    <form v-else class="space-y-4" @submit.prevent="reset">
      <AuthFeedback />
      <FormField id="email" name="email" label="Email address" :error="auth.errors.email" required>
        <FormEmailInput v-model.trim="form.email" autocomplete="username" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
      </FormField>
      <FormField id="password" name="password" label="New password" description="Use at least 12 characters." :error="auth.errors.password" required>
        <AuthPasswordInput v-model="form.password" minlength="12" maxlength="72" autocomplete="new-password" />
      </FormField>
      <FormField id="password_confirmation" name="password_confirmation" label="Confirm new password" required>
        <AuthPasswordInput v-model="form.password_confirmation" minlength="12" maxlength="72" autocomplete="new-password" />
      </FormField>
      <UiButton class="w-full" type="submit" :disabled="submitting">{{ submitting ? 'Saving…' : 'Save new password' }}</UiButton>
    </form>
    <p class="text-sm"><RouterLink to="/login" class="font-semibold text-primary hover:underline">Back to sign in</RouterLink></p>
  </section>
</template>
