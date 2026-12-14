<script setup>
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import JobApplicationPanel from '../components/JobApplicationPanel.vue';
import JobDetailLayout from '../components/JobDetailLayout.vue';
import JobOverview from '../components/JobOverview.vue';
import JobRecommendations from '../components/JobRecommendations.vue';
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import UiLink from '@/components/ui/UiLink.vue';
import { ApplicationMethod, JobStatus } from '@/generated/enums';
import { computed, defineAsyncComponent, nextTick, onScopeDispose, ref, useTemplateRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { richTextPlain } from '@/components/forms/richTextContent';
import { useJobDetailSections } from '@/modules/jobs/composables/useJobDetailSections';
import { useJobResults } from '@/modules/jobs/composables/useJobResults';
import { relativeJobDate } from '@/modules/jobs/utils/jobDate';
import { formatApplicationDeadline } from '@/modules/jobs/utils/jobDates';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useBreadcrumbs } from '@/components/navigation/pageBreadcrumbs';
import UiHeading from '@/components/ui/UiHeading.vue';
import JobDetailActions from '../components/JobDetailActions.vue';
import JobDetailContent from '@/components/jobs/JobDetailContent.vue';
import { publicJobs } from '../api/publicJobs';
import { formatJobSalary, jobPlace, jobWorkLabels, publicHttpUrl } from '../utils/jobPresentation';
import { discoveryLink } from '../utils/discoveryRoutes';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import JobHeader from '@/components/jobs/JobHeader.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiButton from '@/components/ui/UiButton.vue';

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
useBreadcrumbs(() => ({
    label: t('jobs.detail.breadcrumbs'),
    items: [
        ...(job.value?.taxonomy?.length ? job.value.taxonomy.map(node => ({
            id: node.kind + '-' + node.id, label: node.name,
            icon: node.kind === 'professions' ? 'briefcase' : node.kind === 'subcategories' ? 'lucide:network' : 'category',
            to: discoveryLink('categories', breadcrumbLocale.value, node),
        })) : job.value?.category && job.value?.category_id ? [{
            label: job.value.category, icon: 'category',
            to: { name: 'jobs', query: { category_id: job.value.category_id, lang: breadcrumbLocale.value } },
        }] : []),
        { label: job.value?.title ?? t(notFound.value ? 'jobs.ui.job-not-found' : 'common.ui.vacancy'), icon: notFound.value ? 'error' : 'jobs' },
    ],
}));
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
const similarReady = ref(false);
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
const applicationPanel = useTemplateRef('applicationPanel');
const layout = useTemplateRef('layout');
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
    applicationPanel.value?.focusResult();
}

async function markDuplicate(message) {
    applicationOpen.value = false;
    duplicate.value = message;
    await nextTick();
    applicationPanel.value?.focusResult();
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
    if (layout.value?.focusTarget(action, applicationLookupFailed.value)) showApplicationDialog();
}

watch([job, action, checkingApplication, loadingDetails], async ([loaded, requested, checking, loading]) => {
    if (!loaded || !requested || loading || (requested === 'apply' && checking)) return;
    await nextTick();
    if (job.value?.id === loaded.id && action.value === requested) focusTarget(requested);
}, { flush: 'post' });

const showApplyShortcut = computed(() => Boolean(job.value && !ownsJob.value && (application.value || (acceptsApplications.value
    && (externalApplication.value || authStore.isSeeker || !authStore.isAuthenticated)))));
const applyLabel = computed(() => t(application.value ? 'jobs.card.viewApplication' : 'jobs.ui.apply'));
function goToApplication() {
    if (checkingApplication.value) {
        void router.push({ query: { ...route.query, action: 'apply' } });
        return;
    }
    focusTarget('apply');
}
</script>

