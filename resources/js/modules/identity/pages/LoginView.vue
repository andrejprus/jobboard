<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, onMounted, onScopeDispose, reactive, ref, shallowRef, watch } from 'vue';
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

import SignInAccounts from '../components/SignInAccounts.vue';
import type { SignInOption } from '@/types/openapi.generated';
import { loadSignInOptions } from '../api/session';

const accounts = shallowRef<Record<string, SignInOption>>();
const request = new AbortController();
onScopeDispose(() => request.abort());
onMounted(async () => {
    if (!['https://jobboard.test', 'https://jobboard.prus.dev'].includes(window.location.origin)) return;
    try {
        const { data } = await loadSignInOptions(request.signal);
        const cards = Object.fromEntries(data.data.map(account => [account.cabinet, account]));
        if (!request.signal.aborted && cards.admin && cards.candidate && cards.employer) accounts.value = cards;
    } catch {
        // An unavailable shortcut must not prevent ordinary sign-in.
    }
});

const auth = useAuthStore();
const errors = computed<Record<string, string[]>>(() => auth.errors);
const route = useRoute();
const router = useRouter();
const submitting = ref(false);
const secondFactorRequired = ref(false);
const code = ref('');
const form = reactive({ email: '', password: '' });
auth.clearErrors();

function fillAccount({ email, password }: SignInOption) {
    if (submitting.value) return;
    auth.clearErrors();
    secondFactorRequired.value = false;
    code.value = '';
    Object.assign(form, { email, password });
    nextTick(() => document.querySelector<HTMLButtonElement>('[data-test="login-submit"]')?.focus());
}

watch(() => form.email, () => {
    if (secondFactorRequired.value) auth.clearErrors();
    secondFactorRequired.value = false;
    code.value = '';
});

async function signIn() {
    if (submitting.value) return;
    submitting.value = true;
    try {
        await auth.login({ ...form, ...(secondFactorRequired.value ? { two_factor_code: code.value } : {}) });
        code.value = '';
        form.password = '';
        await router.push(safeRedirect(route.query.redirect, auth.homePath));
    } catch {
        if (errors.value.two_factor_code) {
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
  <UiRegion class="sign-in-layout" :class="{ 'sign-in-with-accounts': accounts }">
    <AuthPanel :title="t('auth.signInTitle')" :description="t('auth.signInDescription')" icon="login">
      <UiForm validation-route="auth.login" :validation-values="{ ...form, two_factor_code: code }" class="sign-in-form" :aria-busy="submitting || undefined" @submit="signIn">
        <AuthFeedback />
        <FormField id="email" name="email" :label="t('common.email')" :error="errors.email" hide-error-text required>
          <FormEmailInput v-model.trim="form.email" autocomplete="username" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
        </FormField>
        <FormField class="sign-in-password" id="password" name="password" :label="t('common.password')" :error="errors.password" hide-error-text required>
          <FormPasswordInput v-model="form.password" autocomplete="current-password" maxlength="1024" />
          <UiButton class="sign-in-recovery" icon="key" variant="ghost" size="sm" :to="{ name: 'forgot-password', query: { redirect: safeRedirect(route.query.redirect, '') || undefined } }">{{ t('auth.forgotPassword') }}</UiButton>
        </FormField>
        <FormField icon="password" v-if="secondFactorRequired" id="two_factor_code" name="two_factor_code" :label="t('auth.factor.code')"
          :description="t('auth.factor.loginHint')" :error="errors.two_factor_code" hide-error-text required>
          <FormInput v-model.trim="code" autocomplete="one-time-code" autocapitalize="none" :spellcheck="false" maxlength="40" />
        </FormField>
        <UiButton icon="login" size="lg" class="w-full" type="submit" data-test="login-submit" :loading="submitting">{{ submitting ? t('auth.signingIn') : t('auth.signIn') }}</UiButton>
      </UiForm>

      <template #footer>
        {{ t('auth.newHere') }}
        <UiLink purpose="text" :to="{ name: 'register', query: route.query }" class="font-semibold">{{ t('auth.createAnAccount') }}</UiLink>
      </template>
    </AuthPanel>
    <SignInAccounts v-if="accounts" :accounts="accounts" :disabled="submitting" :selected-email="form.email" @select="fillAccount" />
  </UiRegion>
</template>
