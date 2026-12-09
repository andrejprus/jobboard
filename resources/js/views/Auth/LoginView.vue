<script setup>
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
</script>

<template>
  <section class="mx-auto w-full max-w-md space-y-6 p-6 sm:p-8">
    <div>
      <h1 class="text-2xl font-semibold text-strong">Sign in to JobBoard</h1>
      <p class="mt-1 text-sm text-muted">Open your candidate, employer or administrator workspace.</p>
    </div>

    <form class="space-y-4" @submit.prevent="signIn">
      <AuthFeedback />
      <FormField id="email" name="email" label="Email address" :error="auth.errors.email" required>
        <FormEmailInput v-model.trim="form.email" autocomplete="username" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
      </FormField>
      <FormField id="password" name="password" label="Password" :error="auth.errors.password" required>
        <AuthPasswordInput v-model="form.password" autocomplete="current-password" maxlength="1024" />
      </FormField>
      <p class="text-sm"><RouterLink to="/forgot-password" class="font-semibold text-primary hover:underline">Forgot password?</RouterLink></p>
      <UiButton class="w-full" type="submit" data-test="login-submit" :disabled="submitting">{{ submitting ? 'Signing in…' : 'Sign in' }}</UiButton>
    </form>

    <p class="text-sm text-muted">
      New to JobBoard?
      <RouterLink :to="{ name: 'register', query: route.query }" class="font-semibold text-primary hover:underline">Create an account</RouterLink>
    </p>
  </section>
</template>