<template>
  <UiRegion class="bg-canvas min-h-screen py-8">
    <UiRegion>
      <UiRegion v-if="loadingDetails" class="mt-6" data-test="loading">
        <StateBlock state="loading" layout="detail" :title="t('jobs.ui.loading-job')" />
      </UiRegion>

      <UiRegion v-else-if="notFound" class="mt-6 bg-surface rounded-lg shadow-sm border border-subtle p-8 text-center" data-state="not-found" data-test="not-found">
        <UiHeading as="h1" class="text-page-title text-strong">{{ t('jobs.ui.job-not-found') }}</UiHeading>
        <UiText inherit class="mt-2 text-muted">{{ t('jobs.detail.missingHint') }}</UiText>
        <UiButton icon="jobs" :to="{ name: 'jobs' }" class="mt-4">{{ t('jobs.ui.browse-all-jobs') }}</UiButton>
      </UiRegion>

      <UiRegion v-else-if="jobResults.error" class="mt-6" data-test="error">
        <StateBlock :state="jobResults.errorState" :message="jobResults.error"
          :action-label="jobResults.errorState === 'forbidden' ? '' : t('common.retry')" @action="loadJob(route.params.slug)" />
      </UiRegion>

      <JobDetailLayout v-else-if="job" ref="layout" :show-apply-shortcut="showApplyShortcut" :apply-label="applyLabel" @apply="goToApplication">
        <template #header="{ mobileAction }">
          <JobHeader :title="job.title" :company="job.company" :place="place" :country="job.form?.location?.country ?? job.country" :labels="work">
            <template v-if="showApplyShortcut" #primary>
              <UiRegion class="job-detail-desktop-apply"><UiButton icon="forward" @click="goToApplication">{{ applyLabel }}</UiButton></UiRegion>
            </template>
            <template v-if="isClosed" #status><UiBadge variant="danger">{{ t('common.ui.closed') }}</UiBadge></template>
            <JobDetailActions v-if="isPublic" :job="job" :allow-favorite="allowFavorite" :mobile-target="mobileAction" />
          </JobHeader>
        </template>

        <template #overview>
          <JobOverview :job="job" :facts="facts" :salary="salary" :posted-at="postedAt" />
        </template>
        <template #application>
          <JobApplicationPanel ref="applicationPanel" v-model:open="applicationOpen" :job="job" :owns-job="ownsJob" :is-closed="isClosed"
            :external-application="externalApplication" :redirect-query="redirectQuery" :application="application" :duplicate="duplicate"
            :checking-application="checkingApplication" :application-lookup-failed="applicationLookupFailed" :success-message="successMessage"
            :dialog-created="dialogCreated" @apply="showApplicationDialog" @retry="retryApplicationLookup"
            @submitted="submitted" @duplicate="markDuplicate" />
        </template>

        <JobDetailContent :job="job" :section-order="isPublic ? sectionOrder : undefined" :company-section-title="companySectionTitle" show-section-navigation>
          <template #company>
            <UiRegion as="section" class="job-detail-section" aria-labelledby="job-company" data-test="company">
              <UiHeading as="h2" id="job-company" tabindex="-1">{{ companySectionTitle }}</UiHeading>
              <UiLink purpose="text" v-if="companyWebsite" :href="companyWebsite" target="_blank" rel="noopener noreferrer"
                  class="wrap-anywhere text-caption font-medium text-primary hover:underline">{{ job.company.website }}</UiLink>
              <RichTextContent v-if="richTextPlain(companyDescription).trim()" :value="companyDescription" class="text-secondary" />
              <UiButton icon="companies" v-if="job.company.slug" variant="secondary" class="justify-self-start"
                  :to="{ name: 'company-details', params: { slug: job.company.slug } }">{{ t('company.directory.profile') }}</UiButton>
            </UiRegion>
          </template>
        </JobDetailContent>

        <RecruitmentDocuments v-if="isPublic && !isClosed" subject="job" :owner="job.id" public />

        <template v-if="mayReport" #report>
          <ReportContent v-if="authStore.isAuthenticated" target-type="job" :target-id="job.id" :label="t('jobs.detail.report')" />
          <UiButton icon="flag" v-else variant="secondary" :to="{ name: 'login', query: actionRedirect('report') }">
            {{ t('jobs.detail.report') }}
          </UiButton>
        </template>

        <template #related>
          <MediaGallery v-if="job.cover_image" :images="[job.cover_image]" :title="t('media.workplace')"
              :synthetic="job.cover_image.synthetic" class="mx-auto max-w-3xl" />
          <JobRecommendations v-if="isPublic" v-model:ready="similarReady" :job-id="job.id"
            :similar="similar" :similar-error="similarError" :similar-pending="similarPending" @retry="similarRetry++" />
        </template>
      </JobDetailLayout>
    </UiRegion>
  </UiRegion>
</template>
