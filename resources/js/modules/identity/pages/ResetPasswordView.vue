<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import FormField from '@/components/forms/FormField.vue';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from '../components/AuthFeedback.vue';
import AuthPasswordInput from '../components/AuthPasswordInput.vue';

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

const { text: t } = useLanguageStore();
</script>

<template>
  <section class="mx-auto w-full max-w-md space-y-6 p-6 sm:p-8">
    <h1 class="text-page-title font-semibold text-strong">{{ t('auth.newPasswordTitle') }}</h1>
    <p v-if="success" class="rounded-md bg-success-surface p-3 text-sm text-success" role="status">{{ success }}</p>
    <p v-else-if="!validToken" class="rounded-md bg-danger-surface p-3 text-sm text-danger" role="alert">
      {{ t('auth.incompleteReset') }} <RouterLink to="/forgot-password" class="font-semibold underline">{{ t('auth.newResetLink') }}</RouterLink>.
    </p>
    <form v-else class="space-y-4" @submit.prevent="reset">
      <AuthFeedback />
      <FormField id="email" name="email" :label="t('common.email')" :error="auth.errors.email" required>
        <FormEmailInput v-model.trim="form.email" autocomplete="username" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
      </FormField>
      <FormField id="password" name="password" :label="t('auth.newPassword')" :description="t('auth.passwordMinimum')" :error="auth.errors.password" required>
        <AuthPasswordInput v-model="form.password" minlength="12" maxlength="72" autocomplete="new-password" />
      </FormField>
      <FormField id="password_confirmation" name="password_confirmation" :label="t('auth.confirmNewPassword')" required>
        <AuthPasswordInput v-model="form.password_confirmation" minlength="12" maxlength="72" autocomplete="new-password" />
      </FormField>
      <UiButton class="w-full" type="submit" :disabled="submitting">{{ submitting ? t('common.saving') : t('auth.saveNewPassword') }}</UiButton>
    </form>
    <p class="text-sm"><RouterLink to="/login" class="font-semibold text-primary hover:underline">{{ t('auth.backToSignIn') }}</RouterLink></p>
  </section>
</template>
