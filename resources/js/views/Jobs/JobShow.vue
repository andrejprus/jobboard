<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useJobStore } from '@/stores/job';
import { useAuthStore } from '@/stores/auth';
import api, { errorMessage } from '@/services/api';
import StatusBadge from '@/components/StatusBadge.vue';
import ReportContent from '@/components/ui/ReportContent.vue';

const route = useRoute();
const jobStore = useJobStore();
const authStore = useAuthStore();

const job = computed(() => jobStore.job);
const notFound = computed(() => jobStore.errorStatus === 404);
const isClosed = computed(() => job.value?.status === 'closed');
const ownsJob = computed(() => authStore.isEmployer && authStore.user.company?.id === job.value?.company?.id);
const redirectQuery = computed(() => ({ redirect: route.fullPath }));
// Only http(s) links: a bare "acme.com" gets https://, a "javascript:" value can never run.
const companyWebsite = computed(() => {
    const url = job.value?.company?.website;
    if (!url) return null;
    return /^https?:\/\//i.test(url) ? url : `https://${url}`;
});

// Apply form (seekers only)
const resume = ref(null);
const selectedVersion = ref('');
const savedResumes = ref([]);
const coverLetter = ref('');
const screeningAnswers = ref({});
const submitting = ref(false);
const fieldErrors = ref({});
const applyError = ref('');
const alreadyApplied = ref(false);
const application = ref(null);
const successMessage = ref('');

const resetApplyState = () => {
    resume.value = null;
    selectedVersion.value = '';
    savedResumes.value = [];
    coverLetter.value = '';
    screeningAnswers.value = {};
    fieldErrors.value = {};
    applyError.value = '';
    alreadyApplied.value = false;
    application.value = null;
    successMessage.value = '';
};

// A seeker who already applied sees their application instead of the form.
const loadMyApplication = async (jobId) => {
    try {
        const response = await api.get('/seeker/applications');
        application.value = response.data.find((a) => a.job_id === jobId) ?? null;
    } catch (e) {
        // not fatal: the server still refuses a second application
        console.error('Failed to load your applications', e);
    }
};

const loadJob = async (slug) => {
    resetApplyState();
    const loaded = await jobStore.fetchJob(slug);
    if (loaded && authStore.isSeeker) {
        await loadMyApplication(loaded.id);
        if (!application.value && loaded.status !== 'closed' && loaded.moderation_status !== 'hidden') {
            try {
                const response = await api.get('/v1/candidate/resumes');
                savedResumes.value = Array.isArray(response.data.data) ? response.data.data : [];
            } catch {
                savedResumes.value = [];
            }
        }
    }
};

watch(() => route.params.slug, (slug) => {
    if (slug) loadJob(slug);
}, { immediate: true });

const onResumeChange = (event) => {
    resume.value = event.target.files?.[0] ?? null;
};

const submitApplication = async () => {
    fieldErrors.value = {};
    applyError.value = '';
    if (!resume.value && !selectedVersion.value) {
        fieldErrors.value = { resume: ['Please choose your resume (PDF, DOC or DOCX).'] };
        return;
    }

    const data = new FormData();
    if (selectedVersion.value) data.append('resume_version_id', selectedVersion.value);
    else data.append('resume', resume.value);
    if (coverLetter.value.trim()) data.append('cover_letter', coverLetter.value.trim());
    if (job.value.screening_key) data.append('screening_key', job.value.screening_key);
    for (const [index, answer] of Object.entries(screeningAnswers.value)) {
        if (answer.trim()) data.append(`screening_answers[${index}]`, answer.trim());
    }

    submitting.value = true;
    try {
        const response = await api.post(`/jobs/${job.value.id}/apply`, data);
        application.value = response.data.application;
        successMessage.value = response.data.message || 'Application submitted successfully!';
    } catch (e) {
        const status = e.response?.status;
        if (status === 409) {
            alreadyApplied.value = true;
            applyError.value = errorMessage(e, 'You have already applied for this job.');
        } else if (status === 422) {
            fieldErrors.value = e.response.data?.errors ?? {};
            // the closed-job refusal comes without field errors
            if (!Object.keys(fieldErrors.value).length) {
                applyError.value = errorMessage(e, 'This job is not accepting applications.');
            }
        } else {
            applyError.value = errorMessage(e, 'Could not submit your application. Please try again.');
        }
    } finally {
        submitting.value = false;
    }
};
</script>

