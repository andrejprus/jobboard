<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import { useLanguageStore } from '@/stores/language';
import { computed, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import FormField from '@/components/forms/FormField.vue';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from '@/components/feedback/AuthFeedback.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import AuthPanel from '../components/AuthPanel.vue';
import PasswordSetupFields from '../components/PasswordSetupFields.vue';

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
  <AuthPanel standalone :title="t('auth.newPasswordTitle')" icon="password">
    <UiAlert v-if="success" variant="success" :message="success" announce />
    <UiAlert v-else-if="!validToken" variant="danger" :message="t('auth.incompleteReset')" announce>
      <template #actions><UiButton icon="password" variant="secondary" size="sm" :to="{ name: 'forgot-password' }">{{ t('auth.newResetLink') }}</UiButton></template>
    </UiAlert>
    <UiForm validation-route="auth.password.update" :validation-values="{ ...form, token }" v-else class="sign-in-form" :aria-busy="submitting || undefined" @submit="reset">
      <AuthFeedback />
      <FormField id="email" name="email" :label="t('common.email')" :error="auth.errors.email" required>
        <FormEmailInput v-model.trim="form.email" autocomplete="username" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
      </FormField>
      <PasswordSetupFields v-model:password="form.password" v-model:confirmation="form.password_confirmation"
        :label="t('auth.newPassword')" :confirmation-label="t('auth.confirmNewPassword')"
        :error="auth.errors.password" :confirmation-error="auth.errors.password_confirmation" />
      <UiButton icon="save" size="lg" class="w-full" type="submit" :loading="submitting">{{ submitting ? t('common.saving') : t('auth.saveNewPassword') }}</UiButton>
    </UiForm>
    <template #footer><UiButton icon="back" variant="ghost" size="sm" :to="{ name: 'login' }">{{ t('auth.backToSignIn') }}</UiButton></template>
  </AuthPanel>
</template>
