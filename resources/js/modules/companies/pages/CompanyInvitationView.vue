<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import { pagePath } from '../../../router/pagePath.ts';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { Cabinet } from '@/generated/enums';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { acceptCompanyInvitation, previewCompanyInvitation } from '@/modules/companies/api';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { formatDate, humanize } from '@/composables/employerWorkspace';
import { errorMessage } from '@/localization/apiErrors';
import { consumeLegacyInvitation } from '@/router/companyInvitation';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';

const auth = useAuthStore();
const router = useRouter();
const { text: t } = useLanguageStore();
const code = ref('');
const saving = ref(false);
const loading = ref(false);
const invitation = ref(null);
const error = ref('');
const invalid = ref(false);
let previewRequest;

watch(code, () => {
    previewRequest?.abort();
    invitation.value = null;
    loading.value = false;
    error.value = '';
    invalid.value = false;
}, { flush: 'sync' });

onMounted(() => {
    if (auth.cabinet !== Cabinet.Employer) return;
    code.value = consumeLegacyInvitation();
    if (code.value) void review();
});

onBeforeUnmount(() => previewRequest?.abort());

async function review() {
    if (auth.cabinet !== Cabinet.Employer || loading.value || saving.value) return;
    const token = code.value.trim().toLowerCase();
    invalid.value = !/^[0-9a-f]{64}$/.test(token);
    if (invalid.value) {
        document.getElementById('invitation-code')?.focus();
        return;
    }

    invitation.value = null;
    error.value = '';
    const controller = new AbortController();
    previewRequest = controller;
    loading.value = true;
    try {
        const { data } = await previewCompanyInvitation(token, { signal: controller.signal });
        if (!controller.signal.aborted) invitation.value = data;
    } catch (failure) {
        if (!controller.signal.aborted) error.value = errorMessage(failure, t('errors.actionFailed'));
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}

async function accept() {
    if (saving.value || !invitation.value) return;
    saving.value = true;
    error.value = '';
    try {
        const { data } = await acceptCompanyInvitation(code.value.trim().toLowerCase());
        code.value = '';
        window.dispatchEvent(new Event('employer-companies-updated'));
        await router.replace({ name: 'employer.dashboard', query: { company_id: String(data.company_id) } });
    } catch (failure) {
        error.value = errorMessage(failure, t('errors.actionFailed'));
    } finally {
        saving.value = false;
    }
}
</script>

<template>
  <UiCard variant="surface" class="ui-editor-form ui-editor-inline">
    <UiHeading as="h1" class="text-page-title text-strong">{{ t('employer.team.invitationTitle') }}</UiHeading>
    <template v-if="!auth.isAuthenticated || auth.cabinet !== Cabinet.Employer">
      <UiText inherit class="text-secondary">{{ t('employer.team.invitationSignIn') }}</UiText>
      <UiButton icon="login" v-if="!auth.isAuthenticated" :to="{ name: 'login', query: { redirect: pagePath('company-invitation') } }">{{ t('auth.signIn') }}</UiButton>
    </template>
    <template v-else>
      <UiForm validation-route="audience.employer.team.invitations.preview" class="ui-editor-form" novalidate @submit="review">
        <FormField icon="password" id="invitation-code" :label="t('employer.team.invitationCode')" :description="t('employer.team.invitationCodeHint')"
          :error="invalid ? t('employer.team.invitationCodeInvalid') : ''" :disabled="saving" required>
          <FormInput v-model.trim="code" type="password" maxlength="64" autocomplete="one-time-code" :spellcheck="false" />
        </FormField>
        <UiRegion class="ui-editor-actions">
          <UiButton icon="view" type="submit" variant="secondary" :disabled="saving" :loading="loading" :loading-label="t('common.ui.loading')">
            {{ t('employer.team.reviewInvitation') }}
          </UiButton>
        </UiRegion>
      </UiForm>
      <UiAlert v-if="error" variant="danger" announce>{{ error }}</UiAlert>
      <template v-if="invitation">
        <UiHeading as="h2" class="wrap-anywhere text-section-heading text-strong">{{ invitation.company.name }}</UiHeading>
        <UiText inherit class="text-secondary">{{ humanize(invitation.role) }} · {{ formatDate(invitation.expires_at) }}</UiText>
        <UiButton icon="confirm" :loading="saving" :loading-label="t('common.ui.loading')" @click="accept">{{ t('employer.team.acceptInvitation') }}</UiButton>
      </template>
    </template>
  </UiCard>
</template>
