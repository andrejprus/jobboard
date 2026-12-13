<script setup>
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import UiLink from '@/components/ui/UiLink.vue';
import { ApplicationMethod, JobStatus } from '@/generated/enums';
import { computed, defineAsyncComponent, nextTick, onScopeDispose, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { richTextPlain } from '@/components/forms/richTextContent';
import { useJobDetailSections } from '@/modules/jobs/composables/useJobDetailSections';
import { useJobResults } from '@/modules/jobs/composables/useJobResults';
import { relativeJobDate } from '@/modules/jobs/utils/jobDate';
import { formatApplicationDeadline } from '@/modules/jobs/utils/jobDates';
import { formatDate } from '@/localization/format';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiBreadcrumbs from '@/components/navigation/UiBreadcrumbs.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import JobDetailActions from '../components/JobDetailActions.vue';
import JobDetailContent from '@/components/jobs/JobDetailContent.vue';
import { publicJobs } from '../api/publicJobs';
import { formatJobSalary, jobPlace, jobWorkLabels, publicHttpUrl } from '../utils/jobPresentation';
import { discoveryLink } from '../utils/discoveryRoutes';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { statusLabel } from '@/localization/statusLabel';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import JobHeader from '@/components/jobs/JobHeader.vue';
import JobSalary from '@/components/jobs/JobSalary.vue';
import UiDescriptionList from '@/components/data-display/UiDescriptionList.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';

const JobApplicationDialog = defineAsyncComponent(() => import('@/components/applications/JobApplicationDialog.vue'));
const JobList = defineAsyncComponent(() => import('@/components/jobs/JobList.vue'));
const MediaGallery = defineAsyncComponent(() => import('@/components/data-display/MediaGallery.vue'));
const ReportContent = defineAsyncComponent(() => import('@/components/feedback/ReportContent.vue'));

const route = useRoute();
const router = useRouter();
const jobResults = useJobResults();
const authStore = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const { order: sectionOrder, loading: sectionsLoading } = useJobDetailSections(() => typeof route.params.slug === 'string' ? route.params.slug : undefined);

const job = computed(() => jobResults.job);
const postedAt = computed(() => job.value?.posted_at ?? job.value?.created_at);
const place = computed(() => job.value ? jobPlace(job.value, language.current) : '');
const work = computed(() => jobWorkLabels(job.value?.type, job.value?.form?.work_format, t).filter((label) => label !== place.value));
const notFound = computed(() => jobResults.errorStatus === 404);
const isPublic = computed(() => job.value?.is_public !== false);
const loadingDetails = computed(() => jobResults.loading || (Boolean(job.value) && isPublic.value && sectionsLoading.value));
const applicationOptions = computed(() => job.value?.form?.application ?? {});
const externalMethod = computed(() => applicationOptions.value.method === ApplicationMethod.External);
const externalApplication = computed(() => externalMethod.value ? publicHttpUrl(applicationOptions.value.external_url) : null);
const acceptsApplications = computed(() => (job.value?.accepts_applications ?? job.value?.status === JobStatus.Active)
    && (!externalMethod.value || Boolean(externalApplication.value)));
const isClosed = computed(() => !acceptsApplications.value);
const allowFavorite = computed(() => isPublic.value && job.value?.status === JobStatus.Active);
const salary = computed(() => formatJobSalary(job.value?.form?.salary, job.value?.salary_range, job.value?.currency, language.current, t));
const deadline = computed(() => formatApplicationDeadline(job.value?.form?.conditions?.application_deadline, language.current));
const facts = computed(() => [
    { key: 'category', label: t('common.ui.category'), value: job.value?.category },
    { key: 'subcategory', label: t('common.ui.subcategory'), value: job.value?.subcategory?.name },
    { key: 'profession', label: t('candidate.search.profession'), value: job.value?.profession?.name },
    { key: 'specialization', label: t('jobForm.taxonomy.specialization'), value: job.value?.specialization?.name },
    { key: 'deadline', label: t('jobForm.ui.application-deadline'), value: deadline.value },
    { key: 'posted', label: t('jobs.ui.posted'), value: postedAt.value ? relativeJobDate(postedAt.value, language.current) : '' },
].filter(({ value }) => value));
const breadcrumbLocale = computed(() => typeof route.query.lang === 'string' ? language.current : undefined);
const breadcrumbs = computed(() => [
    { id: 'home', icon: 'home', label: t('navigation.public.home'), to: { name: 'home', query: { lang: breadcrumbLocale.value } } },
    ...(job.value?.taxonomy ? job.value.taxonomy.map((node) => ({
        id: node.kind + '-' + node.id, label: node.name, to: discoveryLink('categories', breadcrumbLocale.value, node),
    })) : job.value?.category && job.value?.category_id ? [{
        id: 'category', label: job.value.category, to: { name: 'jobs', query: { category_id: job.value.category_id, lang: breadcrumbLocale.value } },
    }] : []),
    ...(job.value ? [{ id: 'detail', label: job.value.title }] : []),
]);
const ownsJob = computed(() => authStore.isEmployer && authStore.user.company?.id === job.value?.company?.id);
const action = computed(() => ['apply', 'report'].includes(route.query.action) ? route.query.action : undefined);
const actionRedirect = (action) => ({
    redirect: router.resolve({ path: route.path, query: { ...route.query, action } }).href,
});
const redirectQuery = computed(() => actionRedirect('apply'));
const mayReport = computed(() => isPublic.value && (!authStore.isAuthenticated || authStore.isSeeker || authStore.isEmployer));
const companyWebsite = computed(() => {
    const site = job.value?.company?.website?.trim();
    return site ? publicHttpUrl(/^[a-z][a-z0-9+.-]*:\/\//i.test(site) ? site : `https://${site}`) : null;
});
const companyDescription = computed(() => {
    const company = job.value?.company;
    return richTextPlain(company?.description_document).trim() ? company.description_document : company?.description;
});
const companySectionTitle = computed(() => job.value?.company?.name && (companyWebsite.value || richTextPlain(companyDescription.value).trim())
    ? t('jobs.ui.about-value1', undefined, { value1: job.value.company.name }) : undefined);

const similar = ref([]);
const similarError = ref('');
const similarRetry = ref(0);
const similarPending = ref(false);
const similarAnchor = ref(null);
const similarReady = ref(false);
const recommendationPreload = '320px';
watch(similarAnchor, (anchor, _, onCleanup) => {
    similarReady.value = false;
    if (!anchor) return;
    if (typeof IntersectionObserver !== 'function') {
        similarReady.value = true;
        return;
    }

    const observer = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return;
        similarReady.value = true;
        observer.disconnect();
    }, { rootMargin: recommendationPreload });
    observer.observe(anchor);
    onCleanup(() => observer.disconnect());
}, { flush: 'post' });
watch([job, () => language.current, similarRetry, similarReady], async ([loaded, , refresh, ready], _, onCleanup) => {
    similar.value = [];
    similarError.value = '';
    similarPending.value = false;
    if (!loaded || !isPublic.value || !ready) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    similarPending.value = true;
    try {
        const { data } = await publicJobs.similar(loaded.slug, { signal: controller.signal, fresh: refresh > 0 });
        if (!controller.signal.aborted) similar.value = data.data;
    } catch {
        if (!controller.signal.aborted) similarError.value = t('jobs.detail.similarFailure');
    } finally {
        if (!controller.signal.aborted) similarPending.value = false;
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
const applyPanel = ref(null);
const reportPanel = ref(null);
const mobileAction = ref(null);
const sidebar = ref(null);
const sidebarFits = ref(false);
const sidebarClearance = 64;
watch(sidebar, (element, _, onCleanup) => {
    sidebarFits.value = false;
    if (!element || typeof ResizeObserver !== 'function') return;
    const measure = () => { sidebarFits.value = element.offsetHeight + sidebarClearance <= window.innerHeight; };
    const observer = new ResizeObserver(measure);
    observer.observe(element);
    window.addEventListener('resize', measure, { passive: true });
    measure();
    onCleanup(() => {
        observer.disconnect();
        window.removeEventListener('resize', measure);
    });
}, { flush: 'post' });
const canOpenApplication = computed(() => authStore.isSeeker && acceptsApplications.value && !externalMethod.value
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
        const { loadApplicationForJob } = await import('@/modules/jobs/api/candidateJobs');
        if (signal.aborted) return;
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
    const requestedLocale = language.current;
    const loaded = await jobResults.fetchJob(slug, { signal });
    if (loaded && requestedLocale !== language.current && !signal.aborted) await jobResults.refreshLabels(slug, signal);
    if (signal.aborted) return;
    if (loaded && authStore.isSeeker) await loadMyApplication(loaded.id, signal);
    if (!signal.aborted) checkingApplication.value = false;
};

watch([() => route.params.slug, () => authStore.user?.id, () => authStore.isSeeker], ([slug]) => {
    if (slug) loadJob(slug);
    else lookup?.abort();
}, { immediate: true });
watch(() => language.current, (_, __, onCleanup) => {
    if (!job.value || !route.params.slug) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    void jobResults.refreshLabels(route.params.slug, controller.signal);
});
onScopeDispose(() => lookup?.abort());

function focusTarget(action) {
    const report = action === 'report';
    const panel = report ? reportPanel.value : applyPanel.value;
    if (!panel) return;
    let target = panel;
    if (report) {
        const form = panel.querySelector('details');
        if (form) form.open = true;
        target = panel.querySelector('summary, a[href]') ?? panel;
    } else if (applicationLookupFailed.value) {
        target = panel.querySelector('[data-test="application-lookup-error"] button') ?? panel;
    }
    target.focus({ preventScroll: true });
    panel.scrollIntoView?.({ block: 'start' });
    if (!report && !applicationLookupFailed.value) showApplicationDialog();
}

watch([job, action, checkingApplication, loadingDetails], async ([loaded, requested, checking, loading]) => {
    if (!loaded || !requested || loading || (requested === 'apply' && checking)) return;
    await nextTick();
    if (job.value?.id === loaded.id && action.value === requested) focusTarget(requested);
}, { flush: 'post' });

const applyInView = ref(false);
const dockHeight = ref(0);
const visibleApplicationFraction = 0.6;
const showApplyShortcut = computed(() => Boolean(job.value && !ownsJob.value && (application.value || (acceptsApplications.value
    && (externalApplication.value || authStore.isSeeker || !authStore.isAuthenticated)))));
const applyLabel = computed(() => t(application.value ? 'jobs.card.viewApplication' : 'jobs.ui.apply'));
watch(mobileAction, (dock, _, onCleanup) => {
    if (!dock) return;
    const measure = () => {
        const height = Math.ceil(dock.getBoundingClientRect().height);
        if (height > 0) dockHeight.value = height;
    };
    measure();
    if (typeof ResizeObserver !== 'function') return;
    const observer = new ResizeObserver(measure);
    observer.observe(dock);
    onCleanup(() => observer.disconnect());
}, { flush: 'post' });

watch([applyPanel, dockHeight], ([panel, height], _, onCleanup) => {
    if (!panel) applyInView.value = false;
    if (!panel || typeof IntersectionObserver !== 'function') return;
    const observer = new IntersectionObserver(([entry]) => { applyInView.value = entry.intersectionRatio >= visibleApplicationFraction; }, {
        rootMargin: `0px 0px -${height}px 0px`,
        threshold: visibleApplicationFraction,
    });
    observer.observe(panel);
    onCleanup(() => observer.disconnect());
}, { flush: 'post' });

function goToApplication() {
    if (checkingApplication.value) {
        void router.push({ query: { ...route.query, action: 'apply' } });
        return;
    }
    focusTarget('apply');
}
</script>

<template>
  <div class="bg-canvas min-h-screen py-8">
    <div>
      <UiBreadcrumbs v-if="job" :items="breadcrumbs" :label="t('jobs.detail.breadcrumbs')" />

      <div v-if="loadingDetails" class="mt-6" data-test="loading">
        <StateBlock state="loading" layout="detail" :title="t('jobs.ui.loading-job')" />
      </div>

      <div v-else-if="notFound" class="mt-6 bg-surface rounded-lg shadow-sm border border-subtle p-8 text-center" data-state="not-found" data-test="not-found">
        <UiHeading as="h1" class="text-page-title text-strong">{{ t('jobs.ui.job-not-found') }}</UiHeading>
        <p class="mt-2 text-muted">{{ t('jobs.detail.missingHint') }}</p>
        <UiButton icon="jobs" :to="{ name: 'jobs' }" class="mt-4">{{ t('jobs.ui.browse-all-jobs') }}</UiButton>
      </div>

      <div v-else-if="jobResults.error" class="mt-6" data-test="error">
        <StateBlock :state="jobResults.errorState" :message="jobResults.error"
          :action-label="jobResults.errorState === 'forbidden' ? '' : t('common.retry')" @action="loadJob(route.params.slug)" />
      </div>

      <div v-else-if="job" class="job-detail-page mt-5 space-y-5">
        <JobHeader :title="job.title" :company="job.company" :place="place" :country="job.form?.location?.country ?? job.country" :labels="work">
          <template v-if="showApplyShortcut" #primary>
            <div class="job-detail-desktop-apply"><UiButton icon="forward" @click="goToApplication">{{ applyLabel }}</UiButton></div>
          </template>
          <template v-if="isClosed" #status><UiBadge variant="danger">{{ t('common.ui.closed') }}</UiBadge></template>
          <JobDetailActions v-if="isPublic" :job="job" :allow-favorite="allowFavorite" :mobile-target="mobileAction" />
        </JobHeader>

        <div class="job-detail-columns">
          <aside ref="sidebar" class="job-detail-sidebar min-w-0 space-y-4" :class="{ 'job-detail-sidebar-sticky': sidebarFits }"
              :aria-label="t('jobs.detail.overview')" data-test="job-detail-sidebar">
            <section v-if="facts.length || salary" class="job-detail-panel" aria-labelledby="job-overview">
              <div v-if="salary" class="space-y-1 border-b border-subtle pb-3 tabular-nums">
                <UiHeading as="h2" size="sm" id="job-compensation">{{ t('jobs.detail.compensation') }}</UiHeading>
                <JobSalary :source="job.form?.salary" :legacy="job.salary_range" :currency="job.currency" />
              </div>
              <UiHeading as="h2" size="sm" id="job-overview">{{ t('jobs.detail.overview') }}</UiHeading>
              <UiDescriptionList :items="facts">
                <template #value="{ item }">
                  <time v-if="item.key === 'posted'" :datetime="postedAt" :title="formatDate(postedAt, { dateStyle: 'medium' }, language.current)">{{ item.value }}</time>
                  <span v-else>{{ item.value }}</span>
                </template>
              </UiDescriptionList>
            </section>

            <section id="apply" ref="applyPanel" tabindex="-1" class="job-detail-panel job-detail-apply border-info-line" aria-labelledby="job-apply-heading" data-test="apply-panel">
              <UiHeading as="h2" id="job-apply-heading">{{ t('jobs.ui.apply') }}</UiHeading>

              <div v-if="ownsJob" class="mt-4 space-y-3 text-sm" data-test="owner-links">
                <p class="text-secondary">{{ t('jobs.ui.you-posted-this-job') }}</p>
                <div class="flex flex-wrap gap-2">
                  <UiButton icon="candidate-search" variant="secondary" :to="{ name: 'candidate-match', params: { id: job.id } }">{{ t('jobs.ui.view-matching-candidates') }}</UiButton>
                  <UiButton icon="resume" variant="secondary" :to="{ name: 'employer.candidates', query: { company_id: job.company.id, job_id: job.id } }">{{ t('jobs.ui.view-applications') }}</UiButton>
                </div>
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
                  <StateBlock state="error" :message="t('candidate.applications.loadError')" :action-label="t('common.retry')" @action="retryApplicationLookup" />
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

                <UiButton icon="send" v-else class="mt-4" :loading="checkingApplication" :loading-label="t('common.ui.loading-applications')" data-test="open-application" @click="showApplicationDialog">
                  {{ t('jobs.application.dialogTitle') }}
                </UiButton>
                <JobApplicationDialog v-if="dialogCreated && !application && !duplicate" :key="job.id" v-model:open="applicationOpen" :job="job"
                  @submitted="submitted" @duplicate="markDuplicate" />
              </template>

              <p v-else class="mt-4 text-sm text-secondary" data-test="employer-note">{{ t('jobs.application.employerForbidden') }}</p>
            </section>

          </aside>

          <div class="job-detail-body min-w-0 space-y-4">
            <JobDetailContent :job="job" :section-order="isPublic ? sectionOrder : undefined" :company-section-title="companySectionTitle" show-section-navigation>
              <template #company>
                <section class="job-detail-section" aria-labelledby="job-company" data-test="company">
                  <UiHeading as="h2" id="job-company" tabindex="-1">{{ companySectionTitle }}</UiHeading>
                  <UiLink purpose="text" v-if="companyWebsite" :href="companyWebsite" target="_blank" rel="noopener noreferrer"
                      class="wrap-anywhere text-caption font-medium text-primary hover:underline">{{ job.company.website }}</UiLink>
                  <RichTextContent v-if="richTextPlain(companyDescription).trim()" :value="companyDescription" class="text-secondary" />
                  <UiButton icon="companies" v-if="job.company.slug" variant="secondary" class="justify-self-start"
                      :to="{ name: 'company-details', params: { slug: job.company.slug } }">{{ t('company.directory.profile') }}</UiButton>
                </section>
              </template>
            </JobDetailContent>

            <RecruitmentDocuments v-if="isPublic && !isClosed" subject="job" :owner="job.id" public />
            <div v-if="mayReport" id="report" ref="reportPanel" tabindex="-1" class="job-detail-report">
              <ReportContent v-if="authStore.isAuthenticated" target-type="job" :target-id="job.id" :label="t('jobs.detail.report')" />
              <UiButton icon="flag" v-else variant="secondary" :to="{ name: 'login', query: actionRedirect('report') }">
                {{ t('jobs.detail.report') }}
              </UiButton>
            </div>
          </div>
        </div>

            <MediaGallery v-if="job.cover_image" :images="[job.cover_image]" :title="t('media.workplace')"
                :synthetic="job.cover_image.synthetic" class="mx-auto max-w-3xl" />

        <div v-if="isPublic" :key="job.id" ref="similarAnchor" data-test="job-related-anchor"></div>
        <section v-if="similar.length || similarError || similarPending" aria-labelledby="job-similar" class="space-y-3">
          <UiHeading as="h2" id="job-similar">{{ t('jobs.detail.similar') }}</UiHeading>
          <StateBlock v-if="similarPending" state="loading" layout="cards" />
          <StateBlock v-else-if="similarError" state="partial" :message="similarError" :action-label="t('jobs.search.retry')" @action="similarRetry++" />
          <JobList v-else :jobs="similar" :columns="2" />
        </section>

        <div v-if="showApplyShortcut && !applyInView" ref="mobileAction" class="job-detail-mobile-action" data-test="job-mobile-apply">
          <UiButton icon="forward" class="flex-1" data-test="job-mobile-application" @click="goToApplication">{{ applyLabel }}</UiButton>
        </div>
      </div>
    </div>
  </div>
</template>
