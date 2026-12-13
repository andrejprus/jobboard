<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import { defineAsyncComponent, useTemplateRef } from 'vue';
import type { ApplicationSubmissionResponse, PublicJob } from '@/types/openapi.generated';
import UiLink from '@/components/ui/UiLink.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { statusLabel } from '@/localization/statusLabel';
import UiButton from '@/components/ui/UiButton.vue';

const JobApplicationDialog = defineAsyncComponent(() => import('@/components/applications/JobApplicationDialog.vue'));
defineProps<{
    job: PublicJob;
    ownsJob: boolean;
    isClosed: boolean;
    externalApplication: string | null;
    redirectQuery: { redirect: string };
    application: { status?: string } | null;
    checkingApplication: boolean;
    applicationLookupFailed: boolean;
    duplicate: string;
    successMessage: string;
    dialogCreated: boolean;
}>();
defineEmits<{ retry: []; apply: []; submitted: [result: ApplicationSubmissionResponse]; duplicate: [message: string] }>();
const applicationOpen = defineModel<boolean>('open', { required: true });
const authStore = useAuthStore();
const { text: t } = useLanguageStore();
const applicationResult = useTemplateRef<HTMLElement>('applicationResult');
defineExpose({ focusResult: () => applicationResult.value?.focus() });
</script>

<template>
  <div v-if="ownsJob" class="mt-4 space-y-3 text-sm" data-test="owner-links">
    <p class="text-secondary">{{ t('jobs.ui.you-posted-this-job') }}</p>
    <UiRegion layout="actions">
      <UiButton icon="candidate-search" variant="secondary" :to="{ name: 'candidate-match', params: { id: job.id } }">{{ t('jobs.ui.view-matching-candidates') }}</UiButton>
      <UiButton icon="resume" variant="secondary" :to="{ name: 'employer.candidates', query: { company_id: job.company.id, job_id: job.id } }">{{ t('jobs.ui.view-applications') }}</UiButton>
    </UiRegion>
  </div>

  <p v-else-if="isClosed && !application" class="mt-4 text-sm text-secondary" data-test="closed">{{ t('jobs.detail.applicationsClosed') }}</p>

  <UiButton icon="external" v-else-if="externalApplication && !application" :href="externalApplication" class="justify-self-start" rel="noopener noreferrer" target="_blank">
    {{ t('jobs.detail.applyExternally') }}
  </UiButton>

  <div v-else-if="!authStore.isAuthenticated" class="mt-4 text-sm text-secondary" data-test="guest">
    <UiButton icon="login" :to="{ name: 'login', query: redirectQuery }">{{ t('jobs.ui.log-in-to-apply') }}</UiButton>
    <p class="mt-2">
      {{ t('jobs.ui.new-here') }}
      <UiLink purpose="text" :to="{ name: 'register', query: redirectQuery }">{{ t('navigation.register') }}</UiLink>
    </p>
  </div>

  <template v-else-if="authStore.isSeeker">
    <div v-if="applicationLookupFailed && !application && !duplicate" class="mt-4" data-test="application-lookup-error">
      <StateBlock state="error" :message="t('candidate.applications.loadError')" :action-label="t('common.retry')" @action="$emit('retry')" />
    </div>
    <div v-if="application" ref="applicationResult" tabindex="-1" class="mt-4 rounded-md bg-success-surface border border-success-line p-4 text-sm" data-test="applied">
      <p role="status" class="font-medium text-success">{{ successMessage || t('jobs.application.submitted') }}</p>
      <p class="mt-2 text-success">{{ t('jobs.ui.status-2') }} <UiStatusBadge :status="application.status || 'pending'" :label="statusLabel(application.status || 'pending')" /></p>
      <UiButton icon="resume" variant="secondary" :to="{ name: 'candidate.applications' }" class="mt-2">{{ t('jobs.ui.see-all-my-applications') }}</UiButton>
    </div>

    <div v-else-if="duplicate" ref="applicationResult" tabindex="-1" class="mt-4 rounded-md bg-warning-surface border border-warning-line p-4 text-sm text-warning" data-test="already-applied">
      <p>{{ duplicate }}</p>
      <UiButton icon="resume" variant="secondary" :to="{ name: 'candidate.applications' }" class="mt-2">{{ t('jobs.ui.see-all-my-applications') }}</UiButton>
    </div>

    <UiButton icon="send" v-else class="mt-4" :loading="checkingApplication" :loading-label="t('common.ui.loading-applications')" data-test="open-application" @click="$emit('apply')">
      {{ t('jobs.application.dialogTitle') }}
    </UiButton>
    <JobApplicationDialog v-if="dialogCreated && !application && !duplicate" :key="job.id" v-model:open="applicationOpen" :job="job"
      @submitted="$emit('submitted', $event)" @duplicate="$emit('duplicate', $event)" />
  </template>

  <p v-else class="mt-4 text-sm text-secondary" data-test="employer-note">{{ t('jobs.application.employerForbidden') }}</p>
</template>
