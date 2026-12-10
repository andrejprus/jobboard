<script setup>
import { inviteCandidate, listCandidateCardResumes, listInvitationJobs, loadCandidateCard } from '@/modules/candidate-profile/api';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { errorMessage } from '@/localization/apiErrors';
import StateBlock from '@/components/feedback/StateBlock.vue';
import ReportContent from '@/components/feedback/ReportContent.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { useLanguageStore } from '@/stores/language';
import { formatCurrency, formatNumber } from '@/localization/format';
import { searchStatusKeys } from '@/modules/candidate-preferences/schemas/workPreferences';
import { removeCandidateFavorite, saveCandidateFavorite } from '@/modules/recruitment/api/workspace';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';

const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;
const candidate = ref(null);
const jobs = ref([]);
const resumes = ref([]);
const jobId = ref('');
const sending = ref(false);
const error = ref('');
const invitation = ref('');
const inviteError = ref('');
const loading = ref(true);
const savingFavorite = ref(false);
const favoriteError = ref('');
const isEmployer = computed(() => route.meta.cabinet === 'employer');
const params = computed(() => route.query.company_id ? { company_id: route.query.company_id } : {});
const profile = computed(() => candidate.value?.profile ?? {});
const preferences = computed(() => candidate.value?.preferences ?? {});
const searchStatus = computed(() => {
    const status = candidate.value?.job_search_status;
    return Object.hasOwn(searchStatusKeys, status) ? searchStatusKeys[status] : undefined;
});
const salaryRange = computed(() => {
    const { minimum_salary, desired_salary, currency } = preferences.value;
    return [minimum_salary, desired_salary].filter((value) => value != null)
        .map((value) => currency
            ? formatCurrency(value, currency, undefined, language.current)
            : formatNumber(value, undefined, language.current))
        .join(' – ');
});
const groups = { work: 'Work history', education: 'Education', certificate: 'Certifications', language: 'Languages', skill: 'Skill proficiency' };
const sections = computed(() => Object.entries(groups).map(([type, label]) => ({
    type, label, rows: (candidate.value?.history ?? []).filter((entry) => entry.type === type),
})).filter(({ rows }) => rows.length));

watch(() => [route.params.id, route.query.company_id, isEmployer.value], async ([id, , employer], _, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    loading.value = true;
    candidate.value = null;
    resumes.value = [];
    error.value = '';
    invitation.value = '';
    inviteError.value = '';
    favoriteError.value = '';
    jobs.value = [];
    jobId.value = '';
    const endpoint = employer ? '/v1/employer/candidates' : '/v1/public/candidates';
    const options = { params: params.value, signal: controller.signal };
    const [page, sharedDocuments] = await Promise.allSettled([
        loadCandidateCard(endpoint, id, options),
        employer ? listCandidateCardResumes(endpoint, id, options) : Promise.resolve(null),
    ]);
    if (controller.signal.aborted) return;
    if (page.status === 'fulfilled') candidate.value = page.value.data.data;
    else error.value = errorMessage(page.reason, t('candidate.profile.loadError'));
    if (sharedDocuments.status === 'fulfilled') resumes.value = sharedDocuments.value?.data.data ?? [];
    loading.value = false;
}, { immediate: true });

async function toggleFavorite() {
    const profile = candidate.value;
    if (savingFavorite.value || !profile) return;
    savingFavorite.value = true;
    favoriteError.value = '';
    try {
        const change = profile.is_favorite ? removeCandidateFavorite : saveCandidateFavorite;
        await change(profile.id, { params: params.value });
        profile.is_favorite = !profile.is_favorite;
    } catch (failure) {
        if (candidate.value === profile) favoriteError.value = errorMessage(failure, t('errors.actionFailed'));
    } finally {
        savingFavorite.value = false;
    }
}

