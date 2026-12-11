<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import { useLanguageStore } from '@/stores/language';
import { nextTick, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { safeRedirect } from '@/router/redirect';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from '@/components/feedback/AuthFeedback.vue';
import FormPasswordInput from '@/components/forms/FormPasswordInput.vue';
import AuthPanel from '../components/AuthPanel.vue';
import DemoSignInPanel from '../components/DemoSignInPanel.vue';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const demoAccounts = JSON.parse(document.getElementById('development-sign-in')?.textContent ?? 'null');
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
    Object.assign(form, credentials);
    document.getElementById('email')?.focus();
}

async function signIn() {
    if (submitting.value) return;
    submitting.value = true;
    try {
        await auth.login({ ...form, ...(secondFactorRequired.value ? { two_factor_code: code.value } : {}) });
        code.value = '';
        form.password = '';
        await router.push(safeRedirect(route.query.redirect, auth.homePath));
    } catch {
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
  <div :class="demoAccounts ? 'grid w-full min-w-0 items-start gap-5 lg:grid-cols-2' : undefined">
    <AuthPanel :title="t('auth.signInTitle')" :description="t('auth.signInDescription')" icon="login">
      <UiForm class="space-y-4" :aria-busy="submitting || undefined" @submit="signIn">
        <AuthFeedback />
        <FormField id="email" name="email" :label="t('common.email')" :error="auth.errors.email" hide-error-text required>
          <FormEmailInput v-model.trim="form.email" autocomplete="username" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
        </FormField>
        <FormField id="password" name="password" :label="t('common.password')" :error="auth.errors.password" hide-error-text required>
          <FormPasswordInput v-model="form.password" autocomplete="current-password" maxlength="1024" />
        </FormField>
        <FormField icon="password" v-if="secondFactorRequired" id="two_factor_code" name="two_factor_code" :label="t('auth.factor.code')"
          :description="t('auth.factor.loginHint')" :error="auth.errors.two_factor_code" hide-error-text required>
          <FormInput v-model.trim="code" autocomplete="one-time-code" autocapitalize="none" :spellcheck="false" maxlength="40" />
        </FormField>
        <p class="text-sm"><RouterLink :to="{ name: 'forgot-password' }" class="font-semibold text-primary hover:underline">{{ t('auth.forgotPassword') }}</RouterLink></p>
        <UiButton icon="login" class="w-full" type="submit" data-test="login-submit" :loading="submitting">{{ submitting ? t('auth.signingIn') : t('auth.signIn') }}</UiButton>
      </UiForm>

      <template #footer>
        {{ t('auth.newHere') }}
        <RouterLink :to="{ name: 'register', query: route.query }" class="font-semibold text-primary hover:underline">{{ t('auth.createAnAccount') }}</RouterLink>
      </template>
    </AuthPanel>
    <DemoSignInPanel v-if="demoAccounts" :accounts="demoAccounts" :disabled="submitting" @select="useDemoAccount" />
  </div>
</template>
