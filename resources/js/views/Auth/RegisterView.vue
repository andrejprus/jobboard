<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormPhoneInput from '@/components/forms/FormPhoneInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiButton from '@/components/ui/UiButton.vue';
import api from '@/services/api';
import { safeRedirect } from '@/router/redirect';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from './AuthFeedback.vue';
import AuthPasswordInput from './AuthPasswordInput.vue';

const props = defineProps({ audience: { type: String, default: '' } });
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const employer = computed(() => props.audience === 'employer');
const loading = ref(false);
const lookupError = ref('');
const submitting = ref(false);
const loaded = ref(false);
const countries = ref([]);
const languages = ref([]);
const terms = ref(null);
const form = reactive({
    first_name: '', last_name: '', email: '', password: '', password_confirmation: '',
    preferred_locale: '', country_code: '', terms_accepted: false, marketing_consent: false,
    company_name: '', company_country: '', company_registration_number: '', phone: '', work_email: '',
});

async function lookup() {
    loading.value = true;
    lookupError.value = '';
    try {
        const [languageResponse, countryResponse] = await Promise.all([
            api.get('/v1/public/languages'),
            api.get('/v1/public/references/countries', { params: { per_page: 50 } }),
        ]);
        const languageRows = languageResponse.data.data;
        languages.value = languageRows.map((entry) => ({ value: entry.code, label: entry.name }));
        form.preferred_locale = languageRows.find((entry) => entry.is_default)?.code ?? languageRows[0]?.code ?? '';
        const countryRows = [...countryResponse.data.data];
        const lastPage = countryResponse.data.meta?.last_page ?? 1;
        if (lastPage > 1) {
            const extraPages = await Promise.all(Array.from({ length: lastPage - 1 }, (_, index) =>
                api.get('/v1/public/references/countries', { params: { page: index + 2, per_page: 50 } })));
            countryRows.push(...extraPages.flatMap((page) => page.data.data));
        }
        countries.value = countryRows.map((entry) => ({ value: entry.code, label: entry.name }));
        loaded.value = countries.value.length > 0 && languages.value.length > 0;
        if (!loaded.value) lookupError.value = 'Registration countries or languages are unavailable.';
    } catch {
        lookupError.value = 'Could not load registration options.';
    } finally {
        loading.value = false;
    }

    try {
        const response = await api.get('/v1/public/content/terms', { params: { locale: form.preferred_locale } });
        terms.value = response.data.data;
    } catch {
        terms.value = null;
    }
}

watch(() => props.audience, (audience) => {
    auth.clearErrors();
    form.password = '';
    form.password_confirmation = '';
    form.terms_accepted = false;
    if (audience && !loaded.value && !loading.value) lookup();
}, { immediate: true });

