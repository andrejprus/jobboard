<script setup>
import { useLanguageStore } from '@/stores/language';
import { nextTick, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { safeRedirect } from '@/router/redirect';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from '../components/AuthFeedback.vue';
import AuthPasswordInput from '../components/AuthPasswordInput.vue';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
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
  <section class="mx-auto w-full max-w-md space-y-6 p-6 sm:p-8">
    <div>
      <h1 class="text-page-title font-semibold text-strong">{{ t('auth.signInTitle') }}</h1>
      <p class="mt-1 text-sm text-muted">{{ t('auth.signInDescription') }}</p>
    </div>

    <form class="space-y-4" @submit.prevent="signIn">
      <AuthFeedback />
      <FormField id="email" name="email" :label="t('common.email')" :error="auth.errors.email" required>
        <FormEmailInput v-model.trim="form.email" autocomplete="username" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
      </FormField>
      <FormField id="password" name="password" :label="t('common.password')" :error="auth.errors.password" required>
        <AuthPasswordInput v-model="form.password" autocomplete="current-password" maxlength="1024" />
      </FormField>
      <FormField v-if="secondFactorRequired" id="two_factor_code" name="two_factor_code" :label="t('auth.factor.code')"
        :description="t('auth.factor.loginHint')" :error="auth.errors.two_factor_code" required>
        <FormInput v-model.trim="code" autocomplete="one-time-code" autocapitalize="none" :spellcheck="false" maxlength="40" />
      </FormField>
      <p class="text-sm"><RouterLink to="/forgot-password" class="font-semibold text-primary hover:underline">{{ t('auth.forgotPassword') }}</RouterLink></p>
      <UiButton class="w-full" type="submit" data-test="login-submit" :disabled="submitting">{{ submitting ? t('auth.signingIn') : t('auth.signIn') }}</UiButton>
    </form>

    <p class="text-sm text-muted">
      {{ t('auth.newHere') }}
      <RouterLink :to="{ name: 'register', query: route.query }" class="font-semibold text-primary hover:underline">{{ t('auth.createAnAccount') }}</RouterLink>
    </p>
  </section>
</template>
