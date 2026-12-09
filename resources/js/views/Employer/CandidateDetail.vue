<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api, { errorMessage } from '@/services/api';
import StateBlock from '@/components/feedback/StateBlock.vue';
import ReportContent from '@/components/ui/ReportContent.vue';
import UiAvatar from '@/components/ui/UiAvatar.vue';

const route = useRoute();
const candidate = ref(null);
const jobs = ref([]);
const resumes = ref([]);
const jobId = ref('');
const sending = ref(false);
const error = ref('');
const invitation = ref('');
const inviteError = ref('');
const loading = ref(true);
const isEmployer = computed(() => route.meta.cabinet === 'employer');
const params = computed(() => route.query.company_id ? { company_id: route.query.company_id } : {});
const profile = computed(() => candidate.value?.profile ?? {});
const preferences = computed(() => candidate.value?.preferences ?? {});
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
    jobs.value = [];
    jobId.value = '';
    const endpoint = employer ? '/v1/employer/candidates' : '/v1/public/candidates';
    const options = { params: params.value, signal: controller.signal };
    const [page, sharedDocuments] = await Promise.allSettled([
        api.get(`${endpoint}/${id}`, options),
        employer ? api.get(`${endpoint}/${id}/resumes`, options) : Promise.resolve(null),
    ]);
    if (controller.signal.aborted) return;
    if (page.status === 'fulfilled') candidate.value = page.value.data.data;
    else error.value = errorMessage(page.reason, 'Could not load the candidate.');
    if (sharedDocuments.status === 'fulfilled') resumes.value = sharedDocuments.value?.data.data ?? [];
    loading.value = false;
}, { immediate: true });

async function loadJobs(event) {
    if (!event.target.open || jobs.value.length) return;
    try {
        const response = await api.get('/v1/employer/jobs', { params: { ...params.value, status: 'active', per_page: 50 } });
        jobs.value = (response.data.data ?? []).filter((job) => job.lifecycle === 'active' && job.moderation_status === 'approved');
    } catch (failure) {
        inviteError.value = errorMessage(failure, 'Could not load open jobs.');
    }
}

