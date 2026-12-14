<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import FormGroup from '@/components/forms/FormGroup.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import { pagePath } from '../../../router/pagePath.ts';
import UiForm from '@/components/forms/UiForm.vue';
import { Cabinet } from '@/generated/enums';
import { loadRegistrationTerms } from '@/modules/identity/api';
import { useLanguageStore } from '@/stores/language';
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormPhoneInput from '@/components/forms/FormPhoneInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiSpinner from '@/components/feedback/UiSpinner.vue';
import { useGeographyLabels } from '@/modules/geography/labels';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { safeRedirect } from '@/router/redirect';
import { useAuthStore } from '@/stores/auth';
import AuthFeedback from '@/components/feedback/AuthFeedback.vue';
import AuthPanel from '../components/AuthPanel.vue';
import PasswordSetupFields from '../components/PasswordSetupFields.vue';
import RegistrationDetails from '../components/RegistrationDetails.vue';
import RegistrationOverview from '../components/RegistrationOverview.vue';

const props = defineProps({ audience: { type: String, default: '' } });
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const employer = computed(() => props.audience === Cabinet.Employer);
const loading = ref(false);
const lookupError = ref('');
const submitting = ref(false);
const loaded = ref(false);
const { text } = useGeographyLabels();
const language = useLanguageStore();
const t = language.text;
const accountLocation = ref({ country: null, region: null, city: null });
const companyLocation = ref({ country: null, region: null, city: null });
const locationValues = computed(() => ({
    country_code: accountLocation.value.country,
    region_id: accountLocation.value.region,
    city_id: accountLocation.value.city,
    company_country: companyLocation.value.country,
    company_region_id: companyLocation.value.region,
    company_city_id: companyLocation.value.city,
}));
const languages = computed(() => language.languages.map(({ code, name, native_name, direction }) => ({
    value: code, label: native_name ?? name, lang: code, dir: direction ?? 'auto',
})));
const terms = ref(null);
const termsVersion = computed(() => terms.value?.version ?? null);
const termsLoading = ref(false);
const termsUnavailable = ref(false);
const termsRetry = ref(0);
const form = reactive({
    first_name: '', last_name: '', email: '', password: '', password_confirmation: '',
    preferred_locale: '', terms_accepted: false, marketing_consent: false,
    company_name: '', company_registration_number: '', phone: '', work_email: '',
});

async function lookup() {
    loading.value = true;
    lookupError.value = '';
    try {
        await language.initialize();
        loaded.value = languages.value.length > 0;
        if (loaded.value && !languages.value.some(({ value }) => value === form.preferred_locale)) {
            form.preferred_locale = language.current;
        }
        if (!loaded.value) lookupError.value = t('auth.languagesUnavailable');
    } catch {
        lookupError.value = t('auth.registrationOptionsFailed');
    } finally {
        loading.value = false;
    }
}

watch([() => form.preferred_locale, termsRetry], async ([locale, retry], [previous], onCleanup) => {
    if (!locale) return;
    const request = new AbortController();
    onCleanup(() => request.abort());
    if (previous && locale !== previous) form.terms_accepted = false;
    terms.value = null;
    termsLoading.value = true;
    termsUnavailable.value = false;
    try {
        const response = await loadRegistrationTerms({ params: { locale }, signal: request.signal, fresh: retry > 0 });
        if (!request.signal.aborted) {
            terms.value = response.data.data;
            termsUnavailable.value = !termsVersion.value;
        }
    } catch {
        if (!request.signal.aborted) termsUnavailable.value = true;
    } finally {
        if (!request.signal.aborted) termsLoading.value = false;
    }
});

watch(() => props.audience, (audience) => {
    auth.clearErrors();
    form.password = '';
    form.password_confirmation = '';
    form.terms_accepted = false;
    if (audience && !loaded.value && !loading.value) lookup();
}, { immediate: true });

