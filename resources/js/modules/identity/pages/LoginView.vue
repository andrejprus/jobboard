<script setup>
import SignInLayout from '../components/SignInLayout.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { useLanguageStore } from '@/stores/language';
import { nextTick, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { safeRedirect } from '@/router/redirect';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from '@/components/feedback/AuthFeedback.vue';
import FormPasswordInput from '@/components/forms/FormPasswordInput.vue';
import AuthPanel from '../components/AuthPanel.vue';
import DemoSignInPanel from '../components/DemoSignInPanel.vue';
import { previewAccounts, setPreview } from '../preview';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const preview = previewAccounts();
const demoAccounts = preview ?? JSON.parse(document.getElementById('development-sign-in')?.textContent ?? 'null');
const submitting = ref(false);
const secondFactorRequired = ref(false);
const code = ref('');
const form = reactive({ email: '', password: '' });
auth.clearErrors();

watch(() => form.email, () => {
    if (secondFactorRequired.value) auth.clearErrors();
    secondFactorRequired.value = false;
    code.value = '';
});

function useDemoAccount(credentials) {
    auth.clearErrors();
    secondFactorRequired.value = false;
    code.value = '';
    form.email = credentials.email;
    form.password = credentials.password;
    document.getElementById('email')?.focus();
}

async function signIn() {
    if (submitting.value) return;
    submitting.value = true;
    try {
        setPreview(!!preview && Object.values(preview).some(account => account.email === form.email));
        await auth.login({ ...form, ...(secondFactorRequired.value ? { two_factor_code: code.value } : {}) });
        code.value = '';
        form.password = '';
        await router.push(safeRedirect(route.query.redirect, auth.homePath));
    } catch {
        if (!auth.isAuthenticated) setPreview(false);
        if (auth.errors.two_factor_code) {
            secondFactorRequired.value = true;
            await nextTick();
            document.getElementById('two_factor_code')?.focus();
        }
    } finally {
        submitting.value = false;
    }
}

const { text: t } = useLanguageStore();
</script>

<template>
  <SignInLayout>
    <AuthPanel :title="t('auth.signInTitle')" :description="t('auth.signInDescription')" icon="login">
      <UiForm validation-route="auth.login" :validation-values="{ ...form, two_factor_code: code }" class="sign-in-form" :aria-busy="submitting || undefined" @submit="signIn">
        <AuthFeedback />
        <FormField id="email" name="email" :label="t('common.email')" :error="auth.errors.email" hide-error-text required>
          <FormEmailInput v-model.trim="form.email" autocomplete="username" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
        </FormField>
        <FormField class="sign-in-password" id="password" name="password" :label="t('common.password')" :error="auth.errors.password" hide-error-text required>
          <FormPasswordInput v-model="form.password" autocomplete="current-password" maxlength="1024" />
          <UiButton class="sign-in-recovery" icon="key" variant="ghost" size="sm" :to="{ name: 'forgot-password', query: { redirect: safeRedirect(route.query.redirect, '') || undefined } }">{{ t('auth.forgotPassword') }}</UiButton>
        </FormField>
        <FormField icon="password" v-if="secondFactorRequired" id="two_factor_code" name="two_factor_code" :label="t('auth.factor.code')"
          :description="t('auth.factor.loginHint')" :error="auth.errors.two_factor_code" hide-error-text required>
          <FormInput v-model.trim="code" autocomplete="one-time-code" autocapitalize="none" :spellcheck="false" maxlength="40" />
        </FormField>
        <UiButton icon="login" size="lg" class="w-full" type="submit" data-test="login-submit" :loading="submitting">{{ submitting ? t('auth.signingIn') : t('auth.signIn') }}</UiButton>
      </UiForm>

      <template #footer>
        {{ t('auth.newHere') }}
        <UiLink purpose="text" :to="{ name: 'register', query: route.query }" class="font-semibold">{{ t('auth.createAnAccount') }}</UiLink>
      </template>
    </AuthPanel>
    <template v-if="demoAccounts" #accounts>
      <DemoSignInPanel :accounts="demoAccounts" :preview="!!preview" :disabled="submitting"
        :selected-email="form.email" @select="useDemoAccount" />
    </template>
  </SignInLayout>
</template>
