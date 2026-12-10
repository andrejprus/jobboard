<script setup>
import { Cabinet } from '@/generated/enums';
import { onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { acceptCompanyInvitation, previewCompanyInvitation } from '@/modules/companies/api';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { formatDate, humanize } from '@/composables/employerWorkspace';
import { errorMessage } from '@/localization/apiErrors';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const { text: t } = useLanguageStore();
const token = ref('');
const ready = ref(false);
const saving = ref(false);
const loading = ref(false);
const invitation = ref(null);
const error = ref('');
const storageKey = 'jobboard-company-invitation';

onMounted(async () => {
    const fragment = route.hash.slice(1);
    try {
        if (/^[0-9a-f]{64}$/.test(fragment)) sessionStorage.setItem(storageKey, fragment);
        token.value = /^[0-9a-f]{64}$/.test(fragment) ? fragment : sessionStorage.getItem(storageKey) ?? '';
    } catch {
        token.value = /^[0-9a-f]{64}$/.test(fragment) ? fragment : '';
    }
    if (route.hash) await router.replace({ name: 'company-invitation' });
    ready.value = true;
});

watch([ready, () => auth.cabinet], async ([loaded, cabinet], _, onCleanup) => {
    if (!loaded || cabinet !== Cabinet.Employer || !token.value) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    loading.value = true;
    try {
        const { data } = await previewCompanyInvitation(token.value, { signal: controller.signal });
        if (!controller.signal.aborted) invitation.value = data;
    } catch (failure) {
        if (!controller.signal.aborted) error.value = errorMessage(failure, t('errors.actionFailed'));
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
});

async function accept() {
    if (saving.value || !token.value) return;
    saving.value = true;
    error.value = '';
    try {
        const { data } = await acceptCompanyInvitation(token.value);
        token.value = '';
        try {
            sessionStorage.removeItem(storageKey);
        } catch { /* Storage is optional when the link is opened in an authenticated tab. */ }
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
  <UiCard class="mx-auto max-w-lg space-y-4">
    <h1 class="text-page-title text-strong">{{ t('employer.team.invitationTitle') }}</h1>
    <template v-if="ready">
      <p v-if="!token" class="text-secondary">{{ t('employer.team.invitationMissing') }}</p>
      <template v-else-if="!auth.isAuthenticated">
        <p class="text-secondary">{{ t('employer.team.invitationSignIn') }}</p>
        <UiButton :to="{ name: 'login', query: { redirect: '/company-invitation' } }">{{ t('auth.signIn') }}</UiButton>
      </template>
      <p v-else-if="auth.cabinet !== Cabinet.Employer" class="text-secondary">{{ t('employer.team.invitationSignIn') }}</p>
      <template v-else>
        <UiAlert v-if="error" variant="danger">{{ error }}</UiAlert>
        <p v-if="loading" role="status" class="text-secondary">{{ t('common.ui.loading') }}</p>
        <template v-if="invitation">
          <h2 class="wrap-anywhere text-section-heading text-strong">{{ invitation.company.name }}</h2>
          <p class="text-secondary">{{ humanize(invitation.role) }} · {{ formatDate(invitation.expires_at) }}</p>
          <UiButton :loading="saving" :loading-label="t('common.ui.loading')" @click="accept">{{ t('employer.team.acceptInvitation') }}</UiButton>
        </template>
      </template>
    </template>
  </UiCard>
</template>