async function register() {
    if (submitting.value || !loaded.value || !props.audience || !termsVersion.value) return;
    submitting.value = true;
    try {
        const { company_name, company_registration_number, phone, work_email, ...account } = form;
        const { country_code, region_id, city_id, company_country, company_region_id, company_city_id } = locationValues.value;
        const geography = employer.value ? { country_code } : { country_code, region_id, city_id };
        const business = employer.value ? {
            company_name, company_country, company_region_id, company_city_id, company_registration_number, phone, work_email,
        } : {};
        await auth.register(props.audience, { ...account, ...geography, ...business, terms_version: termsVersion.value });
        const next = safeRedirect(route.query.redirect, `/${props.audience}/onboarding`);
        await router.push({ path: pagePath('verify-email'), query: { next } });
    } catch {
        if (auth.errors.terms_accepted || auth.errors.terms_version) {
            form.terms_accepted = false;
            termsRetry.value++;
        }
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
  <RegistrationOverview v-if="!audience" />
  <UiRegion v-else class="registration-layout" :data-audience="audience">
    <AuthPanel :title="employer ? t('auth.employerTitle') : t('auth.candidateTitle')"
      :icon="employer ? 'companies' : 'candidate'">
      <template #before-title>
        <UiButton icon="back" variant="ghost" size="sm" :to="{ name: 'register', query: route.query }" class="registration-change">{{ t('auth.changeAccountType') }}</UiButton>
      </template>
      <UiText inherit v-if="loading" class="ui-row text-sm text-muted" role="status">
        <UiSpinner size="sm" label="" /> {{ t('auth.loadingOptions') }}
      </UiText>
      <UiRegion v-if="lookupError" class="space-y-2 rounded-md bg-danger-surface p-3 text-sm text-danger" role="alert">
        <UiText inherit>{{ lookupError }}</UiText>
        <UiButton variant="secondary" icon="refresh" type="button" @click="lookup"> {{ t('common.retry') }}</UiButton>
      </UiRegion>

      <UiForm :validation-route="employer ? 'auth.register.employer' : 'auth.register.candidate'" :validation-values="{ ...form, ...locationValues }" class="registration-form" :aria-busy="submitting || undefined" @submit="register">
        <AuthFeedback />
        <FormGroup class="registration-group" icon="profile" :legend="t('auth.registration.accountDetails')">
          <UiRegion layout="columns">
            <FormField id="first_name" name="first_name" :label="t('common.firstName')" :error="auth.errors.first_name" required>
              <FormInput v-model.trim="form.first_name" autocomplete="given-name" maxlength="100" />
            </FormField>
            <FormField id="last_name" name="last_name" :label="t('common.lastName')" :error="auth.errors.last_name" required>
              <FormInput v-model.trim="form.last_name" autocomplete="family-name" maxlength="100" />
            </FormField>
          </UiRegion>
          <UiRegion layout="columns" class="registration-contact">
            <FormField id="email" name="email" :label="t('common.email')" :error="auth.errors.email" required>
              <FormEmailInput v-model.trim="form.email" autocomplete="username" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
            </FormField>
            <FormField id="preferred_locale" name="preferred_locale" :label="t('auth.preferredLanguage')" :error="auth.errors.preferred_locale" required>
              <FormSelect v-model="form.preferred_locale" flag-kind="language" autocomplete="language" :placeholder="t('common.selectLanguage')" :options="languages" />
            </FormField>
          </UiRegion>
          <FormLocationSelect id="country_code" v-model="accountLocation" :country-label="text('yourCountry')"
            :field-names="{ country: 'country_code', region: 'region_id', city: 'city_id' }" :errors="auth.errors"
            :max-level="employer ? 'country' : 'city'" region-id="region_id" city-id="city_id" :required="employer" required-level="country" />
        </FormGroup>
        <FormGroup v-if="employer" class="registration-group" icon="companies" :legend="t('auth.companyDetails')">
          <UiText inherit class="text-sm text-secondary">{{ t('auth.registration.companyHint') }}</UiText>
          <FormField id="company_name" name="company_name" :label="t('auth.companyName')" :error="auth.errors.company_name" required>
            <FormInput v-model.trim="form.company_name" autocomplete="organization" maxlength="150" />
          </FormField>
          <FormLocationSelect id="company_country" v-model="companyLocation" :country-label="text('companyCountry')"
            :field-names="{ country: 'company_country', region: 'company_region_id', city: 'company_city_id' }" :errors="auth.errors"
            region-id="company_region_id" city-id="company_city_id" required required-level="country" />
          <FormField icon="statistics" id="company_registration_number" name="company_registration_number" :label="t('auth.registrationNumber')" :error="auth.errors.company_registration_number">
            <FormInput v-model.trim="form.company_registration_number" maxlength="64" />
          </FormField>
          <UiRegion layout="columns">
            <FormField id="phone" name="phone" :label="t('auth.companyPhone')" :error="auth.errors.phone">
              <FormPhoneInput v-model.trim="form.phone" autocomplete="work tel" maxlength="32" />
            </FormField>
            <FormField id="work_email" name="work_email" :label="t('auth.workEmail')" :error="auth.errors.work_email">
              <FormEmailInput v-model.trim="form.work_email" autocomplete="work email" autocapitalize="none" autocorrect="off" :spellcheck="false" maxlength="255" />
            </FormField>
          </UiRegion>
        </FormGroup>
        <FormGroup class="registration-group" icon="security" :legend="t('auth.registration.securityAndTerms')">
          <PasswordSetupFields v-model:password="form.password" v-model:confirmation="form.password_confirmation"
            :label="t('common.password')" :confirmation-label="t('auth.confirmPassword')"
            :error="auth.errors.password" :confirmation-error="auth.errors.password_confirmation" />
          <UiRegion class="registration-consent">
            <UiDisclosure v-if="termsVersion" :lang="terms.locale" class="text-sm text-secondary" :summary="terms.title">
              <RichTextContent :value="terms.body_document ?? terms.body" class="mt-2" />
            </UiDisclosure>
            <UiText inherit v-else-if="termsLoading" class="ui-row text-sm text-secondary" role="status">
              <UiSpinner size="sm" label="" /> {{ t('components.loading') }}
            </UiText>
            <UiAlert v-else-if="termsUnavailable" variant="warning" :title="t('auth.termsUnavailable')" announce>
              <UiButton icon="refresh" size="sm" variant="secondary" @click="termsRetry++">{{ t('common.retry') }}</UiButton>
            </UiAlert>
            <FormField id="terms_accepted" name="terms_accepted" :error="auth.errors.terms_accepted ?? auth.errors.terms_version" :disabled="!termsVersion" required>
              <FormCheckbox icon="security" v-model="form.terms_accepted" :label="t('auth.terms')" />
            </FormField>
            <FormField id="marketing_consent" name="marketing_consent" :error="auth.errors.marketing_consent">
              <FormCheckbox icon="notifications" v-model="form.marketing_consent" :label="t('auth.marketing')" />
            </FormField>
          </UiRegion>
        </FormGroup>
        <UiButton icon="register" size="lg" class="w-full" type="submit" :loading="submitting" :disabled="submitting || !loaded || !termsVersion">{{ submitting ? t('auth.creatingAccount') : t('auth.createAccount') }}</UiButton>
      </UiForm>

      <template #footer>
        {{ t('auth.alreadyRegistered') }}
        <UiLink purpose="text" :to="{ name: 'login', query: route.query }" class="font-semibold">{{ t('auth.signIn') }}</UiLink>
      </template>
    </AuthPanel>
    <RegistrationDetails />
  </UiRegion>
</template>
