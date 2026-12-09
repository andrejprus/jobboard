<script setup>
import { useLanguageStore } from '@/stores/language';
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import FormField from '@/components/forms/FormField.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { safeRedirect } from '@/router/redirect';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from './AuthFeedback.vue';
import AuthPasswordInput from './AuthPasswordInput.vue';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const submitting = ref(false);
const form = reactive({ email: '', password: '' });
auth.clearErrors();

async function signIn() {
    if (submitting.value) return;
    submitting.value = true;
    try {
        await auth.login(form);
        await router.push(safeRedirect(route.query.redirect, auth.homePath));
    } catch {
        // Field and transport errors are displayed under the heading.
    } finally {
        submitting.value = false;
    }
}

const { text: t } = useLanguageStore();
</script>

<template>
  <section class="mx-auto w-full max-w-md space-y-6 p-6 sm:p-8">
    <div>
      <h1 class="text-2xl font-semibold text-strong">{{ t('auth.signInTitle') }}</h1>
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
      <p class="text-sm"><RouterLink to="/forgot-password" class="font-semibold text-primary hover:underline">{{ t('auth.forgotPassword') }}</RouterLink></p>
      <UiButton class="w-full" type="submit" data-test="login-submit" :disabled="submitting">{{ submitting ? t('auth.signingIn') : t('auth.signIn') }}</UiButton>
    </form>

    <p class="text-sm text-muted">
      {{ t('auth.newHere') }}
      <RouterLink :to="{ name: 'register', query: route.query }" class="font-semibold text-primary hover:underline">{{ t('auth.createAnAccount') }}</RouterLink>
    </p>
  </section>
</template>