<template>
  <div class="bg-gray-50 min-h-screen py-8">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
      <router-link :to="{ name: 'jobs' }" class="text-sm font-medium text-primary-600 hover:text-primary-700">&larr; Back to jobs</router-link>

      <div v-if="jobStore.loading" class="text-center py-12" data-test="loading">
        <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-primary-600 mx-auto"></div>
        <p class="mt-4 text-gray-500">Loading job...</p>
      </div>

      <div v-else-if="notFound" class="mt-6 bg-white rounded-lg shadow-sm border border-slate-100 p-8 text-center" data-test="not-found">
        <h1 class="text-2xl font-bold text-gray-900">Job not found</h1>
        <p class="mt-2 text-gray-500">This job may have been removed or the link is wrong.</p>
        <router-link :to="{ name: 'jobs' }" class="mt-4 inline-block text-sm font-semibold text-primary-600 hover:text-primary-500">Browse all jobs</router-link>
      </div>

      <div v-else-if="jobStore.error" class="mt-6 bg-red-50 border border-red-200 rounded-md p-6 text-center" data-test="error">
        <p class="text-red-700">{{ jobStore.error }}</p>
        <button type="button" @click="loadJob(route.params.slug)" class="mt-4 rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">Try again</button>
      </div>

      <div v-else-if="job" class="mt-6 grid gap-6 lg:grid-cols-3">
        <!-- Main column -->
        <div class="lg:col-span-2 space-y-6">
          <div class="bg-white rounded-lg shadow-sm border border-slate-100 p-6">
            <div class="flex items-start justify-between gap-4">
              <div class="min-w-0">
                <h1 class="text-3xl font-bold text-gray-900">{{ job.title }}</h1>
                <RouterLink v-if="job.company?.slug" :to="{ name: 'company-details', params: { slug: job.company.slug } }" class="mt-1 inline-block text-lg text-gray-600 hover:text-primary-700 hover:underline">{{ job.company.name }}</RouterLink>
              </div>
              <img v-if="job.company?.logo" :src="job.company.logo" :alt="job.company.name" class="h-16 w-16 shrink-0 rounded-full object-cover bg-gray-50" />
              <div v-else class="h-16 w-16 shrink-0 rounded-full bg-primary-100 flex items-center justify-center text-primary-600 font-bold text-2xl">
                {{ job.company?.name?.charAt(0) }}
              </div>
            </div>

            <div class="mt-4 flex flex-wrap gap-2">
              <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800">{{ job.location }}</span>
              <span class="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700">{{ job.type }}</span>
              <span v-if="job.category" class="inline-flex items-center rounded-full bg-purple-50 px-2.5 py-0.5 text-xs font-medium text-purple-700">{{ job.category }}</span>
              <span class="inline-flex items-center rounded-full bg-green-50 px-2.5 py-0.5 text-xs font-medium text-green-700">{{ job.salary_range || 'Salary not specified' }}</span>
              <span v-if="isClosed" class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-700">Closed</span>
            </div>

            <p class="mt-4 text-sm text-gray-500">
              Posted <time :datetime="job.posted_at">{{ job.created_at }}</time>
            </p>
          </div>

          <div class="bg-white rounded-lg shadow-sm border border-slate-100 p-6">
            <h2 class="text-lg font-semibold text-gray-900">Job description</h2>
            <!-- plain text: interpolation escapes it, pre-line keeps the author's line breaks -->
            <div class="mt-4 text-gray-700 whitespace-pre-line" data-test="description">{{ job.description }}</div>

            <h2 class="mt-8 text-lg font-semibold text-gray-900">Skills</h2>
            <div v-if="job.skills?.length" class="mt-3 flex flex-wrap gap-2">
              <span v-for="skill in job.skills" :key="skill.id" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-100 text-indigo-800">
                {{ skill.name }}
              </span>
            </div>
            <p v-else class="mt-3 text-sm text-gray-500">No specific skills listed.</p>
          </div>
        </div>

        <!-- Side column -->
        <div class="space-y-6">
          <div class="bg-white rounded-lg shadow-sm border border-slate-100 p-6" data-test="apply-panel">
            <h2 class="text-lg font-semibold text-gray-900">Apply</h2>

            <div v-if="ownsJob" class="mt-4 space-y-3 text-sm" data-test="owner-links">
              <p class="text-gray-600">You posted this job.</p>
              <router-link :to="{ name: 'candidate-match', params: { id: job.id } }" class="block font-semibold text-primary-600 hover:text-primary-500">View matching candidates &rarr;</router-link>
              <router-link :to="{ name: 'employer-dashboard' }" class="block font-semibold text-primary-600 hover:text-primary-500">View applications &rarr;</router-link>
            </div>

            <p v-else-if="isClosed" class="mt-4 text-sm text-gray-600" data-test="closed">This job is closed and no longer accepts applications.</p>

            <div v-else-if="!authStore.isAuthenticated" class="mt-4 text-sm text-gray-600" data-test="guest">
              <p>
                <router-link :to="{ name: 'login', query: redirectQuery }" class="font-semibold text-primary-600 hover:text-primary-500">Log in to apply</router-link>
                for this job.
              </p>
              <p class="mt-2">
                New here?
                <router-link :to="{ name: 'register', query: redirectQuery }" class="font-semibold text-primary-600 hover:text-primary-500">Create an account</router-link>
              </p>
            </div>

            <template v-else-if="authStore.isSeeker">
              <div v-if="application" class="mt-4 rounded-md bg-green-50 border border-green-200 p-4 text-sm" data-test="applied">
                <p class="font-medium text-green-800">{{ successMessage || 'You have applied for this job.' }}</p>
                <p class="mt-2 text-green-700">Status: <StatusBadge :status="application.status || 'pending'" /></p>
                <router-link :to="{ name: 'profile' }" class="mt-2 inline-block font-semibold text-green-800 underline">See all my applications</router-link>
              </div>

              <div v-else-if="alreadyApplied" class="mt-4 rounded-md bg-yellow-50 border border-yellow-200 p-4 text-sm text-yellow-800" data-test="already-applied">
                {{ applyError }}
              </div>

              <form v-else class="mt-4 space-y-4" @submit.prevent="submitApplication" data-test="apply-form">
                <p v-if="applyError" class="rounded-md bg-red-50 p-3 text-sm text-red-700" role="alert" data-test="apply-error">{{ applyError }}</p>

                <div>
                  <label for="resume" class="block text-sm font-medium text-gray-700">Resume (PDF, DOC or DOCX, max 2 MB)</label>
                  <select v-if="savedResumes.length" v-model="selectedVersion" aria-label="Submitted resume version" class="mb-2 w-full rounded-md border-gray-300 text-sm">
                    <option value="">Upload a file</option>
                    <optgroup v-for="document in savedResumes" :key="document.id" :label="document.title">
                      <option v-for="version in document.versions" :key="version.id" :value="version.id">{{ document.title }} · Version {{ version.version }}</option>
                    </optgroup>
                  </select>
                  <input v-if="!selectedVersion" id="resume" type="file" accept=".pdf,.doc,.docx" @change="onResumeChange"
                    class="mt-1 block w-full text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-primary-700 hover:file:bg-primary-100" />
                  <p v-if="fieldErrors.resume" class="mt-1 text-sm text-red-600">{{ fieldErrors.resume[0] }}</p>
                </div>

                <div>
                  <label for="cover_letter" class="block text-sm font-medium text-gray-700">Cover letter (optional)</label>
                  <textarea id="cover_letter" v-model="coverLetter" rows="5"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 sm:text-sm"></textarea>
                  <p v-if="fieldErrors.cover_letter" class="mt-1 text-sm text-red-600">{{ fieldErrors.cover_letter[0] }}</p>
                </div>
                <label v-for="(question, index) in job.screening_questions ?? []" :key="index" class="mt-3 grid gap-1 text-sm font-medium text-gray-800">
                  {{ question }}
                  <textarea v-model="screeningAnswers[index]" maxlength="2000" rows="2" class="rounded-md border-gray-300 text-sm" />
                </label>
                <p v-if="fieldErrors.screening_answers" class="text-sm text-red-700">{{ fieldErrors.screening_answers[0] }}</p>


                <button type="submit" :disabled="submitting"
                  class="flex w-full justify-center rounded-md bg-primary-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500 disabled:opacity-50">
                  {{ submitting ? 'Submitting...' : 'Submit application' }}
                </button>
              </form>
            </template>

            <p v-else class="mt-4 text-sm text-gray-600" data-test="employer-note">Employer accounts cannot apply to jobs.</p>
          </div>

          <div class="bg-white rounded-lg shadow-sm border border-slate-100 p-6" data-test="company">
            <h2 class="text-lg font-semibold text-gray-900">About {{ job.company?.name }}</h2>
            <a v-if="companyWebsite" :href="companyWebsite" target="_blank" rel="noopener noreferrer" class="mt-2 block text-sm font-medium text-primary-600 hover:text-primary-500 break-all">{{ job.company.website }}</a>
            <p v-if="job.company?.description" class="mt-3 text-sm text-gray-600 whitespace-pre-line">{{ job.company.description }}</p>
            <p v-else class="mt-3 text-sm text-gray-500">No company description yet.</p>
          </div>
        </div>
        <ReportContent target-type="job" :target-id="job.id" class="lg:col-span-3" />
      </div>
    </div>
  </div>
</template>