async function invite() {
    sending.value = true;
    inviteError.value = '';
    try {
        await api.post(`/v1/employer/candidates/${candidate.value.id}/invite`, { job_id: jobId.value }, { params: params.value });
        invitation.value = 'Invitation sent.';
    } catch (failure) {
        inviteError.value = errorMessage(failure, 'Could not send the invitation.');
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
    <RouterLink v-if="isEmployer" :to="{ name: 'employer.candidate-search', query: params }" class="text-sm font-semibold text-info hover:underline">Back to candidate search</RouterLink>
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="error && resumes.length === 0" state="error" title="Profile unavailable" :message="error" />
    <template v-else-if="candidate">
      <header class="rounded-xl border border-subtle bg-surface p-6">
        <div class="flex items-start gap-4">
          <UiAvatar :src="profile.avatar ?? ''" :name="candidate.name" size="xl" />
          <div class="min-w-0">
            <p v-if="profile.headline" class="text-sm font-semibold text-info">{{ profile.headline }}</p>
            <h1 class="mt-1 text-3xl font-bold text-strong">{{ candidate.name }}</h1>
          </div>
        </div>
        <p class="mt-2 text-sm text-secondary">{{ [profile.city, profile.country, profile.qualification].filter(Boolean).join(' · ') }}</p>
        <p v-if="profile.about" class="mt-4 whitespace-pre-line text-secondary">{{ profile.about }}</p>
        <p v-if="profile.experience_years" class="mt-4 text-sm text-secondary">{{ profile.experience_years }} years of professional experience</p>
        <ul v-if="candidate.skills.length" class="mt-4 flex flex-wrap gap-2" aria-label="Skills">
          <li v-for="skill in candidate.skills" :key="skill.id" class="rounded-md bg-surface-muted px-2 py-1 text-sm text-secondary">{{ skill.name }}</li>
        </ul>
      </header>

      <section v-if="Object.keys(preferences).length" class="rounded-xl border border-subtle bg-surface p-5">
        <h2 class="font-semibold text-strong">Work preferences</h2>
        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
          <div v-if="preferences.work_formats?.length"><dt class="text-muted">Format</dt><dd>{{ preferences.work_formats.join(', ') }}</dd></div>
          <div v-if="preferences.available_from"><dt class="text-muted">Available from</dt><dd>{{ preferences.available_from }}</dd></div>
          <div v-if="preferences.minimum_salary != null || preferences.desired_salary != null">
            <dt class="text-muted">Salary expectations</dt>
            <dd>{{ [preferences.minimum_salary, preferences.desired_salary].filter((value) => value != null).join(' – ') }} {{ preferences.currency }} {{ preferences.salary_period ? `/ ${preferences.salary_period}` : '' }}</dd>
          </div>
          <div v-if="preferences.desired_positions?.length"><dt class="text-muted">Desired positions</dt><dd>{{ preferences.desired_positions.join(', ') }}</dd></div>
        </dl>
      </section>

      <section v-for="section in sections" :key="section.type" class="rounded-xl border border-subtle bg-surface p-5">
        <h2 class="font-semibold text-strong">{{ section.label }}</h2>
        <ol class="mt-4 space-y-4 border-l border-subtle pl-4">
          <li v-for="entry in section.rows" :key="entry.id" class="text-sm text-secondary">
            <h3 class="font-semibold text-strong">{{ title(entry) }}</h3>
            <p>{{ [entry.company, entry.issuer, entry.specialty, entry.proficiency, entry.city, entry.country].filter(Boolean).join(' · ') }}</p>
            <p v-if="entry.starts_at || entry.ends_at || entry.current || entry.ongoing" class="mt-1 text-muted">{{ [entry.starts_at, entry.current || entry.ongoing ? 'Present' : entry.ends_at].filter(Boolean).join(' – ') }}</p>
            <p v-if="entry.duties || entry.description" class="mt-1 whitespace-pre-line">{{ entry.duties || entry.description }}</p>
            <p v-if="entry.achievements" class="mt-1 whitespace-pre-line">{{ entry.achievements }}</p>
            <a v-if="safeUrl(entry.verification_url || entry.proof_url)" :href="entry.verification_url || entry.proof_url" class="text-info underline" rel="noopener noreferrer" target="_blank">View supporting link</a>
          </li>
        </ol>
      </section>

      <section v-if="candidate.portfolio?.length" class="rounded-xl border border-subtle bg-surface p-5">
        <h2 class="font-semibold text-strong">Portfolio</h2>
        <ul class="mt-4 grid gap-4 sm:grid-cols-2">
          <li v-for="item in candidate.portfolio" :key="item.id" class="min-w-0 space-y-2 rounded-lg border border-subtle p-4 text-sm">
            <h3 class="font-semibold text-strong">{{ item.details.title }}</h3>
            <p v-if="item.details.completed_at" class="text-muted">{{ item.details.completed_at }}</p>
            <p v-if="item.details.description" class="whitespace-pre-line text-secondary">{{ item.details.description }}</p>
            <ul class="space-y-2">
              <li v-if="safeUrl(item.details.project_url)"><a :href="item.details.project_url" target="_blank" rel="noopener noreferrer" class="text-info underline">Project website</a></li>
              <li v-if="safeUrl(item.details.repository_url)"><a :href="item.details.repository_url" target="_blank" rel="noopener noreferrer" class="text-info underline">Repository</a></li>
              <li v-for="asset in item.assets" :key="asset.id"><a :href="asset.url" target="_blank" rel="noopener noreferrer" class="break-words text-info underline">{{ asset.name }}</a></li>
            </ul>
          </li>
        </ul>
      </section>

      <section v-if="candidate.email || Object.keys(candidate.contacts ?? {}).length" class="rounded-xl border border-subtle bg-surface p-5">
        <h2 class="font-semibold text-strong">Professional contacts</h2>
        <ul class="mt-3 space-y-2 text-sm text-secondary">
          <li v-if="candidate.email">{{ candidate.email }}</li>
          <template v-for="(value, key) in candidate.contacts" :key="key">
            <li v-if="value && typeof value === 'string'">
              <a v-if="safeUrl(value)" :href="value" class="font-medium text-info underline" rel="noopener noreferrer" target="_blank">{{ key }}</a>
              <span v-else>{{ value }}</span>
            </li>
          </template>
        </ul>
      </section>

      <section v-if="candidate.interactions?.length" class="rounded-xl border border-subtle bg-surface p-5">
        <h2 class="font-semibold text-strong">Applications to your company</h2>
        <ul class="mt-3 space-y-2 text-sm text-secondary">
          <li v-for="application in candidate.interactions" :key="application.id" class="flex flex-wrap justify-between gap-2">
            <RouterLink :to="{ name: 'employer.jobs.show', params: { id: application.job_id }, query: params }" class="font-medium text-info">{{ application.job_title }}</RouterLink>
            <span>{{ application.status }}</span>
          </li>
        </ul>
      </section>

      <details v-if="isEmployer" class="rounded-xl border border-subtle bg-surface p-5" @toggle="loadJobs">
        <summary class="cursor-pointer font-semibold text-strong">Invite to apply</summary>
        <form v-if="jobs.length" class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="invite">
          <label class="grid gap-1 text-sm font-medium">
            Open vacancy
            <select v-model="jobId" required class="rounded-md border-control text-sm">
              <option value="" disabled>Select a vacancy</option>
              <option v-for="job in jobs" :key="job.id" :value="job.id">{{ job.title }}</option>
            </select>
          </label>
          <button :disabled="sending" class="rounded-md bg-action-hover px-3 py-2 text-sm font-semibold text-on-primary disabled:opacity-50">Send invitation</button>
        </form>
        <p v-else-if="!inviteError" class="mt-3 text-sm text-secondary">No open vacancies available to you.</p>
        <p v-if="invitation" role="status" class="mt-2 text-sm text-success">{{ invitation }}</p>
        <p v-if="inviteError" role="alert" class="mt-2 text-sm text-danger">{{ inviteError }}</p>
      </details>

      <ReportContent target-type="candidate" :target-id="candidate.id" :company-id="Number(route.query.company_id) || null" />
    </template>
    <section v-if="resumes.length" class="rounded-xl border border-subtle bg-surface p-5">
      <component :is="candidate ? 'h2' : 'h1'" class="font-semibold text-strong">Shared résumés</component>
      <ul class="mt-3 space-y-3">
        <li v-for="document in resumes" :key="document.id" class="flex flex-wrap items-center justify-between gap-2 text-sm text-secondary">
          <span>{{ document.title }} · Version {{ document.version }} · {{ document.language }}</span>
          <a :href="document.download_url" class="font-semibold text-info underline">Download résumé</a>
        </li>
      </ul>
    </section>
  </div>
</template>