async function register() {
    if (submitting.value || !loaded.value || !props.audience) return;
    submitting.value = true;
    try {
        const { company_name, company_country, company_registration_number, phone, work_email, ...account } = form;
        const business = employer.value ? { company_name, company_country, company_registration_number, phone, work_email } : {};
        await auth.register(props.audience, { ...account, ...business });
        const next = safeRedirect(route.query.redirect, auth.homePath);
        await router.push({ path: '/email/verify', query: { next } });
    } catch {
        // The form shows the server error and preserves the entered values.
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
  <section class="mx-auto w-full max-w-xl space-y-6 p-6 sm:p-8">
    <template v-if="!audience">
      <h1 class="text-2xl font-semibold text-strong">Create your JobBoard account</h1>
      <div class="grid gap-3 sm:grid-cols-2">
        <RouterLink :to="{ path: '/register/candidate', query: route.query }" class="rounded-xl border border-subtle bg-surface p-4 hover:border-primary focus-visible:outline-2 focus-visible:outline-focus">
          <span class="block font-semibold text-strong">Find a job</span>
          <span class="mt-1 block text-sm text-muted">Create a profile and apply for roles.</span>
        </RouterLink>
        <RouterLink :to="{ path: '/register/employer', query: route.query }" class="rounded-xl border border-subtle bg-surface p-4 hover:border-primary focus-visible:outline-2 focus-visible:outline-focus">
          <span class="block font-semibold text-strong">Hire your team</span>
          <span class="mt-1 block text-sm text-muted">Register a company and manage hiring.</span>
        </RouterLink>
      </div>
    </template>

    <template v-else>
      <div>
        <RouterLink :to="{ path: '/register', query: route.query }" class="text-sm font-semibold text-primary hover:underline">Change account type</RouterLink>
        <h1 class="mt-2 text-2xl font-semibold text-strong">{{ employer ? 'Create an employer account' : 'Create a candidate account' }}</h1>
      </div>

      <p v-if="loading" class="text-sm text-muted" role="status">Loading registration options…</p>
      <div v-if="lookupError" class="space-y-2 rounded-md bg-danger-surface p-3 text-sm text-danger" role="alert">
        <p>{{ lookupError }}</p>
        <button type="button" class="font-semibold underline" @click="lookup">Retry</button>
      </div>

      <form class="space-y-5" @submit.prevent="register">
        <AuthFeedback />
        <div class="grid gap-4 sm:grid-cols-2">
          <FormField id="first_name" name="first_name" label="First name" :error="auth.errors.first_name" required>
            <FormInput v-model.trim="form.first_name" autocomplete="given-name" maxlength="100" />
          </FormField>
          <FormField id="last_name" name="last_name" label="Last name" :error="auth.errors.last_name" required>
            <FormInput v-model.trim="form.last_name" autocomplete="family-name" maxlength="100" />
          </FormField>
        </div>
        <FormField id="email" name="email" label="Email address" :error="auth.errors.email" required>
          <FormEmailInput v-model.trim="form.email" autocomplete="username" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
        </FormField>
        <div class="grid gap-4 sm:grid-cols-2">
          <FormField id="country_code" name="country_code" label="Your country" :error="auth.errors.country_code" required>
            <FormSelect v-model="form.country_code" autocomplete="country" placeholder="Choose a country" :options="countries" />
          </FormField>
          <FormField id="preferred_locale" name="preferred_locale" label="Preferred language" :error="auth.errors.preferred_locale" required>
            <FormSelect v-model="form.preferred_locale" autocomplete="language" placeholder="Choose a language" :options="languages" />
          </FormField>
        </div>
        <fieldset v-if="employer" class="space-y-4 rounded-lg border border-subtle p-4">
          <legend class="px-1 text-sm font-semibold text-strong">Company details</legend>
          <FormField id="company_name" name="company_name" label="Company name" :error="auth.errors.company_name" required>
            <FormInput v-model.trim="form.company_name" autocomplete="organization" maxlength="150" />
          </FormField>
          <div class="grid gap-4 sm:grid-cols-2">
            <FormField id="company_country" name="company_country" label="Registration country" :error="auth.errors.company_country" required>
              <FormSelect v-model="form.company_country" autocomplete="section-company country" placeholder="Choose a country" :options="countries" />
            </FormField>
            <FormField id="company_registration_number" name="company_registration_number" label="Registration number (optional)" :error="auth.errors.company_registration_number">
              <FormInput v-model.trim="form.company_registration_number" maxlength="64" />
            </FormField>
          </div>
          <div class="grid gap-4 sm:grid-cols-2">
          <FormField id="phone" name="phone" label="Company phone" :error="auth.errors.phone" required>
            <FormPhoneInput v-model.trim="form.phone" autocomplete="work tel" maxlength="32" />
          </FormField>
            <FormField id="work_email" name="work_email" label="Work email (optional)" :error="auth.errors.work_email">
              <FormEmailInput v-model.trim="form.work_email" autocomplete="work email" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
            </FormField>
          </div>
        </fieldset>
        <FormField id="password" name="password" label="Password" description="Use at least 12 characters. Password managers can generate one for you." :error="auth.errors.password" required>
          <AuthPasswordInput v-model="form.password" autocomplete="new-password" minlength="12" maxlength="72" />
        </FormField>
        <FormField id="password_confirmation" name="password_confirmation" label="Confirm password" required>
          <AuthPasswordInput v-model="form.password_confirmation" autocomplete="new-password" minlength="12" maxlength="72" />
        </FormField>
        <div class="space-y-3">
          <details v-if="terms" class="rounded-md border border-subtle p-3 text-sm text-muted">
            <summary class="cursor-pointer font-semibold text-strong">{{ terms.title }}</summary>
            <p class="mt-2 whitespace-pre-wrap">{{ terms.body }}</p>
          </details>
          <FormField id="terms_accepted" name="terms_accepted" :error="auth.errors.terms_accepted" required>
            <FormCheckbox v-model="form.terms_accepted" label="I accept the JobBoard terms" />
          </FormField>
          <FormField id="marketing_consent" name="marketing_consent" :error="auth.errors.marketing_consent">
            <FormCheckbox v-model="form.marketing_consent" label="Email me JobBoard updates and offers (optional)" />
          </FormField>
        </div>
        <UiButton class="w-full" type="submit" :disabled="submitting || !loaded">{{ submitting ? 'Creating account…' : 'Create account' }}</UiButton>
      </form>
    </template>

    <p class="text-sm text-muted">
      Already have an account?
      <RouterLink :to="{ name: 'login', query: route.query }" class="font-semibold text-primary hover:underline">Sign in</RouterLink>
    </p>
  </section>
</template>
