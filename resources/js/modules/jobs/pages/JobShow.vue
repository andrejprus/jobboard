<script setup>
import { ApplicationMethod, JobStatus } from '@/generated/enums';
import { loadApplicationForJob } from '@/modules/jobs/api';
import { computed, defineAsyncComponent, nextTick, onScopeDispose, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { richTextPlain } from '@/components/forms/richTextContent';
import { useJobResults } from '@/modules/jobs/composables/useJobResults';
import { relativeJobDate } from '@/modules/jobs/utils/jobDate';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiBreadcrumbs from '@/components/navigation/UiBreadcrumbs.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import JobDetailActions from '../components/JobDetailActions.vue';
import JobDetailContent from '@/components/jobs/JobDetailContent.vue';
import JobList from '@/components/jobs/JobList.vue';
import { publicJobs } from '../api/publicJobs';
import { formatJobSalary } from '../utils/jobPresentation';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { statusLabel } from '@/composables/candidateWorkspace';
import ReportContent from '@/components/feedback/ReportContent.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';

const JobApplicationDialog = defineAsyncComponent(() => import('@/components/applications/JobApplicationDialog.vue'));

const route = useRoute();
const router = useRouter();
const jobResults = useJobResults();
const authStore = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;

const job = computed(() => jobResults.job);
const postedAt = computed(() => job.value?.posted_at ?? job.value?.created_at);
const notFound = computed(() => jobResults.errorStatus === 404);
const isPublic = computed(() => job.value?.is_public !== false);
const acceptsApplications = computed(() => job.value?.accepts_applications ?? job.value?.status === JobStatus.Active);
const isClosed = computed(() => !acceptsApplications.value);
const salary = computed(() => {
    const info = job.value?.form?.salary;
    const amount = formatJobSalary(info, job.value?.salary_range, job.value?.currency, language.current, t);
    const negotiable = [true, 1, '1'].includes(info?.negotiable) ? t('jobForm.ui.negotiable-salary') : '';
    return [amount, negotiable].filter(Boolean).join(' · ');
});
const breadcrumbs = computed(() => [
    { id: 'home', label: t('navigation.public.home'), to: { name: 'home' } },
    { id: 'jobs', label: t('jobs.ui.back-to-jobs'), to: { name: 'jobs' } },
    ...(job.value ? [{ id: 'detail', label: job.value.title }] : []),
]);
const applicationOptions = computed(() => job.value?.form?.application ?? {});
const externalApplication = computed(() => applicationOptions.value.method === ApplicationMethod.External
    && /^https?:\/\//i.test(applicationOptions.value.external_url ?? '') ? applicationOptions.value.external_url : null);
const ownsJob = computed(() => authStore.isEmployer && authStore.user.company?.id === job.value?.company?.id);
const redirectQuery = computed(() => ({ redirect: route.fullPath }));
const companyWebsite = computed(() => {
    const site = job.value?.company?.website?.trim();
    if (!site) return null;
    const address = /^[a-z][a-z0-9+.-]*:\/\//i.test(site) ? site : `https://${site}`;
    try {
        const url = new URL(address);
        return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password ? address : null;
    } catch {
        return null;
    }
});

const similar = ref([]);
const similarError = ref('');
const similarRetry = ref(0);
watch([job, () => language.current, similarRetry], async ([loaded], _, onCleanup) => {
    similar.value = [];
    similarError.value = '';
    if (!loaded || !isPublic.value) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        const { data } = await publicJobs.similar(loaded.slug, { signal: controller.signal, fresh: similarRetry.value > 0 });
        if (!controller.signal.aborted) similar.value = data.data;
    } catch {
        if (!controller.signal.aborted) similarError.value = t('jobs.detail.similarFailure');
    }
});

const application = ref(null);
const applicationOpen = ref(false);
const dialogCreated = ref(false);
const checkingApplication = ref(false);
const applicationLookupFailed = ref(false);
const duplicate = ref('');
const successMessage = ref('');
const applicationResult = ref(null);
const canOpenApplication = computed(() => authStore.isSeeker && acceptsApplications.value && !externalApplication.value
    && !checkingApplication.value && !application.value && !duplicate.value);
let lookup;

function showApplicationDialog() {
    if (!canOpenApplication.value) return;
    dialogCreated.value = true;
    applicationOpen.value = true;
}

async function submitted({ application: saved, message }) {
    applicationOpen.value = false;
    application.value = saved;
    successMessage.value = message || t('jobs.detail.submittedSuccess');
    await nextTick();
    applicationResult.value?.focus();
}

async function markDuplicate(message) {
    applicationOpen.value = false;
    duplicate.value = message;
    await nextTick();
    applicationResult.value?.focus();
}

// A seeker who already applied sees their application instead of the form.
const loadMyApplication = async (jobId, signal) => {
    checkingApplication.value = true;
    applicationLookupFailed.value = false;
    try {
        const response = await loadApplicationForJob({ params: { job_id: jobId }, signal });
        if (!signal.aborted) application.value = response.data.data?.[0] ?? null;
    } catch {
        if (!signal.aborted) applicationLookupFailed.value = true;
    } finally {
        if (!signal.aborted) checkingApplication.value = false;
    }
};

function retryApplicationLookup() {
    if (job.value && lookup && !checkingApplication.value) loadMyApplication(job.value.id, lookup.signal);
}

const loadJob = async (slug) => {
    lookup?.abort();
    const request = new AbortController();
    lookup = request;
    applicationOpen.value = false;
    dialogCreated.value = false;
    checkingApplication.value = authStore.isSeeker;
    applicationLookupFailed.value = false;
    application.value = null;
    successMessage.value = '';
    duplicate.value = '';
    const { signal } = request;
    const loaded = await jobResults.fetchJob(slug, { signal });
    if (signal.aborted) return;
    if (loaded && authStore.isSeeker) await loadMyApplication(loaded.id, signal);
    if (!signal.aborted) checkingApplication.value = false;
};

watch(() => route.params.slug, (slug) => {
    if (slug) loadJob(slug);
    else lookup?.abort();
}, { immediate: true });
onScopeDispose(() => lookup?.abort());

function focusTarget(hash) {
    const panel = document.getElementById(hash === '#report' ? 'report' : 'apply');
    if (!panel) return;
    if (hash === '#report') {
        const form = panel.querySelector('details');
        if (form) form.open = true;
        panel.querySelector('summary')?.focus({ preventScroll: true });
    } else {
        panel.focus({ preventScroll: true });
    }
    panel.scrollIntoView?.({ block: 'start' });
    if (hash === '#apply') showApplicationDialog();
}

watch([job, () => route.hash, checkingApplication], async ([loaded, hash]) => {
    if (!loaded || !['#apply', '#report'].includes(hash) || (hash === '#apply' && checkingApplication.value)) return;
    await nextTick();
    focusTarget(hash);
}, { flush: 'post' });

const applyInView = ref(false);
const showApplyShortcut = computed(() => Boolean(job.value && acceptsApplications.value && !ownsJob.value
    && (externalApplication.value || authStore.isSeeker || !authStore.isAuthenticated)));
watch(job, async (loaded, _, onCleanup) => {
    applyInView.value = false;
    if (!loaded || typeof IntersectionObserver !== 'function') return;
    let active = true;
    let observer;
    onCleanup(() => {
        active = false;
        observer?.disconnect();
    });
    await nextTick();
    const panel = document.getElementById('apply');
    if (!active || !panel) return;
    observer = new IntersectionObserver(([entry]) => { applyInView.value = entry.isIntersecting; }, { rootMargin: '0px 0px -64px 0px' });
    observer.observe(panel);
}, { flush: 'post' });

async function goToApplication() {
    if (route.hash === '#apply') {
        focusTarget('#apply');
        return;
    }
    await router.push({ hash: '#apply' });
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <div class="bg-canvas min-h-screen py-8">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
      <UiBreadcrumbs :items="breadcrumbs" :label="t('jobs.detail.breadcrumbs')">
        <template #item="{ item }"><UiIcon v-if="item.id === 'jobs'" name="back" /> {{ item.label }}</template>
      </UiBreadcrumbs>

      <div v-if="jobResults.loading" class="mt-6" data-test="loading">
        <StateBlock state="loading" :title="uiText('jobs.ui.loading-job')" />
      </div>

      <div v-else-if="notFound" class="mt-6 bg-surface rounded-lg shadow-sm border border-subtle p-8 text-center" data-test="not-found">
        <h1 class="text-page-title text-strong">{{ uiText('jobs.ui.job-not-found') }}</h1>
        <p class="mt-2 text-muted">{{ uiText('jobs.detail.missingHint') }}</p>
        <router-link :to="{ name: 'jobs' }" class="mt-4 inline-block text-sm font-semibold text-primary hover:text-primary">{{ uiText('jobs.ui.browse-all-jobs') }}</router-link>
      </div>

      <div v-else-if="jobResults.error" class="mt-6" data-test="error">
        <StateBlock state="error" :message="jobResults.error" :action-label="t('common.retry')" @action="loadJob(route.params.slug)" />
      </div>

      <div v-else-if="job" class="job-detail-page mt-5 space-y-5">
        <header class="job-detail-panel">
          <div class="flex items-start gap-4">
            <UiAvatar v-if="job.company?.name" :name="job.company.name" :src="job.company.logo ?? ''" size="md" decorative />
            <div class="min-w-0 flex-1 wrap-anywhere">
              <UiHeading as="h1" size="lg">{{ job.title }}</UiHeading>
              <RouterLink v-if="job.company?.slug" :to="{ name: 'company-details', params: { slug: job.company.slug } }"
                  class="font-medium text-primary hover:underline">{{ job.company.name }}</RouterLink>
              <p v-else-if="job.company?.name" class="text-secondary">{{ job.company.name }}</p>
            </div>
          </div>
          <div v-if="job.category || isClosed" class="flex flex-wrap gap-2">
            <UiBadge v-if="job.category" variant="info">{{ job.category }}</UiBadge>
            <UiBadge v-if="isClosed" variant="danger">{{ t('common.ui.closed') }}</UiBadge>
          </div>
          <JobDetailActions v-if="isPublic" :job="job" :allow-favorite="acceptsApplications" />
        </header>

        <div class="job-detail-columns">
          <JobDetailContent :job="job" :salary="salary" />

          <aside class="min-w-0 space-y-4" :aria-label="t('jobs.detail.overview')" data-test="job-detail-sidebar">
            <section v-if="job.location || job.type || salary || postedAt" class="job-detail-panel" aria-labelledby="job-overview">
              <UiHeading as="h2" id="job-overview">{{ t('jobs.detail.overview') }}</UiHeading>
              <dl class="job-detail-facts">
                <div v-if="job.location"><dt>{{ t('geography.location') }}</dt><dd>{{ job.location }}</dd></div>
                <div v-if="job.type"><dt>{{ t('jobs.ui.job-type') }}</dt><dd>{{ job.type }}</dd></div>
                <div v-if="salary"><dt>{{ t('jobForm.ui.salary') }}</dt><dd data-test="job-salary">{{ salary }}</dd></div>
                <div v-if="postedAt"><dt>{{ t('jobs.ui.posted') }}</dt><dd><time :datetime="postedAt">{{ relativeJobDate(postedAt, language.current) }}</time></dd></div>
              </dl>
              <div v-if="showApplyShortcut" class="job-detail-desktop-apply">
                <UiButton @click="goToApplication">{{ t(application ? 'jobs.card.viewApplication' : 'jobs.ui.apply') }}</UiButton>
              </div>
            </section>

            <section id="apply" tabindex="-1" class="job-detail-panel job-detail-apply" aria-labelledby="job-apply-heading" data-test="apply-panel">
              <UiHeading as="h2" id="job-apply-heading">{{ t('jobs.ui.apply') }}</UiHeading>

            <div v-if="ownsJob" class="mt-4 space-y-3 text-sm" data-test="owner-links">
              <p class="text-secondary">{{ uiText('jobs.ui.you-posted-this-job') }}</p>
              <router-link :to="{ name: 'candidate-match', params: { id: job.id } }" class="block font-semibold text-primary hover:text-primary">{{ uiText('jobs.ui.view-matching-candidates') }} <UiIcon name="forward" /></router-link>
              <router-link :to="{ name: 'employer-dashboard' }" class="block font-semibold text-primary hover:text-primary">{{ uiText('jobs.ui.view-applications') }} <UiIcon name="forward" /></router-link>
            </div>

            <p v-else-if="isClosed && !application" class="mt-4 text-sm text-secondary" data-test="closed">{{ uiText('jobs.detail.applicationsClosed') }}</p>

            <a v-else-if="externalApplication && !application" :href="externalApplication" class="mt-4 inline-flex min-h-11 items-center rounded-md bg-primary px-4 font-semibold text-on-primary hover:bg-action-hover" rel="noopener noreferrer" target="_blank">
              {{ uiText('jobs.detail.applyExternally') }}
            </a>

            <div v-else-if="!authStore.isAuthenticated" class="mt-4 text-sm text-secondary" data-test="guest">
              <p>
                <router-link :to="{ name: 'login', query: redirectQuery }" class="font-semibold text-primary hover:text-primary">{{ uiText('jobs.ui.log-in-to-apply') }}</router-link>
                {{ uiText('jobs.ui.for-this-job') }}
              </p>
              <p class="mt-2">
                {{ uiText('jobs.ui.new-here') }}
                <router-link :to="{ name: 'register', query: redirectQuery }" class="font-semibold text-primary hover:text-primary">{{ uiText('auth.createAnAccount') }}</router-link>
              </p>
            </div>

            <template v-else-if="authStore.isSeeker">
              <div v-if="applicationLookupFailed && !application && !duplicate" class="mt-4" data-test="application-lookup-error">
                <StateBlock state="error" :message="t('candidate.applications.loadError')" :action-label="t('common.retry')" @action="retryApplicationLookup" />
              </div>
              <div v-if="application" ref="applicationResult" tabindex="-1" class="mt-4 rounded-md bg-success-surface border border-success-line p-4 text-sm" data-test="applied">
                <p role="status" class="font-medium text-success">{{ successMessage || uiText('jobs.application.submitted') }}</p>
                <p class="mt-2 text-success">{{ uiText('jobs.ui.status-2') }} <UiStatusBadge :status="application.status || 'pending'" :label="statusLabel(application.status || 'pending')" /></p>
                <router-link :to="{ name: 'candidate.applications' }" class="mt-2 inline-block font-semibold text-success underline">{{ uiText('jobs.ui.see-all-my-applications') }}</router-link>
              </div>

              <div v-else-if="duplicate" ref="applicationResult" tabindex="-1" class="mt-4 rounded-md bg-warning-surface border border-warning-line p-4 text-sm text-warning" data-test="already-applied">
                <p>{{ duplicate }}</p>
                <router-link :to="{ name: 'candidate.applications' }" class="mt-2 inline-block font-semibold underline">{{ uiText('jobs.ui.see-all-my-applications') }}</router-link>
              </div>

              <UiButton v-else class="mt-4" :loading="checkingApplication" :loading-label="t('common.ui.loading-applications')" data-test="open-application" @click="showApplicationDialog">
                {{ t('jobs.application.dialogTitle') }}
              </UiButton>
              <JobApplicationDialog v-if="dialogCreated && !application && !duplicate" :key="job.id" v-model:open="applicationOpen" :job="job"
                @submitted="submitted" @duplicate="markDuplicate" />
            </template>

            <p v-else class="mt-4 text-sm text-secondary" data-test="employer-note">{{ uiText('jobs.application.employerForbidden') }}</p>
            </section>

            <section v-if="job.company?.name" class="job-detail-panel" aria-labelledby="job-company" data-test="company">
              <UiHeading as="h2" id="job-company">{{ t('jobs.ui.about-value1', undefined, { value1: job.company.name }) }}</UiHeading>
              <a v-if="companyWebsite" :href="companyWebsite" target="_blank" rel="noopener noreferrer"
                  class="wrap-anywhere text-caption font-medium text-primary hover:underline">{{ job.company.website }}</a>
              <RichTextContent v-if="richTextPlain(job.company.description_document ?? job.company.description).trim()"
                  :value="job.company.description_document ?? job.company.description" class="text-secondary" />
            </section>

            <div v-if="isPublic" id="report" class="job-detail-report">
              <ReportContent v-if="authStore.isAuthenticated" target-type="job" :target-id="job.id" :label="t('jobs.detail.report')" />
              <UiButton v-else variant="secondary" :to="{ name: 'login', query: { redirect: route.path + '#report' } }">
                {{ t('jobs.detail.report') }}
              </UiButton>
            </div>
          </aside>
        </div>

        <section v-if="similar.length || similarError" aria-labelledby="job-similar" class="space-y-3">
          <UiHeading as="h2" id="job-similar">{{ t('jobs.detail.similar') }}</UiHeading>
          <StateBlock v-if="similarError" state="error" :message="similarError" :action-label="t('jobs.search.retry')" @action="similarRetry++" />
          <JobList v-else :jobs="similar" :columns="2" />
        </section>

        <div v-if="showApplyShortcut && !applyInView" class="job-detail-mobile-action" data-test="job-mobile-apply">
          <UiButton class="w-full" @click="goToApplication">{{ t(application ? 'jobs.card.viewApplication' : 'jobs.ui.apply') }}</UiButton>
        </div>
      </div>
    </div>
  </div>
</template>