async function loadJobs(event) {
    if (!event.target.open || jobs.value.length) return;
    try {
        const response = await listInvitationJobs({ params: { ...params.value, status: 'active', per_page: 50 } });
        jobs.value = (response.data.data ?? []).filter((job) => job.lifecycle === 'active' && job.moderation_status === 'approved');
    } catch (failure) {
        inviteError.value = errorMessage(failure, t('candidate.invite.jobsError'));
    }
}

async function invite() {
    sending.value = true;
    inviteError.value = '';
    try {
        await inviteCandidate(candidate.value.id, { job_id: jobId.value }, { params: params.value });
        invitation.value = 'Invitation sent.';
    } catch (failure) {
        inviteError.value = errorMessage(failure, t('candidate.invite.sendError'));
    } finally {
        sending.value = false;
    }
}

function title(entry) {
    if (entry.type === 'skill') return candidate.value.skills.find((skill) => skill.id === entry.skill_id)?.name ?? 'Professional skill';
    return entry.position || entry.institution || entry.name || entry.language;
}

function safeUrl(value) {
    return typeof value === 'string' && /^https?:\/\//i.test(value);
}
</script>

<template>
  <div class="mx-auto max-w-5xl space-y-5 px-4 py-6">
    <RouterLink v-if="isEmployer" :to="{ name: 'employer.candidate-search', query: params }" class="text-sm font-semibold text-info hover:underline">{{ t('candidate.ui.back-to-candidate-search') }}</RouterLink>
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="error && resumes.length === 0" state="error" :title="t('candidate.ui.profile-unavailable')" :message="error" />
    <template v-else-if="candidate">
      <header class="ui-surface p-6">
        <div class="flex flex-wrap items-start gap-4">
          <UiAvatar :src="profile.avatar ?? ''" :name="candidate.name" size="xl" />
          <div class="min-w-0 flex-1">
            <p v-if="profile.headline" class="text-sm font-semibold text-info">{{ profile.headline }}</p>
            <h1 class="mt-1 text-page-title text-strong">{{ candidate.name }}</h1>
          </div>
          <UiButton v-if="isEmployer" variant="secondary" :loading="savingFavorite" :aria-pressed="candidate.is_favorite" @click="toggleFavorite">
            <UiIcon name="favorites" size="button" />
            {{ t('employer.workspace.favoriteCandidate') }}
          </UiButton>
        </div>
        <p v-if="favoriteError" class="mt-2 text-sm text-danger" role="alert">{{ favoriteError }}</p>
        <p class="mt-2 text-sm text-secondary">{{ [profile.city, profile.country, profile.qualification].filter(Boolean).join(' · ') }}</p>
        <RichTextContent v-if="profile.about_document || profile.about" :value="profile.about_document ?? profile.about" class="mt-4 text-secondary" />
        <p v-if="profile.experience_years" class="mt-4 text-sm text-secondary">{{ t('candidate.profile.experienceYears', undefined, { value1: (profile.experience_years) }) }}</p>
        <ul v-if="candidate.skills.length" class="mt-4 flex flex-wrap gap-2" :aria-label="t('common.ui.skills')">
          <li v-for="skill in candidate.skills" :key="skill.id" class="rounded-md bg-surface-muted px-2 py-1 text-sm text-secondary">{{ skill.name }}</li>
        </ul>
      </header>

      <section v-if="profile.achievements_document || profile.achievements" class="ui-surface p-5">
        <h2 class="font-semibold text-strong">{{ t('candidate.profile.achievements') }}</h2>
        <RichTextContent :value="profile.achievements_document ?? profile.achievements" class="mt-3 text-secondary" />
      </section>

      <section v-if="profile.recommendations_document || profile.recommendations" class="ui-surface p-5">
        <h2 class="font-semibold text-strong">{{ t('candidate.profile.recommendations') }}</h2>
        <RichTextContent :value="profile.recommendations_document ?? profile.recommendations" class="mt-3 text-secondary" />
      </section>

      <section v-if="Object.keys(preferences).length || searchStatus" class="ui-surface p-5">
        <h2 class="font-semibold text-strong">{{ t('navigation.candidate.preferences') }}</h2>
        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
          <div v-if="searchStatus"><dt class="text-muted">{{ t('candidate.ui.job-search-status') }}</dt><dd>{{ t(searchStatus) }}</dd></div>
          <div v-if="preferences.work_formats?.length"><dt class="text-muted">{{ t('common.ui.format') }}</dt><dd>{{ preferences.work_formats.join(', ') }}</dd></div>
          <div v-if="preferences.available_from"><dt class="text-muted">{{ t('candidate.ui.available-from') }}</dt><dd>{{ preferences.available_from }}</dd></div>
          <div v-if="preferences.minimum_salary != null || preferences.desired_salary != null">
            <dt class="text-muted">{{ t('candidate.ui.salary-expectations') }}</dt>
            <dd>{{ salaryRange }} {{ preferences.salary_period ? `/ ${preferences.salary_period}` : '' }}</dd>
          </div>
          <div v-if="preferences.desired_positions?.length"><dt class="text-muted">{{ t('candidate.ui.desired-positions') }}</dt><dd>{{ preferences.desired_positions.join(', ') }}</dd></div>
        </dl>
      </section>

      <section v-for="section in sections" :key="section.type" class="ui-surface p-5">
        <h2 class="font-semibold text-strong">{{ section.label }}</h2>
        <ol class="mt-4 space-y-4 border-l border-subtle pl-4">
          <li v-for="entry in section.rows" :key="entry.id" class="text-sm text-secondary">
            <h3 class="font-semibold text-strong">{{ title(entry) }}</h3>
            <p>{{ [entry.company, entry.issuer, entry.specialty, entry.proficiency, entry.city, entry.country].filter(Boolean).join(' · ') }}</p>
            <p v-if="entry.starts_at || entry.ends_at || entry.current || entry.ongoing" class="mt-1 text-muted">{{ [entry.starts_at, entry.current || entry.ongoing ? 'Present' : entry.ends_at].filter(Boolean).join(' – ') }}</p>
            <div v-if="entry.description_document || entry.description" class="mt-2">
              <h4 v-if="entry.type === 'work'" class="font-medium text-strong">{{ t('candidate.profile.description') }}</h4>
              <RichTextContent :value="entry.description_document ?? entry.description" />
            </div>
            <div v-if="entry.duties_document || entry.duties" class="mt-2">
              <h4 class="font-medium text-strong">{{ t('candidate.profile.responsibilities') }}</h4>
              <RichTextContent :value="entry.duties_document ?? entry.duties" />
            </div>
            <div v-if="entry.achievements_document || entry.achievements" class="mt-2">
              <h4 class="font-medium text-strong">{{ t('candidate.profile.achievements') }}</h4>
              <RichTextContent :value="entry.achievements_document ?? entry.achievements" />
            </div>
            <a v-if="safeUrl(entry.verification_url || entry.proof_url)" :href="entry.verification_url || entry.proof_url" class="text-info underline" rel="noopener noreferrer" target="_blank">{{ t('candidate.ui.view-supporting-link') }}</a>
          </li>
        </ol>
      </section>

      <section v-if="candidate.portfolio?.length" class="ui-surface p-5">
        <h2 class="font-semibold text-strong">{{ t('candidate.ui.portfolio') }}</h2>
        <ul class="mt-4 grid gap-4 sm:grid-cols-2">
          <li v-for="item in candidate.portfolio" :key="item.id" class="min-w-0 space-y-2 rounded-lg border border-subtle p-4 text-sm">
            <h3 class="font-semibold text-strong">{{ item.details.title }}</h3>
            <p v-if="item.details.completed_at" class="text-muted">{{ item.details.completed_at }}</p>
            <RichTextContent v-if="item.details.description_document || item.details.description"
              :value="item.details.description_document ?? item.details.description" class="text-secondary" />
            <ul class="space-y-2">
              <li v-if="safeUrl(item.details.project_url)"><a :href="item.details.project_url" target="_blank" rel="noopener noreferrer" class="text-info underline">{{ t('candidate.ui.project-website') }}</a></li>
              <li v-if="safeUrl(item.details.repository_url)"><a :href="item.details.repository_url" target="_blank" rel="noopener noreferrer" class="text-info underline">{{ t('candidate.ui.repository') }}</a></li>
              <li v-for="asset in item.assets" :key="asset.id"><a :href="asset.url" target="_blank" rel="noopener noreferrer" class="break-words text-info underline">{{ asset.name }}</a></li>
            </ul>
          </li>
        </ul>
      </section>

      <section v-if="candidate.email || Object.keys(candidate.contacts ?? {}).length" class="ui-surface p-5">
        <h2 class="font-semibold text-strong">{{ t('candidate.ui.professional-contacts') }}</h2>
        <ul class="mt-3 space-y-2 wrap-anywhere text-sm text-secondary">
          <li v-if="candidate.email">{{ candidate.email }}</li>
          <template v-for="(value, key) in candidate.contacts" :key="key">
            <li v-if="value && typeof value === 'string'">
              <a v-if="safeUrl(value)" :href="value" class="font-medium text-info underline" rel="noopener noreferrer" target="_blank">{{ key }}</a>
              <span v-else>{{ value }}</span>
            </li>
          </template>
        </ul>
      </section>

      <section v-if="candidate.interactions?.length" class="ui-surface p-5">
        <h2 class="font-semibold text-strong">{{ t('candidate.ui.applications-to-your-company') }}</h2>
        <ul class="mt-3 space-y-2 text-sm text-secondary">
          <li v-for="application in candidate.interactions" :key="application.id" class="flex flex-wrap justify-between gap-2">
            <RouterLink :to="{ name: 'employer.jobs.show', params: { id: application.job_id }, query: params }" class="font-medium text-info">{{ application.job_title }}</RouterLink>
            <span>{{ application.status }}</span>
          </li>
        </ul>
      </section>

      <details v-if="isEmployer" class="ui-surface p-5" @toggle="loadJobs">
        <summary class="cursor-pointer font-semibold text-strong">{{ t('candidate.ui.invite-to-apply') }}</summary>
        <form v-if="jobs.length" class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="invite">
          <label class="grid gap-1 text-sm font-medium">
            {{ t('candidate.ui.open-vacancy') }}
            <select v-model="jobId" required class="form-control">
              <option value="" disabled>{{ t('candidate.ui.select-a-vacancy') }}</option>
              <option v-for="job in jobs" :key="job.id" :value="job.id">{{ job.title }}</option>
            </select>
          </label>
          <UiButton :disabled="sending" type="submit">{{ t('common.ui.send-invitation') }}</UiButton>
        </form>
        <p v-else-if="!inviteError" class="mt-3 text-sm text-secondary">{{ t('candidate.invite.availableJobsEmpty') }}</p>
        <p v-if="invitation" role="status" class="mt-2 text-sm text-success">{{ invitation }}</p>
        <p v-if="inviteError" role="alert" class="mt-2 text-sm text-danger">{{ inviteError }}</p>
      </details>

      <ReportContent target-type="candidate" :target-id="candidate.id" :company-id="Number(route.query.company_id) || null" />
    </template>
    <section v-if="resumes.length" class="ui-surface p-5">
      <component :is="candidate ? 'h2' : 'h1'" class="font-semibold text-strong">{{ t('candidate.ui.shared-r-sum-s') }}</component>
      <ul class="mt-3 space-y-3">
        <li v-for="document in resumes" :key="document.id" class="flex flex-wrap items-center justify-between gap-2 text-sm text-secondary">
          <span>{{ t('candidate.ui.value1-version-value2-value3', undefined, { value1: (document.title), value2: (document.version), value3: (document.language) }) }}</span>
          <a :href="document.download_url" class="font-semibold text-info underline">{{ t('candidate.ui.download-r-sum') }}</a>
        </li>
      </ul>
    </section>
  </div>
</template>
